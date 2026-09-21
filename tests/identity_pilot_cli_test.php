<?php
declare(strict_types=1);
/**
 * Testy CLI scripts/manual/identity_pilot.php (cienki orkiestrator pilota MPN).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_pilot_cli_test.php
 *
 * ZERO produkcyjnej bazy / config / sieci: plik CLI dołączony z IDENTITY_PILOT_NO_MAIN (main nie startuje,
 * config.php nie jest czytany), parser argumentów testowany jako funkcja czysta, orkiestrator na PDO SQLite
 * :memory: (tests/support/identity_sqlite_schema.php). Pokrycie R1-R12 z briefu MPN PILOT CORE.
 */

define('IDENTITY_PILOT_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_pilot.php';
require_once __DIR__ . '/support/identity_sqlite_schema.php';

$zaliczone = 0;
$bledy = [];

function sprawdz(string $nazwa, bool $warunek, string $szczegol = ''): void
{
    global $zaliczone, $bledy;
    if ($warunek) {
        $zaliczone++;
        echo "  PASS  {$nazwa}\n";
    } else {
        $bledy[] = $nazwa . ($szczegol !== '' ? " — {$szczegol}" : '');
        echo "  FAIL  {$nazwa}" . ($szczegol !== '' ? " — {$szczegol}" : '') . "\n";
    }
}

/** @return string komunikat InvalidArgumentException albo '' gdy parser przyjął */
function odrzuca(array $argv): string
{
    try {
        identity_pilot_parse_args(array_merge(['identity_pilot.php'], $argv));
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
}

/** Uruchom orkiestrator; zwraca [exit, output]. */
function uruchom(PDO $pdo, array $argv, ?string $evidenceJson = null): array
{
    $opts = identity_pilot_parse_args(array_merge(['identity_pilot.php'], $argv));
    if ($evidenceJson !== null) {
        $opts['evidence_json'] = $evidenceJson;
    }
    $lines = [];
    $exit = identity_pilot_run($opts, $pdo, static function (string $l) use (&$lines): void {
        $lines[] = $l;
    });

    return [$exit, implode("\n", $lines)];
}

/** Migawka liczników tabel identity (do dowodu ZERO writes). @return array<string, int> */
function migawka(PDO $pdo): array
{
    $m = [];
    foreach (['product_identity', 'product_identity_evaluations', 'product_identity_candidates', 'product_identity_evidence', 'product_identity_decisions'] as $t) {
        $m[$t] = (int) $pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn();
    }
    $m['head_revision'] = (int) ($pdo->query('SELECT COALESCE(MAX(revision), -1) FROM product_identity')->fetchColumn());

    return $m;
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true) || !class_exists(\Normalizer::class)) {
    echo "FAIL  wymagane pdo_sqlite + ext/intl\n";
    exit(2);
}

// ===========================================================================
echo "R2/R3/R4. parser fail-closed (czysta funkcja, bez DB)\n";
sprawdz('R2: nieznana flaga -> odmowa', odrzuca(['inspect', '--product-id=1', '--foo']) !== '');
sprawdz('R2: nieznane polecenie -> odmowa', odrzuca(['destroy', '--product-id=1']) !== '');
sprawdz('R2: argument pozycyjny -> odmowa', odrzuca(['inspect', '1']) !== '');
sprawdz('R3: zduplikowana flaga -> odmowa', odrzuca(['inspect', '--product-id=1', '--product-id=2']) !== '');
sprawdz('R3: inspect z --apply -> odmowa (read-only)', odrzuca(['inspect', '--product-id=1', '--apply']) !== '');
sprawdz('R3: flaga spoza polecenia (--evidence dla bootstrap) -> odmowa', odrzuca(['bootstrap', '--product-id=1', '--evidence=x.json']) !== '');
sprawdz('R3: --apply z wartością / --evidence bez wartości -> odmowa', odrzuca(['bootstrap', '--product-id=1', '--apply=1']) !== '' && odrzuca(['evaluate', '--product-id=1', '--evidence']) !== '');
sprawdz('R3: decide bez --action/--by/--seen-revision -> odmowa', odrzuca(['decide', '--product-id=1']) !== '' && odrzuca(['decide', '--product-id=1', '--action=REOPEN', '--by=op']) !== '');
sprawdz('R3: ACCEPT_CANDIDATE bez --candidate-id / SET_CODE bez --value / --evidence-id bez --candidate-id -> odmowa',
    odrzuca(['decide', '--product-id=1', '--action=ACCEPT_CANDIDATE', '--by=op', '--seen-revision=1']) !== ''
    && odrzuca(['decide', '--product-id=1', '--action=SET_CODE', '--by=op', '--seen-revision=1']) !== ''
    && odrzuca(['decide', '--product-id=1', '--action=REOPEN', '--by=op', '--seen-revision=1', '--evidence-id=5']) !== '');
sprawdz('R3: --action spoza 6 akcji -> odmowa', odrzuca(['decide', '--product-id=1', '--action=ACCEPT', '--by=op', '--seen-revision=1']) !== '');
sprawdz('R4: --product-id brak / 0 / "12x" / "-1" -> odmowa', odrzuca(['inspect']) !== '' && odrzuca(['inspect', '--product-id=0']) !== '' && odrzuca(['inspect', '--product-id=12x']) !== '' && odrzuca(['inspect', '--product-id=-1']) !== '');
$ok = identity_pilot_parse_args(['x', 'evaluate', '--product-id=15', '--expected-revision=0', '--allow-empty-registry']);
sprawdz('parser: poprawne argumenty -> opts z int product_id/expected_revision, apply=false domyślnie', $ok['command'] === 'evaluate' && $ok['product_id'] === 15 && $ok['expected_revision'] === 0 && $ok['apply'] === false && $ok['allow_empty_registry'] === true);

// ===========================================================================
echo "R1/R5/R9/R10. dry-run i registry\n";
$pdo = identity_sqlite_schema();
identity_sqlite_insert_product($pdo, 15, 6792);
[$exit, $out] = uruchom($pdo, ['inspect', '--product-id=404']);
sprawdz('produkt nie istnieje -> exit 4', $exit === IDENTITY_PILOT_EXIT_NOT_FOUND);
$przed = migawka($pdo);
[$exit, $out] = uruchom($pdo, ['inspect', '--product-id=15']);
sprawdz('inspect bez registry: exit 0, kandydaci wypisani, glowa BRAK, triage pominięty, zero writes', $exit === 0 && str_contains($out, 'glowa=BRAK') && str_contains($out, 'local_sku key=ABC-1000-X') && str_contains($out, 'triage=(pomini') && migawka($pdo) === $przed, $out);
sprawdz('R6/R1: inspect nie wypisuje raw_json ani opisu ani sekretów', !str_contains($out, 'raw_json') && !str_contains($out, '<p>opis') && !str_contains($out, 'password'));
[$exit, $out] = uruchom($pdo, ['bootstrap', '--product-id=15', '--apply']);
sprawdz('R9: bootstrap --apply bez --allow-empty-registry -> exit 3 REGISTRY_HASH_SOURCE_MISSING, ZERO writes (nawet z --apply)', $exit === IDENTITY_PILOT_EXIT_REFUSED && str_contains($out, 'REGISTRY_HASH_SOURCE_MISSING') && migawka($pdo) === $przed, $out);
$pdo->exec("INSERT INTO manufacturers (id, canonical_name, entity_role, created_at, updated_at) VALUES (1, 'X', 'MANUFACTURER', '2026-01-01', '2026-01-01')");
$pdo->exec("INSERT INTO manufacturer_aliases (manufacturer_id, alias, alias_key, match_kind, source, is_active, created_at) VALUES (1, 'X', 'x', 'BRAND_TOKEN', 'operator', 1, '2026-01-01')");
[$exit, $out] = uruchom($pdo, ['bootstrap', '--product-id=15', '--allow-empty-registry', '--apply']);
sprawdz('R10: --allow-empty-registry przy NIEPUSTYM rejestrze -> exit 3 REGISTRY_NOT_EMPTY, zero writes', $exit === IDENTITY_PILOT_EXIT_REFUSED && str_contains($out, 'REGISTRY_NOT_EMPTY') && migawka($pdo) === $przed, $out);
$pdo->exec('DELETE FROM manufacturer_aliases');
[$exit, $out] = uruchom($pdo, ['bootstrap', '--product-id=15', '--allow-empty-registry']);
sprawdz('R5: bootstrap dry-run -> plan=CREATED, PILOT OVERRIDE oznaczony, exit 0, ZERO writes', $exit === 0 && str_contains($out, 'plan=CREATED') && str_contains($out, 'PILOT OVERRIDE') && str_contains($out, 'DRY-RUN ZAKONCZONY') && migawka($pdo) === $przed, $out);
[$exit, $out] = uruchom($pdo, ['evaluate', '--product-id=15', '--allow-empty-registry', '--apply']);
sprawdz('evaluate bez glowy -> exit 4, zero writes', $exit === IDENTITY_PILOT_EXIT_NOT_FOUND && migawka($pdo) === $przed);

// ===========================================================================
echo "R8. --apply na SQLite (lokalna baza testowa)\n";
[$exit, $out] = uruchom($pdo, ['bootstrap', '--product-id=15', '--allow-empty-registry', '--apply']);
$poBoot = migawka($pdo);
sprawdz('R8: bootstrap --apply -> CREATED, 1 glowa PENDING', $exit === 0 && str_contains($out, 'bootstrap status=CREATED') && $poBoot['product_identity'] === 1 && $pdo->query('SELECT verification_status FROM product_identity')->fetchColumn() === 'PENDING', $out);
[$exit, $out] = uruchom($pdo, ['bootstrap', '--product-id=15', '--allow-empty-registry', '--apply']);
sprawdz('R8: drugi bootstrap --apply -> EXISTS, bez duplikatu', $exit === 0 && str_contains($out, 'status=EXISTS') && migawka($pdo) === $poBoot);

$evidence = json_encode([[
    'source_type' => 'manufacturer_datasheet', 'candidate_ref' => ['candidate_source' => 'local_sku', 'candidate_key' => 'ABC-1000-X'],
    'source_url' => 'https://example.invalid/ds.pdf', 'result' => 'FOUND', 'tier' => 'A', 'polarity' => 'FOR', 'match_kind' => 'MATCH_EXACT',
    'extracted_string' => 'ABC-1000-X', 'extraction_method' => 'operator_manual', 'is_official_source' => 1, 'checked_at' => '2026-09-22 09:00:00',
]]);
[$exit, $out] = uruchom($pdo, ['evaluate', '--product-id=15', '--allow-empty-registry'], $evidence);
sprawdz('R6: evaluate dry-run -> triage NEW, plan_result REVIEW, evidence_wejscie=1, ZERO writes, komunikat że nie decyduje', $exit === 0 && str_contains($out, 'triage=NEW') && str_contains($out, 'plan_result=REVIEW') && str_contains($out, 'evidence_wejscie=1') && str_contains($out, 'NIE decyduje') && migawka($pdo) === $poBoot, $out);
[$exit, $out] = uruchom($pdo, ['evaluate', '--product-id=15', '--allow-empty-registry', '--apply'], '{"not":"a list"}');
sprawdz('R2: --evidence nie-lista -> exit 2 przed zapisem', $exit === IDENTITY_PILOT_EXIT_ARGS && migawka($pdo) === $poBoot);
[$exit, $out] = uruchom($pdo, ['evaluate', '--product-id=15', '--allow-empty-registry', '--expected-revision=7', '--apply'], $evidence);
sprawdz('R8: evaluate --apply ze złym --expected-revision -> STALE_PUBLISH, exit 3, zero writes', $exit === IDENTITY_PILOT_EXIT_REFUSED && str_contains($out, 'STALE_PUBLISH') && migawka($pdo) === $poBoot, $out);
[$exit, $out] = uruchom($pdo, ['evaluate', '--product-id=15', '--allow-empty-registry', '--expected-revision=0', '--apply'], $evidence);
$poEval = migawka($pdo);
sprawdz('R8/R11: evaluate --apply -> PUBLISHED result REVIEW revision 1; glowa REVIEW (NIE ACCEPTED); 0 decyzji', $exit === 0 && str_contains($out, 'publish status=PUBLISHED') && str_contains($out, 'result=REVIEW')
    && $poEval['product_identity_evaluations'] === 1 && $poEval['product_identity_candidates'] === 2 && $poEval['product_identity_evidence'] === 1 && $poEval['product_identity_decisions'] === 0
    && $pdo->query('SELECT verification_status FROM product_identity')->fetchColumn() === 'REVIEW', $out);
[$exit, $out] = uruchom($pdo, ['evaluate', '--product-id=15', '--allow-empty-registry', '--apply'], $evidence);
sprawdz('R8: powtórny evaluate --apply -> REFUSED UNCHANGED exit 3, zero writes', $exit === IDENTITY_PILOT_EXIT_REFUSED && str_contains($out, 'code=UNCHANGED') && migawka($pdo) === $poEval);

// ===========================================================================
echo "R7/R12. decide\n";
$skuId = (int) $pdo->query("SELECT id FROM product_identity_candidates WHERE candidate_source = 'local_sku'")->fetchColumn();
$evId = (int) $pdo->query('SELECT id FROM product_identity_evidence')->fetchColumn();
[$exit, $out] = uruchom($pdo, ['decide', '--product-id=15', '--action=ACCEPT_CANDIDATE', '--candidate-id=' . $skuId, '--evidence-id=' . $evId, '--by=op', '--seen-revision=1']);
sprawdz('R7: decide dry-run -> plan ACCEPT_CANDIDATE wypisany, ZERO writes, 0 decyzji', $exit === 0 && str_contains($out, 'plan=ACCEPT_CANDIDATE value=ABC-1000-X') && str_contains($out, 'DRY-RUN ZAKONCZONY') && migawka($pdo) === $poEval, $out);
[$exit, $out] = uruchom($pdo, ['decide', '--product-id=15', '--action=ACCEPT_CANDIDATE', '--candidate-id=' . $skuId, '--by=op', '--seen-revision=0', '--apply']);
sprawdz('R7: decide --apply z nieaktualnym seen_revision -> DECISION_REFUSED:STALE_DECISION (plan), exit 3, zero writes', $exit === IDENTITY_PILOT_EXIT_REFUSED && str_contains($out, 'STALE_DECISION') && migawka($pdo) === $poEval, $out);
[$exit, $out] = uruchom($pdo, ['decide', '--product-id=15', '--action=ACCEPT_CANDIDATE', '--candidate-id=' . $skuId, '--evidence-id=' . $evId, '--by=op', '--seen-revision=1', '--apply']);
$h = $pdo->query('SELECT * FROM product_identity')->fetch(PDO::FETCH_ASSOC);
sprawdz('R8/R12: decide --apply -> APPLIED przez SqlIdentityDecisionWriter: glowa ACCEPTED-operator, accepted_code, evidence, revision 2, 1 decyzja ACTIVE', $exit === 0 && str_contains($out, 'decyzja APPLIED')
    && $h['verification_status'] === 'ACCEPTED' && $h['accepted_code'] === 'ABC-1000-X' && $h['accepted_source_type'] === 'operator' && (int) $h['accepted_evidence_id'] === $evId && (int) $h['revision'] === 2
    && (int) $pdo->query("SELECT COUNT(*) FROM product_identity_decisions WHERE status = 'ACTIVE'")->fetchColumn() === 1, $out);
[$exit, $out] = uruchom($pdo, ['inspect', '--product-id=15', '--allow-empty-registry']);
sprawdz('inspect po decyzji: pokazuje glowe ACCEPTED, ocene, kandydatow, evidence, decyzje i triage UNCHANGED', $exit === 0 && str_contains($out, 'status=ACCEPTED') && str_contains($out, 'decyzja id=') && str_contains($out, 'triage=UNCHANGED'), $out);

// ===========================================================================
echo "R12 (statycznie). CLI = orkiestrator, bez duplikacji reguł i bez hardcode pilota\n";
$src = php_strip_whitespace(__DIR__ . '/../scripts/manual/identity_pilot.php');
sprawdz('R12: brak INSERT/UPDATE/DELETE w CLI (zapisy wyłącznie w komponentach lib/identity/repo)', !preg_match('/\b(INSERT|UPDATE|DELETE)\b/i', $src));
sprawdz('R12: CLI używa SqlIdentityBootstrap, SqlIdentityEvaluationPublisher, SqlIdentityDecisionWriter, IdentityDecisionPlan, IdentityCandidateExtractor', str_contains($src, 'SqlIdentityBootstrap') && str_contains($src, 'SqlIdentityEvaluationPublisher') && str_contains($src, 'SqlIdentityDecisionWriter') && str_contains($src, 'IdentityDecisionPlan::plan') && str_contains($src, 'IdentityCandidateExtractor::extract'));
sprawdz('R12: brak regexów reguł kandydata / hardRejection w CLI (reguły tylko w lib)', !str_contains($src, 'hardRejection') && !str_contains($src, 'TIMESTAMP_SUFFIX'));
sprawdz('C12: brak ID produktu pilota, marki, konkretnego MPN', !preg_match('/6407|FoxESS|P3-10|Deye|Huawei/i', $src));
sprawdz('R1: CLI nie otwiera własnej transakcji', !preg_match('/beginTransaction|commit\(|rollBack/i', $src));
sprawdz('bez sekretów: brak getMessage() dla wyjątków nie-domenowych i brak echo config', preg_match('/basename\(\$e->getFile\(\)\)/', $src) === 1 && !preg_match('/echo[^;]*\$config\[/i', $src));
$pdoEx = new PDOException("SQLSTATE[23000]: Duplicate entry 'https://SEKRET.example/ds.pdf' for key 'uq_evd_eval_dedup'", 23000);
$wrapped = new IdentityInvariantException('SqlIdentityEvaluationPublisher: naruszenie więzu — ' . $pdoEx->getMessage(), 0, $pdoEx);
$opis = identity_pilot_safe_exception($wrapped);
sprawdz('bez sekretów: wyjątek domenowy z previous PDOException -> bez treści błędu PDO (klasa + SQLSTATE + plik:linia)', !str_contains($opis, 'SEKRET') && !str_contains($opis, 'Duplicate') && str_starts_with($opis, 'IdentityInvariantException SQLSTATE=23000 w '), $opis);
sprawdz('bez sekretów: wyjątek domenowy bez PDO zachowuje komunikat (użyteczny dla operatora)', str_contains(identity_pilot_safe_exception(new IdentityAdapterException('brak pola x')), 'brak pola x'));
sprawdz('bez sekretów: wyjątek nie-domenowy -> tylko klasa + plik:linia', !str_contains(identity_pilot_safe_exception(new RuntimeException('tajne dsn')), 'tajne'));

echo "\n";
if ($bledy === []) {
    echo 'WYNIK: ' . $zaliczone . " PASS, 0 FAIL\n";
    exit(0);
}
echo 'WYNIK: ' . $zaliczone . ' PASS, ' . count($bledy) . " FAIL\n";
foreach ($bledy as $bl) {
    echo "  - {$bl}\n";
}
exit(1);
