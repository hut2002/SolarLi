<?php
declare(strict_types=1);
/**
 * identity_pilot.php — cienki orkiestrator pilota Product Identity / MPN (bez logiki biznesowej).
 *
 * Uruchomienie (DRY-RUN domyślnie; zapis WYŁĄCZNIE z --apply = bramka 8 CLAUDE.md):
 *   php83 scripts/manual/identity_pilot.php inspect   --product-id=<products.id> [--allow-empty-registry]
 *   php83 scripts/manual/identity_pilot.php bootstrap --product-id=<products.id> [--allow-empty-registry] [--apply]
 *   php83 scripts/manual/identity_pilot.php evaluate  --product-id=<products.id> [--evidence=<plik.json>] [--expected-revision=<int>]
 *                                                   [--allow-empty-registry] [--apply]
 *   php83 scripts/manual/identity_pilot.php decide    --product-id=<products.id> --action=<ACCEPT_CANDIDATE|SET_CODE|MARK_NO_MPN|
 *                                                   CONFIRM_OWN_ROLE|REJECT_CANDIDATE|REOPEN> --by=<operator> --seen-revision=<int>
 *                                                   [--candidate-id=<int>] [--evidence-id=<int>] [--value=<kod>] [--manufacturer-id=<int>]
 *                                                   [--own] [--note=<tekst>] [--apply]
 *
 * CLI tylko składa istniejące komponenty: JelonekShoperIdentityAdapter -> IdentityCandidateExtractor (czysty)
 * -> SqlIdentityBootstrap (H0) -> SqlIdentityEvaluationPublisher (ocena DONE + kandydaci + evidence operatora)
 * -> SqlIdentityDecisionWriter (JEDYNY pisarz decyzji; evaluate NIGDY nie decyduje). Żadnej reguły biznesowej tutaj.
 *
 * --product-id = products.id (product_identity.product_id FK -> products.id); shoper_product_id jest wypisywany.
 * ZERO hardcoded produktu / marki / MPN; ZERO automatycznego zaufania do SKU (sku to kandydat jak każdy inny).
 *
 * REGISTRY HASH: SQL reader manufacturer_aliases nie istnieje (M1 pending) => domyślnie bootstrap/evaluate ODMAWIAJĄ
 * (REGISTRY_HASH_SOURCE_MISSING, exit 3). --allow-empty-registry = jawny, nazwany PILOT OVERRIDE: używa
 * IdentityRegistryHash::EMPTY_REGISTRY_HASH WYŁĄCZNIE gdy LIVE ma 0 aktywnych aliasów (inaczej REGISTRY_NOT_EMPTY).
 * Flaga NIE jest zgodą na zapis — zapis nadal wymaga --apply i bramki 8. Do usunięcia po M1.
 *
 * TRANSAKCJE: CLI nie otwiera własnej transakcji PDO; bootstrap / publish / decide to trzy rozłączne transakcje
 * własne komponentów (każdy odmawia przy PDO już w transakcji). CronLock zbędny: żaden cron nie pisze do tabel
 * identity (grep cron/ scripts/cron/ = 0 trafień), a products jest tu wyłącznie czytane.
 *
 * Evidence (evaluate): plik JSON = lista obiektów wg SqlIdentityEvaluationPublisher::validateEvidence
 * (source_type, result, source_url|document_hash, candidate_ref{candidate_source,candidate_key}, match_kind, tier,
 * polarity, extracted_string, extraction_method, checked_at, note). Walidacja fail-closed odbywa się w publisherze
 * PRZED jakimkolwiek zapisem; dry-run sprawdza tylko kształt listy.
 *
 * KODY WYJŚCIA: 0 OK/PUBLISHED/APPLIED/dry-run; 1 błąd; 2 argumenty; 3 odmowa/precondition (REFUSED, NO_OP,
 * DECISION_REFUSED, REGISTRY_*); 4 produkt albo głowa nie istnieje.
 * BEZ SEKRETÓW: błędy połączenia i nie-domenowe = klasa + plik:linia (jak backfill_allegro_category); raw_json,
 * opisy i tokeny nigdy nie trafiają na stdout.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

require_once __DIR__ . '/../../lib/identity/adapter/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/../../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../../lib/identity/IdentityFingerprint.php';
require_once __DIR__ . '/../../lib/identity/IdentityRulesVersion.php';
require_once __DIR__ . '/../../lib/identity/IdentityRegistryHash.php';
require_once __DIR__ . '/../../lib/identity/IdentityTriage.php';
require_once __DIR__ . '/../../lib/identity/IdentityDecisionPlan.php';
require_once __DIR__ . '/../../lib/identity/repo/SqlIdentityState.php';
require_once __DIR__ . '/../../lib/identity/repo/SqlIdentityBootstrap.php';
require_once __DIR__ . '/../../lib/identity/repo/SqlIdentityEvaluationPublisher.php';
require_once __DIR__ . '/../../lib/identity/repo/SqlIdentityDecisionWriter.php';

const IDENTITY_PILOT_COMMANDS = ['inspect', 'bootstrap', 'evaluate', 'decide'];
const IDENTITY_PILOT_EXIT_OK = 0;
const IDENTITY_PILOT_EXIT_ERROR = 1;
const IDENTITY_PILOT_EXIT_ARGS = 2;
const IDENTITY_PILOT_EXIT_REFUSED = 3;
const IDENTITY_PILOT_EXIT_NOT_FOUND = 4;

/** Flagi: nazwa => wymaga wartości (true) / boolean (false). */
const IDENTITY_PILOT_FLAGS = [
    'product-id' => true, 'apply' => false, 'allow-empty-registry' => false, 'evidence' => true, 'expected-revision' => true,
    'action' => true, 'by' => true, 'seen-revision' => true, 'candidate-id' => true, 'evidence-id' => true, 'value' => true,
    'manufacturer-id' => true, 'own' => false, 'note' => true,
];

/** Które flagi wolno użyć z którym poleceniem (poza wspólnymi product-id / apply / allow-empty-registry). */
const IDENTITY_PILOT_ALLOWED = [
    'inspect' => [],
    'bootstrap' => [],
    'evaluate' => ['evidence', 'expected-revision'],
    'decide' => ['action', 'by', 'seen-revision', 'candidate-id', 'evidence-id', 'value', 'manufacturer-id', 'own', 'note'],
];

/**
 * Czysty parser argumentów — fail-closed: nieznana flaga, duplikat, flaga spoza polecenia, brak wymaganych,
 * wartość niepoprawna -> InvalidArgumentException (exit 2 w main, PRZED połączeniem z bazą).
 *
 * @param array<int, string> $argv pełne argv (argv[0] = skrypt)
 * @return array<string, mixed>
 */
function identity_pilot_parse_args(array $argv): array
{
    $args = array_slice($argv, 1);
    if ($args === []) {
        throw new InvalidArgumentException('brak polecenia (inspect|bootstrap|evaluate|decide)');
    }
    $command = array_shift($args);
    if (!in_array($command, IDENTITY_PILOT_COMMANDS, true)) {
        throw new InvalidArgumentException("nieznane polecenie '{$command}'");
    }
    $opts = ['command' => $command, 'apply' => false, 'allow_empty_registry' => false, 'own' => false];
    $seen = [];
    foreach ($args as $arg) {
        if (!str_starts_with($arg, '--')) {
            throw new InvalidArgumentException("nieoczekiwany argument '{$arg}'");
        }
        $body = substr($arg, 2);
        $eq = strpos($body, '=');
        $name = $eq === false ? $body : substr($body, 0, $eq);
        $value = $eq === false ? null : substr($body, $eq + 1);
        if (!array_key_exists($name, IDENTITY_PILOT_FLAGS)) {
            throw new InvalidArgumentException("nieznana flaga '--{$name}'");
        }
        if (isset($seen[$name])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$name}'");
        }
        $seen[$name] = true;
        $needsValue = IDENTITY_PILOT_FLAGS[$name];
        if ($needsValue && ($value === null || $value === '')) {
            throw new InvalidArgumentException("flaga '--{$name}' wymaga wartości");
        }
        if (!$needsValue && $value !== null) {
            throw new InvalidArgumentException("flaga '--{$name}' nie przyjmuje wartości");
        }
        if (!in_array($name, ['product-id', 'apply', 'allow-empty-registry'], true) && !in_array($name, IDENTITY_PILOT_ALLOWED[$command], true)) {
            throw new InvalidArgumentException("flaga '--{$name}' nie dotyczy polecenia '{$command}'");
        }
        $opts[str_replace('-', '_', $name)] = $needsValue ? $value : true;
    }
    if (!isset($opts['product_id'])) {
        throw new InvalidArgumentException('wymagana flaga --product-id=<products.id>');
    }
    foreach (['product_id', 'expected_revision', 'seen_revision', 'candidate_id', 'evidence_id', 'manufacturer_id'] as $intKey) {
        if (isset($opts[$intKey])) {
            if (preg_match('/^\d+\z/', (string) $opts[$intKey]) !== 1) {
                throw new InvalidArgumentException("--" . str_replace('_', '-', $intKey) . " musi być nieujemną liczbą całkowitą");
            }
            $opts[$intKey] = (int) $opts[$intKey];
        }
    }
    if ($opts['product_id'] <= 0) {
        throw new InvalidArgumentException('--product-id musi być > 0');
    }
    if ($command === 'inspect' && $opts['apply']) {
        throw new InvalidArgumentException('inspect jest wyłącznie read-only — --apply nie ma sensu');
    }
    if ($command === 'decide') {
        foreach (['action', 'by', 'seen_revision'] as $req) {
            if (!isset($opts[$req])) {
                throw new InvalidArgumentException('decide wymaga --' . str_replace('_', '-', $req));
            }
        }
        if (!in_array($opts['action'], IdentityDecisionPlan::ACTIONS, true)) {
            throw new InvalidArgumentException("--action spoza dozwolonych akcji (" . implode('|', IdentityDecisionPlan::ACTIONS) . ')');
        }
        $needs = ['ACCEPT_CANDIDATE' => ['candidate_id'], 'REJECT_CANDIDATE' => ['candidate_id'], 'SET_CODE' => ['value'], 'CONFIRM_OWN_ROLE' => ['manufacturer_id']];
        foreach ($needs[$opts['action']] ?? [] as $req) {
            if (!isset($opts[$req])) {
                throw new InvalidArgumentException($opts['action'] . ' wymaga --' . str_replace('_', '-', $req));
            }
        }
        if (isset($opts['evidence_id']) && !isset($opts['candidate_id'])) {
            throw new InvalidArgumentException('--evidence-id wymaga --candidate-id (ck_dec_evidence_pair)');
        }
    }

    return $opts;
}

/**
 * Bezpieczny opis wyjątku: komunikat tylko dla wyjątków domenowych BEZ zagnieżdżonego PDOException. Writery
 * lib/identity/repo opakowują błąd zapytania w IdentityAdapterException/IdentityInvariantException razem
 * z PDOException::getMessage() (np. "Duplicate entry '<wartość>' for key ..." — może nieść source_url / hash /
 * extracted_string), więc przy previous = PDOException wypisujemy wyłącznie klasę, SQLSTATE i plik:linia
 * (ta sama polityka co backfill_allegro_category.php: zero getMessage() z wyjątków dotykających PDO).
 */
function identity_pilot_safe_exception(Throwable $e): string
{
    $domain = $e instanceof IdentityAdapterException || $e instanceof IdentityInvariantException || $e instanceof InvalidArgumentException;
    $prev = $e->getPrevious();
    if ($domain && !($prev instanceof PDOException)) {
        return get_class($e) . ': ' . $e->getMessage();
    }
    $sqlstate = $prev instanceof PDOException ? ' SQLSTATE=' . preg_replace('/[^0-9A-Z]/', '', (string) $prev->getCode()) : '';

    return get_class($e) . $sqlstate . ' w ' . basename($e->getFile()) . ':' . $e->getLine();
}

/**
 * Orkiestrator (testowalny: PDO wstrzykiwane, wyjście przez callable). Zwraca kod wyjścia.
 *
 * @param array<string, mixed> $opts wynik identity_pilot_parse_args (+ opcjonalnie 'evidence_json' string)
 * @param callable(string): void $out
 */
function identity_pilot_run(array $opts, PDO $pdo, callable $out): int
{
    $mode = $opts['apply'] ? 'APPLY' : 'DRY-RUN';
    $out("identity_pilot {$opts['command']} product_id={$opts['product_id']} tryb={$mode}");

    $reader = new SqlIdentityState($pdo);
    $row = identity_pilot_load_product($pdo, (int) $opts['product_id']);
    if ($row === null) {
        $out('STOP: brak produktu products.id=' . (int) $opts['product_id']);

        return IDENTITY_PILOT_EXIT_NOT_FOUND;
    }
    $adapter = new JelonekShoperIdentityAdapter();
    $input = $adapter->identityInput($row);
    $fingerprint = IdentityFingerprint::compute($input['identity_fields']);
    $candidates = IdentityCandidateExtractor::extract($input['identity_fields']);
    $head = identity_pilot_load_head($pdo, (int) $opts['product_id']);

    $out('shoper_product_id=' . $input['source_product_ref'] . ' availability=' . $input['availability']
        . ' sku=' . identity_pilot_text($input['identity_fields']['sku']) . ' name=' . identity_pilot_text($input['identity_fields']['name']));
    $out('fingerprint=' . $fingerprint . ' rules_version=' . IdentityRulesVersion::current());

    $registry = identity_pilot_registry_hash($pdo, (bool) $opts['allow_empty_registry']);
    $out('registry=' . $registry['status'] . ($registry['hash'] !== null ? ' hash=' . $registry['hash'] : '') . ($registry['override'] ? ' (PILOT OVERRIDE --allow-empty-registry)' : ''));

    switch ($opts['command']) {
        case 'inspect':
            return identity_pilot_cmd_inspect($reader, $out, $input, $fingerprint, $candidates, $head, $registry);
        case 'bootstrap':
            return identity_pilot_cmd_bootstrap($opts, $pdo, $out, $input, $head, $registry);
        case 'evaluate':
            return identity_pilot_cmd_evaluate($opts, $pdo, $reader, $out, $input, $fingerprint, $candidates, $head, $registry);
        case 'decide':
            return identity_pilot_cmd_decide($opts, $pdo, $reader, $out, $head);
    }

    return IDENTITY_PILOT_EXIT_ERROR;
}

/** @return array<string, mixed>|null */
function identity_pilot_load_product(PDO $pdo, int $productId): ?array
{
    $stmt = $pdo->prepare('SELECT id, shoper_product_id, availability_status, raw_json FROM products WHERE id = ?');
    $stmt->execute([$productId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row === false ? null : $row;
}

/** @return array<string, mixed>|null głowa po product_id (bez blokady — blokują komponenty zapisu) */
function identity_pilot_load_head(PDO $pdo, int $productId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM product_identity WHERE product_id = ?');
    $stmt->execute([$productId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    return $row === false ? null : $row;
}

/**
 * Źródło registry_hash: readera aliasów nie ma (M1 pending) -> UNRESOLVED; PILOT OVERRIDE tylko przy 0 aktywnych aliasów.
 * @return array{status: string, hash: ?string, override: bool}
 */
function identity_pilot_registry_hash(PDO $pdo, bool $allowEmpty): array
{
    if (!$allowEmpty) {
        return ['status' => 'REGISTRY_HASH_SOURCE_MISSING', 'hash' => null, 'override' => false];
    }
    $active = (int) $pdo->query('SELECT COUNT(*) FROM manufacturer_aliases WHERE is_active = 1')->fetchColumn();
    if ($active !== 0) {
        return ['status' => 'REGISTRY_NOT_EMPTY (aktywnych aliasów: ' . $active . ')', 'hash' => null, 'override' => true];
    }

    return ['status' => 'EMPTY_REGISTRY', 'hash' => IdentityRegistryHash::EMPTY_REGISTRY_HASH, 'override' => true];
}

/** @return array<string, mixed> kontekst kodu dla triage/publishera */
function identity_pilot_code(string $registryHash): array
{
    return ['rules_version' => IdentityRulesVersion::current(), 'registry_hash' => $registryHash, 'enabled_paths' => [],
        'freshness_days' => null, 'now' => new DateTimeImmutable()];
}

function identity_pilot_text(mixed $v): string
{
    if ($v === null) {
        return '(null)';
    }
    $s = preg_replace('/\s+/u', ' ', trim((string) $v)) ?? '';

    return mb_strlen($s, 'UTF-8') > 80 ? mb_substr($s, 0, 77, 'UTF-8') . '...' : $s;
}

/** @param array<int, array<string, mixed>> $candidates */
function identity_pilot_print_candidates(callable $out, array $candidates): void
{
    $out('kandydaci=' . count($candidates) . ' (kandydat != MPN; akceptacja wyłącznie przez decide)');
    foreach ($candidates as $c) {
        $out('  ' . $c['candidate_source'] . ' key=' . $c['candidate_key'] . ' code=' . $c['candidate_code']
            . ' status=' . ($c['rejection_reason'] === null ? 'PROPOSED' : 'REJECTED:' . $c['rejection_reason']));
    }
}

/** @param array<string, mixed>|null $head */
function identity_pilot_print_head(callable $out, SqlIdentityState $reader, ?array $head): void
{
    if ($head === null) {
        $out('glowa=BRAK (bootstrap potrzebny)');

        return;
    }
    $out('glowa id=' . (int) $head['id'] . ' status=' . $head['verification_status'] . ' revision=' . (int) $head['revision']
        . ' last_evaluation_id=' . ($head['last_evaluation_id'] === null ? 'null' : (int) $head['last_evaluation_id'])
        . ' accepted_code=' . ($head['accepted_code'] === null ? 'null' : (string) $head['accepted_code'])
        . ' reason=' . ($head['reason_code'] ?? 'null') . ' suggested=' . ($head['suggested_action'] ?? 'null'));
    $E = $reader->lastDoneEvaluation((int) $head['id']);
    if ($E !== null) {
        $out('ocena E id=' . (int) $E['id'] . ' result=' . $E['result_status'] . ' triage=' . $E['triage'] . ' trigger=' . $E['trigger_ref']);
        foreach ($reader->candidatesOf((int) $E['id']) as $c) {
            $out('  kandydat id=' . (int) $c['id'] . ' ' . $c['candidate_source'] . ' key=' . $c['candidate_key'] . ' status=' . $c['status']
                . ($c['rejection_reason'] !== null ? ':' . $c['rejection_reason'] : ''));
        }
        foreach ($reader->evidenceOf((int) $E['id']) as $e) {
            $out('  evidence id=' . (int) $e['id'] . ' ' . $e['source_type'] . ' result=' . $e['result'] . ' candidate_id=' . ($e['candidate_id'] === null ? 'null' : (int) $e['candidate_id'])
                . ' match=' . ($e['match_kind'] ?? 'null') . ' tier=' . ($e['tier'] ?? 'null'));
        }
    }
    foreach ($reader->decisionsFor((int) $head['id']) as $d) {
        $out('  decyzja id=' . (int) $d['id'] . ' ' . $d['action'] . ' status=' . $d['status'] . ' value=' . ($d['value'] ?? 'null') . ' by=' . $d['decided_by']);
    }
}

/** @param array<string, mixed> $registry */
function identity_pilot_require_registry(callable $out, array $registry): bool
{
    if ($registry['hash'] === null) {
        $out('STOP: registry_hash nierozstrzygnięty (' . $registry['status'] . '). Bez M1 użyj jawnie --allow-empty-registry (PILOT OVERRIDE).');

        return false;
    }

    return true;
}

function identity_pilot_cmd_inspect(SqlIdentityState $reader, callable $out, array $input, string $fingerprint, array $candidates, ?array $head, array $registry): int
{
    identity_pilot_print_candidates($out, $candidates);
    identity_pilot_print_head($out, $reader, $head);
    if ($registry['hash'] !== null) {
        $t = IdentityTriage::decide($head, ['fingerprint' => $fingerprint, 'availability' => $input['availability']], identity_pilot_code($registry['hash']), $reader);
        $out('triage=' . $t['triage'] . ' trigger=' . $t['trigger_ref'] . ' withdrawn=' . ($t['withdrawn'] ? '1' : '0'));
    } else {
        $out('triage=(pominięty: brak registry_hash)');
    }
    $out('INSPECT ZAKONCZONY. Zaden zapis nie zostal wykonany.');

    return IDENTITY_PILOT_EXIT_OK;
}

function identity_pilot_cmd_bootstrap(array $opts, PDO $pdo, callable $out, array $input, ?array $head, array $registry): int
{
    if (!identity_pilot_require_registry($out, $registry)) {
        return IDENTITY_PILOT_EXIT_REFUSED;
    }
    if ($head !== null) {
        $out('plan=EXISTS (glowa id=' . (int) $head['id'] . ', status=' . $head['verification_status'] . ') — bootstrap nic nie zmieni');
    } else {
        $out('plan=CREATED (glowa H0: PENDING, revision 0, registry_hash=' . $registry['hash'] . ')');
    }
    if (!$opts['apply']) {
        $out('DRY-RUN ZAKONCZONY. Zaden zapis do bazy nie zostal wykonany.');

        return IDENTITY_PILOT_EXIT_OK;
    }
    $r = (new SqlIdentityBootstrap($pdo))->bootstrapHead($input, (string) $registry['hash']);
    $out('APPLY: bootstrap status=' . $r['status'] . ' identity_id=' . $r['identity_id']);

    return IDENTITY_PILOT_EXIT_OK;
}

function identity_pilot_cmd_evaluate(array $opts, PDO $pdo, SqlIdentityState $reader, callable $out, array $input, string $fingerprint, array $candidates, ?array $head, array $registry): int
{
    if ($head === null) {
        $out('STOP: brak glowy product_identity dla tego produktu — najpierw bootstrap');

        return IDENTITY_PILOT_EXIT_NOT_FOUND;
    }
    if (!identity_pilot_require_registry($out, $registry)) {
        return IDENTITY_PILOT_EXIT_REFUSED;
    }
    $evidence = [];
    if (isset($opts['evidence_json'])) {
        $decoded = json_decode((string) $opts['evidence_json'], true);
        if (!is_array($decoded) || !array_is_list($decoded)) {
            $out('STOP: --evidence musi być plikiem JSON z LISTĄ obiektów evidence');

            return IDENTITY_PILOT_EXIT_ARGS;
        }
        $evidence = $decoded;
    }
    $code = identity_pilot_code((string) $registry['hash']);
    $t = IdentityTriage::decide($head, ['fingerprint' => $fingerprint, 'availability' => $input['availability']], $code, $reader);
    identity_pilot_print_candidates($out, $candidates);
    $proposed = count(array_filter($candidates, static fn(array $c): bool => $c['rejection_reason'] === null));
    $out('evidence_wejscie=' . count($evidence) . ' (walidacja fail-closed w publisherze przed zapisem)');
    $out('triage=' . $t['triage'] . ' trigger=' . $t['trigger_ref'] . ' withdrawn=' . ($t['withdrawn'] ? '1' : '0')
        . ' plan_result=' . ($proposed > 0 ? SqlIdentityEvaluationPublisher::RESULT_REVIEW : SqlIdentityEvaluationPublisher::RESULT_UNKNOWN)
        . ' head_revision=' . (int) $head['revision']);
    if (!$opts['apply']) {
        $out('DRY-RUN ZAKONCZONY. Zaden zapis do bazy nie zostal wykonany. evaluate NIE decyduje — decyzja = osobne polecenie decide.');

        return IDENTITY_PILOT_EXIT_OK;
    }
    $publisher = new SqlIdentityEvaluationPublisher($pdo, $reader);
    $r = $publisher->publish([
        'identity_id' => (int) $head['id'], 'adapter' => $input, 'code' => $code, 'candidates' => $candidates, 'evidence' => $evidence,
        'expected_revision' => $opts['expected_revision'] ?? null,
    ]);
    $out('APPLY: publish status=' . $r['status'] . ' code=' . ($r['code'] ?? 'null') . ' evaluation_id=' . ($r['evaluation_id'] ?? 'null')
        . ' result=' . ($r['result_status'] ?? 'null') . ' revision=' . ($r['revision'] ?? 'null'));
    if ($r['status'] !== SqlIdentityEvaluationPublisher::STATUS_PUBLISHED) {
        return IDENTITY_PILOT_EXIT_REFUSED;
    }
    $out('evaluate NIE decyduje: glowa pozostaje w wyniku oceny; akceptacja wylacznie przez decide (SqlIdentityDecisionWriter).');

    return IDENTITY_PILOT_EXIT_OK;
}

function identity_pilot_cmd_decide(array $opts, PDO $pdo, SqlIdentityState $reader, callable $out, ?array $head): int
{
    if ($head === null) {
        $out('STOP: brak glowy product_identity dla tego produktu');

        return IDENTITY_PILOT_EXIT_NOT_FOUND;
    }
    $identityId = (int) $head['id'];
    $req = [
        'candidate_id' => $opts['candidate_id'] ?? null,
        'value' => $opts['value'] ?? null,
        'evidence_id' => $opts['evidence_id'] ?? null,
        'manufacturer_id' => $opts['manufacturer_id'] ?? null,
        'is_own_code' => $opts['own'] ? 1 : 0,
        'decided_on_revision' => (int) $opts['seen_revision'],
        'decided_on_fingerprint' => (string) $head['identity_fingerprint'],
        'decided_on_rules' => (string) $head['rules_version'],
    ];
    identity_pilot_print_head($out, $reader, $head);
    $E = $reader->lastDoneEvaluation($identityId);
    $candidatesOfE = $E !== null ? $reader->candidatesOf((int) $E['id']) : [];
    $head['revision'] = (int) $head['revision'];
    $plan = IdentityDecisionPlan::plan((string) $opts['action'], $req, $head, $E, $candidatesOfE, $reader->decisionsFor($identityId));
    if (isset($plan['refused'])) {
        $out('plan=DECISION_REFUSED:' . $plan['refused']);
        if (!$opts['apply']) {
            $out('DRY-RUN ZAKONCZONY. Zaden zapis do bazy nie zostal wykonany.');
        }

        return IDENTITY_PILOT_EXIT_REFUSED;
    }
    $out('plan=' . $opts['action'] . ' value=' . ($plan['new_decision']['value'] ?? 'null') . ' pre_insert=' . count($plan['pre_insert'])
        . ' post_insert=' . count($plan['post_insert']) . ' candidate_updates=' . count($plan['candidate_updates']));
    if (!$opts['apply']) {
        $out('DRY-RUN ZAKONCZONY. Zaden zapis do bazy nie zostal wykonany.');

        return IDENTITY_PILOT_EXIT_OK;
    }
    $writer = new SqlIdentityDecisionWriter($pdo, $reader);
    $r = $writer->apply([
        'identity_id' => $identityId, 'action' => (string) $opts['action'], 'value' => $opts['value'] ?? null,
        'candidate_id' => $opts['candidate_id'] ?? null, 'evidence_id' => $opts['evidence_id'] ?? null,
        'manufacturer_id' => $opts['manufacturer_id'] ?? null, 'is_own_code' => $opts['own'] ? 1 : 0,
        'decided_by' => (string) $opts['by'], 'seen_fingerprint' => (string) $head['identity_fingerprint'],
        'seen_rules' => (string) $head['rules_version'], 'seen_revision' => (int) $opts['seen_revision'], 'note' => $opts['note'] ?? null,
    ]);
    if ($r['status'] !== 'APPLIED') {
        $out('APPLY: ' . $r['status'] . ':' . ($r['code'] ?? ''));

        return IDENTITY_PILOT_EXIT_REFUSED;
    }
    $out('APPLY: decyzja APPLIED decision_id=' . $r['decision_id'] . ' revision=' . $r['revision'] . ' verification_status=' . $r['verification_status']);

    return IDENTITY_PILOT_EXIT_OK;
}

// Plik dołączony przez test: udostępnij funkcje, nie uruchamiaj main.
if (defined('IDENTITY_PILOT_NO_MAIN')) {
    return;
}

try {
    $opts = identity_pilot_parse_args($argv);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(IDENTITY_PILOT_EXIT_ARGS);
}
if (isset($opts['evidence'])) {
    $path = (string) $opts['evidence'];
    if (!is_file($path) || !is_readable($path)) {
        fwrite(STDERR, "STOP: plik --evidence nieczytelny\n");
        exit(IDENTITY_PILOT_EXIT_ARGS);
    }
    $opts['evidence_json'] = (string) file_get_contents($path);
}

// scripts/manual/ leży dwa poziomy pod rootem aplikacji (docs/06 poz. 13).
$config = require __DIR__ . '/../../config.php';
require_once __DIR__ . '/../../lib/Db.php';
try {
    $pdo = (new Db($config['db'] ?? []))->pdo();
} catch (Throwable $e) {
    echo 'ERROR: polaczenie z baza nie powiodlo sie (' . get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    exit(IDENTITY_PILOT_EXIT_ERROR);
}

try {
    $exitCode = identity_pilot_run($opts, $pdo, static function (string $line): void {
        echo $line, "\n";
    });
} catch (Throwable $e) {
    echo 'ERROR: ' . identity_pilot_safe_exception($e) . "\n";
    $exitCode = IDENTITY_PILOT_EXIT_ERROR;
}
exit($exitCode);
