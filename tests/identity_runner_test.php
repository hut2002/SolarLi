<?php
declare(strict_types=1);
/**
 * Testy SqlIdentityNewProductSelector + IdentityMpnRunner + SqlManufacturerAliasReader + rozszerzenia publishera
 * (classification, run_id) — run B+C. Selektor NEW-only, idempotencja, retry przejściowe, błąd pojedynczego produktu,
 * blokada, osierocone przebiegi, maintenance wyłącznie jawnie, symulacja stanu PO BACKFILLU, profil innej branży.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_runner_test.php
 * ZERO bazy produkcyjnej / config / sieci: PDO SQLite :memory: (tests/support/identity_sqlite_schema.php), sieć fałszywa.
 * Poziom dowodu: runtime tested (SQLite); FOR UPDATE / GET_LOCK / dialekt MariaDB = statically reviewed.
 */

require_once __DIR__ . '/support/identity_workflow_fixtures.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityDecisionWriter.php';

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

if (!class_exists(\Normalizer::class) || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "FAIL  wymagane pdo_sqlite + ext/intl — uruchom: php -d extension=intl tests/identity_runner_test.php\n";
    exit(2);
}

$okNet = [WF_DOC_GOODWE => ['status' => 'OK', 'text' => 'GoodWe ET GW12K-ET-20 GW10K-ET-20'],
    WF_DOC_DEYE => ['status' => 'OK', 'text' => 'Deye SUN-12K-SG05LP3-EU-SM2 SUN-10K-SG04LP3-EU']];

/** Katalog testowy: 6 produktów 322024 różnych klas + po jednym poza zakresem i missing. */
function wf_catalog(PDO $pdo): void
{
    foreach ([
        wf_product_row(1, 'GoodWe GW12K-ET-20 G2, AFCI, falownik hybrydowy', 7),
        wf_product_row(2, 'EMS Klema końcowa H=40mm, L=50mm', 9),
        wf_product_row(3, 'Klema montażowa skrajna dla T=30mm', 0),
        wf_product_row(4, 'GoodWe zestaw: falownik GW10KN-ET + bateria', 7),
        wf_product_row(5, 'FoxESS T15-G3, 2MPPT, Wifi, falownik', 11),
        wf_product_row(6, 'Deye SUN-10K-SG04LP3-EU falownik', 8),
        wf_product_row(7, 'GoodWe GW10K-ET-20 inna kategoria', 7, '46107'),
        wf_product_row(8, 'GoodWe GW10K-ET-20 wycofany', 7, '322024', 'missing'),
    ] as $row) {
        wf_insert_row($pdo, $row);
    }
}

$sel = static fn(PDO $pdo, int $limit = 100): array => array_map(static fn(array $r): int => (int) $r['id'],
    (new SqlIdentityNewProductSelector($pdo))->selectNew(['322024'], $limit));

echo "== selektor NEW\n";
$pdo = identity_sqlite_schema();
for ($i = 1; $i <= 12; $i++) {
    wf_insert_row($pdo, wf_product_row($i, 'Produkt testowy ABC' . $i . 'X', 7, $i === 11 ? '46107' : '322024', $i === 12 ? 'missing' : 'present'));
}
wf_insert_head($pdo, 2, 'PENDING', null);
wf_insert_head($pdo, 3, 'ACCEPTED', 900);
wf_insert_head($pdo, 4, 'REVIEW', 901);
wf_insert_head($pdo, 5, 'UNKNOWN', 902);
wf_insert_head($pdo, 6, 'NO_MPN', 903);
wf_insert_head($pdo, 7, 'REJECTED', 904);
wf_insert_head($pdo, 8, 'ACCEPTED', 905, 'cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2'); // wzorzec 3478: stara etykieta reguł
wf_insert_head($pdo, 9, 'AUTO_CANDIDATE', 906);
$ids = $sel($pdo);
sprawdz('S1 bez głowy -> NEW; S2 PENDING bez oceny -> NEW (retry)', in_array(1, $ids, true) && in_array(2, $ids, true), json_encode($ids));
sprawdz('S3-S7 ACCEPTED / REVIEW / UNKNOWN / NO_MPN / REJECTED / AUTO_CANDIDATE -> pominięte', array_intersect($ids, [3, 4, 5, 6, 7, 9]) === [], json_encode($ids));
sprawdz('S8 głowa ze STARĄ etykietą reguł (wzorzec 3478) -> pominięta (REVERIFY nie wchodzi do weekly)', !in_array(8, $ids, true));
sprawdz('S9 missing -> pominięty; S10 poza zakresem -> pominięty', !in_array(12, $ids, true) && !in_array(11, $ids, true));
sprawdz('S11 dokładnie NEW: najpierw bez głowy (rosnąco po id), potem PENDING-retry (review kodu REQUIRED 1)', $ids === [1, 10, 2], json_encode($ids));
$c = (new SqlIdentityNewProductSelector($pdo))->scopeCounts(['322024']);
sprawdz('S12 liczniki zakresu: present 10, z oceną 7, NEW 3, PENDING 1 (+ najstarszy PENDING)', $c['scope_present'] === 10 && $c['scope_evaluated'] === 7
    && $c['scope_new'] === 3 && $c['pending_heads'] === 1 && $c['oldest_pending'] === WF_NOW, json_encode($c));
$pdo = identity_sqlite_schema();
for ($i = 1; $i <= 130; $i++) {
    wf_insert_row($pdo, wf_product_row(140 - $i, 'Produkt ABC' . $i . 'X', 7));
}
$a = $sel($pdo, 100);
$b = $sel($pdo, 100);
sprawdz('S13 limit 100 deterministyczny (ORDER BY id, powtarzalny)', count($a) === 100 && $a === $b && $a[0] === 10 && $a[99] === 109, json_encode([$a[0], $a[99]]));
sprawdz('S14 zły zakres / limit -> wyjątek', (static function () use ($pdo): bool {
    foreach ([fn() => (new SqlIdentityNewProductSelector($pdo))->selectNew([], 10), fn() => (new SqlIdentityNewProductSelector($pdo))->selectNew(['32x'], 10),
        fn() => (new SqlIdentityNewProductSelector($pdo))->selectNew(['322024'], 0)] as $fn) {
        try {
            $fn();

            return false;
        } catch (IdentityInvariantException $e) {
        }
    }

    return true;
})());

echo "== registry hash z bazy (M1)\n";
$pdo = identity_sqlite_schema();
sprawdz('M1 pusta manufacturer_aliases -> EMPTY_REGISTRY_HASH (ta sama wartość co pilot 3478)',
    (new SqlManufacturerAliasReader($pdo))->registryHash() === IdentityRegistryHash::EMPTY_REGISTRY_HASH);
$pdo->exec("INSERT INTO manufacturers (id, canonical_name, entity_role, created_at, updated_at) VALUES (1, 'Deye', 'MANUFACTURER', '" . WF_NOW . "', '" . WF_NOW . "')");
$pdo->exec("INSERT INTO manufacturer_aliases (manufacturer_id, alias, alias_key, match_kind, source, is_active, created_at) VALUES (1, 'Deye', 'DEYE', 'BRAND_TOKEN', 'operator', 1, '" . WF_NOW . "')");
$h = (new SqlManufacturerAliasReader($pdo))->registryHash();
sprawdz('M2 aktywny alias zmienia hash deterministycznie (IdentityRegistryHash)', $h !== IdentityRegistryHash::EMPTY_REGISTRY_HASH
    && $h === IdentityRegistryHash::compute([['manufacturer_id' => 1, 'alias_key' => 'DEYE', 'match_kind' => 'BRAND_TOKEN', 'supplier_scope' => '', 'is_active' => 1]]));

echo "== runner: blokada, dry-run bez zapisu\n";
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$f = [];
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), false, $lines)->run(['apply' => true]);
sprawdz('R1 blokada zajęta -> LOCKED, exit 0, zero zapisu', $r['status'] === 'LOCKED' && $r['exit_code'] === 0 && wf_count($pdo, 'sys_sync_runs') === 0
    && wf_count($pdo, 'product_identity') === 0 && $f === []);
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), false, $lines)->run([]);
sprawdz('R2 dry-run: bez blokady (nie blokuje przebiegu apply), ZERO zapisu do bazy, liczy would_publish', $r['exit_code'] === 0
    && $r['summary']['would_publish'] === 6 && wf_count($pdo, 'sys_sync_runs') === 0 && wf_count($pdo, 'product_identity') === 0
    && wf_count($pdo, 'product_identity_evaluations') === 0, json_encode($r['summary']['would_publish']));
sprawdz('R2b dry-run: klasy 322024 (1 VERIFIED, 1 OWN, 1 NO_MPN, 1 BUNDLE, 1 REVIEW, 1 VERIFIED Deye)', $r['summary']['classes'] === [
    'BUSINESS_DECISION_REQUIRED' => 1, 'NO_MPN_CANDIDATE' => 1, 'OPERATOR_SET_CODE' => 1, 'REVIEW' => 1, 'VERIFIED_MANUFACTURER_MPN' => 2],
    json_encode($r['summary']['classes']));

echo "== runner: apply, persistence, idempotencja\n";
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines, $sys)->run(['apply' => true, 'limit' => 100]);
$run = $pdo->query('SELECT * FROM sys_sync_runs')->fetch(PDO::FETCH_ASSOC);
sprawdz('R3 apply: 6 opublikowanych, exit 0, sys_sync_runs complete z meta (JSON), items_seen=6', $r['exit_code'] === 0
    && $r['summary']['published_review'] + $r['summary']['published_unknown'] === 6 && $run['status'] === 'complete'
    && (int) $run['items_seen'] === 6 && json_decode((string) $run['meta'], true)['profile'] === 'jelonek_pv', json_encode([$r['summary']['published_review'], $run['status']]));
$ev = $pdo->query('SELECT e.reason_code, e.suggested_action, e.run_id, e.result_status, e.rules_version, h.verification_status, h.reason_code AS hr,
    h.suggested_action AS hs FROM product_identity_evaluations e JOIN product_identity h ON h.last_evaluation_id = e.id WHERE h.product_id = 1')->fetch(PDO::FETCH_ASSOC);
sprawdz('R4 klasyfikacja w ISTNIEJĄCYCH kolumnach: ocena + głowa reason_code/suggested_action, run_id -> sys_sync_runs, rules v3',
    $ev['reason_code'] === 'VERIFIED_MANUFACTURER_MPN' && $ev['suggested_action'] === 'ACCEPT_CANDIDATE' && (int) $ev['run_id'] === (int) $run['id']
    && $ev['hr'] === 'VERIFIED_MANUFACTURER_MPN' && $ev['hs'] === 'ACCEPT_CANDIDATE' && $ev['rules_version'] === 'cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3',
    json_encode($ev));
sprawdz('R5 ZERO AutoAccept: VERIFIED zostaje REVIEW (ocena i głowa), zero decyzji, zero accepted_code', $ev['result_status'] === 'REVIEW'
    && $ev['verification_status'] === 'REVIEW' && wf_count($pdo, 'product_identity_decisions') === 0
    && wf_count($pdo, 'product_identity', 'accepted_code IS NOT NULL') === 0);
sprawdz('R6 sys_logs przez callback tylko w apply (1 wpis SUMMARY info)', $sys === [['info', 'SUMMARY']], json_encode($sys));
$r2 = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('R7 idempotentny rerun: 0 wybranych, 0 nowych ocen, skipped_already_processed=6', $r2['summary']['selected'] === 0
    && wf_count($pdo, 'product_identity_evaluations') === 6 && $r2['summary']['skipped_already_processed'] === 6, json_encode($r2['summary']['selected']));

echo "== runner: błąd przejściowy -> PENDING -> retry\n";
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$f = [];
$r = wf_runner($pdo, wf_jelonek_profile([WF_DOC_GOODWE => ['status' => 'TIMEOUT'], WF_DOC_DEYE => $okNet[WF_DOC_DEYE]], null, $f), true, $lines)->run(['apply' => true]);
$pend = $pdo->query("SELECT product_id FROM product_identity WHERE verification_status = 'PENDING' AND last_evaluation_id IS NULL ORDER BY product_id")->fetchAll(PDO::FETCH_COLUMN);
sprawdz('T1 timeout producenta: produkt GoodWe zostaje PENDING bez oceny (nie fałszywy REVIEW), exit 3', $r['exit_code'] === 3
    && $pend === [1] && wf_count($pdo, 'product_identity_evaluations', 'identity_id = (SELECT id FROM product_identity WHERE product_id = 1)') === 0
    && $r['summary']['pending_transient'] === 1, json_encode([$pend, $r['summary']['pending_transient']]));
sprawdz('T2 kolejny weekly wybiera WYŁĄCZNIE produkt do retry', $sel($pdo) === [1], json_encode($sel($pdo)));
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
$st = $pdo->query('SELECT verification_status, reason_code FROM product_identity WHERE product_id = 1')->fetch(PDO::FETCH_ASSOC);
sprawdz('T3 po powrocie źródła: retry publikuje VERIFIED/REVIEW, selektor pusty', $r['exit_code'] === 0 && $st['verification_status'] === 'REVIEW'
    && $st['reason_code'] === 'VERIFIED_MANUFACTURER_MPN' && $sel($pdo) === [], json_encode($st));

$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$att = new WfFakeSource([]);
$att->halt = true;
$r = wf_runner($pdo, wf_jelonek_profile($okNet, $att, $f), true, $lines)->run(['apply' => true]);
sprawdz('T4 źródło załączników zatrzymane: ŻADEN produkt szukający evidence nie dostaje REVIEW; tylko zestaw (bez szukania) publikowany',
    $r['summary']['pending_transient'] === 5 && wf_count($pdo, 'product_identity_evaluations') === 1 && $r['exit_code'] === 3,
    json_encode([$r['summary']['pending_transient'], wf_count($pdo, 'product_identity_evaluations')]));

$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$failing = new class ($okNet) implements IdentityProfile {
    private JelonekPvIdentityProfile $inner;
    public function __construct(array $net)
    {
        $f = [];
        $this->inner = wf_jelonek_profile($net, null, $f);
    }
    public function profileId(): string { return 'failing'; }
    public function scopeCategoryIds(): array { return ['322024']; }
    public function identityInput(array $r): array { return $this->inner->identityInput($r); }
    public function prepare(array $rows): void { throw new IdentitySourceHaltedException('ATTACHMENTS_LISTING_HTTP_NOT_200'); }
    public function plan(array $r, array $i): array { return $this->inner->plan($r, $i); }
    public function evidenceSources(): array { return $this->inner->evidenceSources(); }
    public function classify(array $f, ?array $r): array { return $this->inner->classify($f, $r); }
    public function haltedSources(): array { return []; }
};
$r = wf_runner($pdo, $failing, true, $lines)->run(['apply' => true]);
$run = $pdo->query('SELECT status FROM sys_sync_runs')->fetchColumn();
sprawdz('T5 niepełny listing źródła (prepare) -> przebieg failed, exit 3, NIC nie opublikowane, produkty zostają NEW', $r['exit_code'] === 3
    && $run === 'failed' && wf_count($pdo, 'product_identity') === 0 && count($sel($pdo)) === 6, json_encode([$r['exit_code'], $run]));

echo "== runner: błąd pojedynczego produktu, crash, osierocony przebieg\n";
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$pdo->exec("UPDATE products SET raw_json = 'nie-json' WHERE id = 3");
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('E1 wyjątek w jednym produkcie: errors=1, exit 1, pozostałe 5 opublikowane, błędny zostaje NEW (bez treści w logu)',
    $r['summary']['errors'] === 1 && $r['exit_code'] === 1 && wf_count($pdo, 'product_identity_evaluations') === 5 && $sel($pdo) === [3]
    && str_contains($r['summary']['error_samples'][0], 'product_id=3 IdentityAdapterException @'), json_encode($r['summary']['error_samples']));
$pdo->exec("INSERT INTO sys_sync_runs (source, entity, started_at, status) VALUES ('identity', 'mpn', '2026-09-16 03:00:00', 'running')");
$pdo->exec("INSERT INTO sys_sync_runs (source, entity, started_at, status) VALUES ('shoper', 'products', '2026-09-16 03:00:00', 'running')");
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('E2 osierocony `running` TEGO joba domknięty jako failed (cudzy job nietknięty)', $r['summary']['orphans_reaped'] === 1
    && wf_count($pdo, 'sys_sync_runs', "source = 'shoper' AND status = 'running'") === 1
    && wf_count($pdo, 'sys_sync_runs', "source = 'identity' AND status = 'running'") === 0);
// crash w połowie paczki = przebieg przerwany po N produktach: symulacja limitem (produkty opublikowane są DONE, reszta NEW)
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true, 'limit' => 2]);
sprawdz('E3 przerwany przebieg: 2 DONE, 4 NEW — kolejny przebieg bierze wyłącznie resztę (brak podwójnego przetwarzania)',
    wf_count($pdo, 'product_identity_evaluations') === 2 && $sel($pdo) === [3, 4, 5, 6], json_encode($sel($pdo)));
wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('E4 po drugim przebiegu: 6 ocen (każdy produkt raz), selektor pusty', wf_count($pdo, 'product_identity_evaluations') === 6 && $sel($pdo) === []);

echo "== maintenance wyłącznie jawnie (REVERIFY)\n";
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
$h = $pdo->query('SELECT * FROM product_identity WHERE product_id = 6')->fetch(PDO::FETCH_ASSOC);
$cand = $pdo->query("SELECT c.id FROM product_identity_candidates c WHERE c.evaluation_id = {$h['last_evaluation_id']} AND c.candidate_source = 'name_token'
    AND c.candidate_key = 'SUN-10K-SG04LP3-EU'")->fetchColumn();
$evid = $pdo->query("SELECT id FROM product_identity_evidence WHERE candidate_id = {$cand} AND result = 'FOUND'")->fetchColumn();
$d = (new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo)))->apply(['identity_id' => (int) $h['id'], 'action' => 'ACCEPT_CANDIDATE',
    'candidate_id' => (int) $cand, 'evidence_id' => (int) $evid, 'decided_by' => 'operator', 'seen_fingerprint' => $h['identity_fingerprint'],
    'seen_rules' => $h['rules_version'], 'seen_revision' => (int) $h['revision']]);
$pdo->exec("UPDATE product_identity SET rules_version = 'cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2' WHERE product_id = 6"); // wzorzec 3478
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
$dec = $pdo->query('SELECT status FROM product_identity_decisions')->fetchColumn();
sprawdz('X1 weekly NIE rusza zaakceptowanej głowy ze starą etykietą reguł (decyzja ACTIVE nietknięta)', $d['status'] === 'APPLIED'
    && $r['summary']['selected'] === 0 && $dec === 'ACTIVE', json_encode([$d, $dec]));
sprawdz('X2 maintenance bez listy produktów = wyjątek (nigdy „wszystko")', (static function () use ($pdo, $okNet): bool {
    try {
        $f = [];
        wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true)->run(['apply' => true, 'maintenance' => 'reverify']);

        return false;
    } catch (IdentityInvariantException $e) {
        return true;
    }
})());
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true, 'maintenance' => 'reverify', 'product_ids' => [6]]);
$dec = $pdo->query('SELECT status FROM product_identity_decisions')->fetchColumn();
$tr = $pdo->query("SELECT triage, trigger_ref FROM product_identity_evaluations e JOIN product_identity h ON h.last_evaluation_id = e.id WHERE h.product_id = 6")->fetch(PDO::FETCH_ASSOC);
sprawdz('X3 jawny maintenance=reverify: REVERIFY rules, decyzja -> SUPERSEDED_PENDING_REVIEW (tylko wskazany produkt)',
    $r['summary']['selected'] === 1 && $tr === ['triage' => 'REVERIFY', 'trigger_ref' => 'rules'] && $dec === 'SUPERSEDED_PENDING_REVIEW', json_encode([$tr, $dec]));

echo "== symulacja stanu PO BACKFILLU\n";
$pdo = identity_sqlite_schema();
for ($i = 1; $i <= 40; $i++) {
    wf_insert_row($pdo, wf_product_row($i, $i % 2 === 0 ? 'EMS Klema końcowa H=40mm nr ' . $i : 'GoodWe GW12K-ET-20 G2 falownik ' . $i, $i % 2 === 0 ? 9 : 7));
}
wf_insert_head($pdo, 40, 'ACCEPTED', 950, 'cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2'); // pilot-like
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true, 'limit' => 1000]);
sprawdz('B1 backfill = TEN SAM runner z większym limitem: 39 opublikowanych, głowa pilota pominięta', $r['summary']['selected'] === 39
    && wf_count($pdo, 'product_identity_evaluations') === 39, json_encode($r['summary']['selected']));
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('B2 kolejny weekly po backfillu: ZERO starych produktów', $r['summary']['selected'] === 0 && $r['summary']['skipped_already_processed'] === 40);
wf_insert_row($pdo, wf_product_row(41, 'Deye SUN-10K-SG04LP3-EU falownik nowy', 8));
$r = wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('B3 nowy produkt po backfillu: weekly wybiera WYŁĄCZNIE go', $r['summary']['selected'] === 1 && wf_count($pdo, 'product_identity_evaluations') === 40
    && $pdo->query('SELECT reason_code FROM product_identity WHERE product_id = 41')->fetchColumn() === 'VERIFIED_MANUFACTURER_MPN');

echo "== architektura: profil innej branży (opony) bez zmian rdzenia\n";
$pdo = identity_sqlite_schema();
$tyre = static fn(int $id, string $code): array => ['id' => $id, 'shoper_product_id' => 5000 + $id, 'availability_status' => 'present',
    'allegro_category_id' => '999', 'raw_json' => json_encode(['title' => 'Opona 205/55 R16 model ' . $code, 'tyre' => ['model_code' => $code]])];
foreach ([$tyre(1, 'PZ4-2055516'), $tyre(2, 'EC6-2055516')] as $row) {
    $pdo->prepare('INSERT INTO products (id, shoper_product_id, allegro_category_id, availability_status, raw_json) VALUES (?, ?, ?, ?, ?)')
        ->execute([$row['id'], $row['shoper_product_id'], $row['allegro_category_id'], $row['availability_status'], $row['raw_json']]);
}
$src = new WfFakeSource([1 => [wf_doc('https://tyres.example/pz4.pdf', 'Katalog PZ4-2055516 opona letnia', 'manufacturer_datasheet')]]);
$r = wf_runner($pdo, new WfTyreProfile($src), true, $lines)->run(['apply' => true]);
$rows = $pdo->query('SELECT product_id, supplier_id, reason_code, suggested_action FROM product_identity ORDER BY product_id')->fetchAll(PDO::FETCH_ASSOC);
sprawdz('A1 inny dostawca/branża: ten sam runner + publisher + selektor, zmiana tylko adaptera', $r['exit_code'] === 0 && $rows === [
    ['product_id' => 1, 'supplier_id' => 'tyres_wholesale', 'reason_code' => 'VERIFIED_MANUFACTURER_MPN', 'suggested_action' => 'ACCEPT_CANDIDATE'],
    ['product_id' => 2, 'supplier_id' => 'tyres_wholesale', 'reason_code' => 'REVIEW', 'suggested_action' => 'REVIEW_MPN']], json_encode($rows));

echo "== publisher: walidacja classification / run_id\n";
$pdo = identity_sqlite_schema();
wf_insert_row($pdo, wf_product_row(1, 'GoodWe GW12K-ET-20 G2 falownik', 7));
$prof = wf_jelonek_profile($okNet, null, $f);
$in = $prof->identityInput(wf_product_row(1, 'GoodWe GW12K-ET-20 G2 falownik', 7));
$boot = (new SqlIdentityBootstrap($pdo))->bootstrapHead($in, IdentityRegistryHash::EMPTY_REGISTRY_HASH, null, WF_NOW);
$pubIn = ['identity_id' => (int) $boot['identity_id'], 'adapter' => $in, 'code' => ['rules_version' => IdentityRulesVersion::current(),
    'registry_hash' => IdentityRegistryHash::EMPTY_REGISTRY_HASH, 'enabled_paths' => [], 'freshness_days' => null, 'now' => new DateTimeImmutable(WF_NOW)],
    'candidates' => IdentityCandidateExtractor::extract($in['identity_fields']), 'evidence' => [], 'now' => WF_NOW];
$pubErr = static function (array $over) use ($pdo, $pubIn): string {
    try {
        (new SqlIdentityEvaluationPublisher($pdo, new SqlIdentityState($pdo)))->publish($over + $pubIn);

        return '';
    } catch (\Throwable $e) {
        return get_class($e);
    }
};
sprawdz('V1 suggested_action spoza listy -> odmowa przed SQL', $pubErr(['classification' => ['reason_code' => 'X', 'suggested_action' => 'AUTO_ACCEPT']]) === 'IdentityAdapterException');
sprawdz('V2 reason_code o złym kształcie -> odmowa', $pubErr(['classification' => ['reason_code' => 'x y', 'suggested_action' => 'REVIEW_MPN']]) === 'IdentityAdapterException');
sprawdz('V3 run_id nieistniejący -> FK (fail-closed, zero zapisu)', $pubErr(['run_id' => 777]) !== '' && wf_count($pdo, 'product_identity_evaluations') === 0);
sprawdz('V4 bez classification: zachowanie jak dotąd (suggested z kandydatów, reason NULL)', $pubErr([]) === ''
    && $pdo->query('SELECT suggested_action FROM product_identity_evaluations')->fetchColumn() === 'ACCEPT_CANDIDATE'
    && $pdo->query('SELECT reason_code FROM product_identity_evaluations')->fetchColumn() === null);

echo "== poprawki po review (REQUIRED)\n";
// R-code-1: trwale przejściowe PENDING nie głodzą nigdy nieprzetworzonych produktów
$pdo = identity_sqlite_schema();
for ($i = 1; $i <= 101; $i++) {
    wf_insert_row($pdo, wf_product_row($i, 'Produkt ABC' . $i . 'X', 7));
    wf_insert_head($pdo, $i, 'PENDING', null);
}
wf_insert_row($pdo, wf_product_row(500, 'Produkt nowy XYZ500', 7));
$ids = $sel($pdo, 100);
sprawdz('Q1 101 głów PENDING (niższe id) + 1 nowy produkt: nowy produkt PIERWSZY w oknie 100 (bez głodzenia)', count($ids) === 100 && $ids[0] === 500
    && $ids[1] === 1 && $ids[99] === 99, json_encode([$ids[0], $ids[1], $ids[99]]));
// R-db-1: utrata połączenia z bazą przerywa paczkę (nie mnoży błędów), przebieg failed, reszta zostaje NEW
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$lost = new class ($okNet) implements IdentityProfile {
    private JelonekPvIdentityProfile $inner;
    public int $plans = 0;
    public function __construct(array $net)
    {
        $f = [];
        $this->inner = wf_jelonek_profile($net, null, $f);
    }
    public function profileId(): string { return 'lost'; }
    public function scopeCategoryIds(): array { return ['322024']; }
    public function identityInput(array $r): array { return $this->inner->identityInput($r); }
    public function prepare(array $rows): void { }
    public function plan(array $r, array $i): array
    {
        if (++$this->plans === 2) {
            $pe = new PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away');
            $pe->errorInfo = ['HY000', 2006, 'MySQL server has gone away'];
            throw new IdentityAdapterException('SqlIdentityEvaluationPublisher: błąd PDO', 0, $pe);
        }

        return $this->inner->plan($r, $i);
    }
    public function evidenceSources(): array { return $this->inner->evidenceSources(); }
    public function classify(array $f, ?array $r): array { return $this->inner->classify($f, $r); }
    public function haltedSources(): array { return []; }
};
$r = wf_runner($pdo, $lost, true, $lines)->run(['apply' => true]);
$run = $pdo->query('SELECT status FROM sys_sync_runs')->fetchColumn();
sprawdz('Q2 zerwane połączenie (2006 w łańcuchu): STOP po 2. produkcie, failed, exit 1, 1 opublikowany, 5 zostaje NEW',
    $r['exit_code'] === 1 && $run === 'failed' && ($r['summary']['connection_lost'] ?? false) === true && $lost->plans === 2
    && wf_count($pdo, 'product_identity_evaluations') === 1 && count($sel($pdo)) === 5, json_encode([$r['exit_code'], $run, $lost->plans]));
sprawdz('Q3 isConnectionLost: 2006/2013 tak, inne PDO nie', IdentityMpnRunner::isConnectionLost(new IdentityAdapterException('x', 0, (static function (): PDOException {
    $e = new PDOException('Lost connection to MySQL server during query');

    return $e;
})())) && !IdentityMpnRunner::isConnectionLost(new PDOException('SQLSTATE[23000]: duplicate')));
// R-code-NB1 / test-NB2: błąd produktu -> przebieg failed (nie complete); wyjątek poza pętlą po startRun -> failed, exit 1
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$pdo->exec("UPDATE products SET raw_json = 'nie-json' WHERE id = 3");
wf_runner($pdo, wf_jelonek_profile($okNet, null, $f), true, $lines)->run(['apply' => true]);
sprawdz('Q4 błąd produktu -> sys_sync_runs failed (liczniki w meta), nie complete', $pdo->query('SELECT status FROM sys_sync_runs')->fetchColumn() === 'failed'
    && json_decode((string) $pdo->query('SELECT meta FROM sys_sync_runs')->fetchColumn(), true)['errors'] === 1);
$pdo = identity_sqlite_schema();
wf_catalog($pdo);
$boom = new class ($okNet) implements IdentityProfile {
    private JelonekPvIdentityProfile $inner;
    public function __construct(array $net)
    {
        $f = [];
        $this->inner = wf_jelonek_profile($net, null, $f);
    }
    public function profileId(): string { return 'boom'; }
    public function scopeCategoryIds(): array { return ['322024']; }
    public function identityInput(array $r): array { return $this->inner->identityInput($r); }
    public function prepare(array $rows): void { }
    public function plan(array $r, array $i): array { return $this->inner->plan($r, $i); }
    public function evidenceSources(): array { return $this->inner->evidenceSources(); }
    public function classify(array $f, ?array $r): array { return $this->inner->classify($f, $r); }
    public function haltedSources(): array { throw new RuntimeException('awaria po pętli'); }
};
$r = wf_runner($pdo, $boom, true, $lines)->run(['apply' => true]);
sprawdz('Q5 wyjątek przebiegu po startRun: failed, exit 1, wiersz sys_sync_runs domknięty (nie running), bez treści wyjątku',
    $r['exit_code'] === 1 && $pdo->query('SELECT status FROM sys_sync_runs')->fetchColumn() === 'failed'
    && str_starts_with(end($r['summary']['error_samples']), 'run RuntimeException @') && !str_contains(implode(' ', $r['summary']['error_samples']), 'awaria'));
// test-NB9: bootstrap OK, publikacja odrzucona (duplikat kandydata) -> głowa PENDING, produkt wraca w kolejnym przebiegu
$pdo = identity_sqlite_schema();
wf_insert_row($pdo, wf_product_row(1, 'GoodWe GW12K-ET-20 G2 falownik', 7));
$dupProfile = new class ($okNet) implements IdentityProfile {
    private JelonekPvIdentityProfile $inner;
    public function __construct(array $net)
    {
        $f = [];
        $this->inner = wf_jelonek_profile($net, null, $f);
    }
    public function profileId(): string { return 'dup'; }
    public function scopeCategoryIds(): array { return ['322024']; }
    public function identityInput(array $r): array { return $this->inner->identityInput($r); }
    public function prepare(array $rows): void { }
    public function plan(array $r, array $i): array
    {
        $p = $this->inner->plan($r, $i);
        $p['candidates'][] = $p['candidates'][0];

        return $p;
    }
    public function evidenceSources(): array { return $this->inner->evidenceSources(); }
    public function classify(array $f, ?array $r): array { return $this->inner->classify($f, $r); }
    public function haltedSources(): array { return []; }
};
$r = wf_runner($pdo, $dupProfile, true, $lines)->run(['apply' => true]);
sprawdz('Q6 publikacja odrzucona po bootstrapie: głowa PENDING bez oceny, errors=1, produkt wraca do NEW', $r['summary']['errors'] === 1
    && wf_count($pdo, 'product_identity', "verification_status = 'PENDING' AND last_evaluation_id IS NULL") === 1
    && wf_count($pdo, 'product_identity_evaluations') === 0 && $sel($pdo) === [1]);
// code-NB3: produkt bez wiersza RAW -> błąd PRODUKTU (nie cicha ocena bez załączników); inne produkty przetwarzane
$fileRow = static fn(int $fileId, int $trId): array => ['active' => '1', 'add_date' => '2024-01-15 12:34:56', 'description' => '',
    'file_id' => (string) $fileId, 'file_name' => sprintf('%032x', $fileId), 'file_size' => '10', 'name' => 'Karta.pdf', 'order' => '1',
    'translation_id' => (string) $trId, 'type' => '0'];
$apiGet = static fn(string $url): array => ['http_code' => 200, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null,
    'raw' => json_encode(['count' => '1', 'pages' => 1, 'page' => 1, 'list' => [$fileRow(1, 701)]])];
$rawLoader = static fn(array $ids): array => [['product_id' => 10001, 'data_json' => json_encode(['translations' => ['pl_PL' => [
    'translation_id' => 701, 'product_id' => 10001, 'permalink' => 'https://sklep.example/p/10001']]])]];
$pdfFetch = static fn(string $u): array => ['status' => 'HTTP_NOT_200', 'http_code' => 404, 'bytes' => null, 'sha256' => null, 'size' => 0];
$factory = JelonekPvIdentityProfile::attachmentSourceFactory($rawLoader, $apiGet, 'https://api.example', 'sklep.example', $pdfFetch,
    static fn(string $b): array => ['status' => 'OK', 'text' => '', 'joined' => 0], static function (int $ms): void {
    }, 5, 0);
$src = $factory([wf_product_row(1, 'A', 7), wf_product_row(2, 'B', 7)]);
$err = '';
try {
    $src->documentsFor(wf_product_row(2, 'B', 7));
} catch (IdentityAdapterException $e) {
    $err = $e->getMessage();
}
sprawdz('Q7 fabryka załączników: produkt bez RAW -> ATTACHMENTS_RAW_ROW_MISSING (błąd produktu); produkt z RAW sprawdzany (404 = dokument bez tekstu)',
    $err === 'ATTACHMENTS_RAW_ROW_MISSING' && count($src->documentsFor(wf_product_row(1, 'A', 7))) === 1, $err);
$bad = JelonekPvIdentityProfile::attachmentSourceFactory($rawLoader, $apiGet, 'https://api.example', 'inny-sklep.example', $pdfFetch,
    static fn(string $b): array => [], static function (int $ms): void {
    }, 5, 0);
sprawdz('Q8 fabryka załączników: host RAW != kotwica operatora -> IdentitySourceHaltedException (przebieg nic nie publikuje)', (static function () use ($bad): bool {
    try {
        $bad([wf_product_row(1, 'A', 7)]);

        return false;
    } catch (IdentitySourceHaltedException $e) {
        return $e->getMessage() === 'ATTACHMENTS_STOREFRONT_ANCHOR_MISMATCH';
    }
})());

echo "== cron entry: argumenty\n";
define('IDENTITY_MPN_RUN_NO_MAIN', true);
require_once __DIR__ . '/../cron/identity_mpn_run.php';
$weekly = identity_mpn_parse_args(['x', '--apply', '--limit=100', '--profile=jelonek_pv']);
sprawdz('K1 argumenty wrappera weekly: apply, limit 100, profil, BEZ maintenance', $weekly === ['apply' => true, 'limit' => 100,
    'profile' => 'jelonek_pv', 'maintenance' => null, 'product_ids' => null], json_encode($weekly));
sprawdz('K2 domyślnie DRY-RUN, limit 100', identity_mpn_parse_args(['x'])['apply'] === false && identity_mpn_parse_args(['x'])['limit'] === 100);
sprawdz('K3 odrzucone: maintenance bez listy, lista bez maintenance, zły tryb, limit 0 / 1001, --apply=1, nieznany profil, duplikat', (static function (): bool {
    foreach ([['x', '--maintenance=reverify'], ['x', '--product-ids=1,2'], ['x', '--maintenance=all', '--product-ids=1'], ['x', '--limit=0'],
        ['x', '--limit=1001'], ['x', '--apply=1'], ['x', '--profile=tyres'], ['x', '--apply', '--apply'], ['x', 'apply']] as $argv) {
        try {
            identity_mpn_parse_args($argv);

            return false;
        } catch (InvalidArgumentException $e) {
        }
    }

    return identity_mpn_parse_args(['x', '--maintenance=reverify', '--product-ids=3478,1'])['product_ids'] === [3478, 1];
})());

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
