<?php
declare(strict_types=1);
/**
 * Testy kolejki operatora (run B+C): SqlIdentityQueue + CLI identity_queue_export.php / identity_queue_apply.php.
 * Eksport z identyfikatorami do bezpiecznej decyzji, dry-run = te same reguły co writer bez zapisu, apply WYŁĄCZNIE
 * przez SqlIdentityDecisionWriter (append-only, STALE, C1, own, NO_MPN), odmowy: stale / zły fingerprint /
 * zły kandydat / złe evidence / ACCEPT bez evidence / duplikat w pliku; neutralizacja formuł arkusza.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_queue_test.php
 * ZERO bazy produkcyjnej / config / sieci: SQLite :memory:, sieć fałszywa, pliki CSV w katalogu tymczasowym.
 */

require_once __DIR__ . '/support/identity_workflow_fixtures.php';
define('IDENTITY_QUEUE_EXPORT_NO_MAIN', true);
define('IDENTITY_QUEUE_APPLY_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_queue_export.php';
require_once __DIR__ . '/../scripts/manual/identity_queue_apply.php';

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
    echo "FAIL  wymagane pdo_sqlite + ext/intl — uruchom: php -d extension=intl tests/identity_queue_test.php\n";
    exit(2);
}

$okNet = [WF_DOC_GOODWE => ['status' => 'OK', 'text' => 'GoodWe ET GW12K-ET-20 GW10K-ET-20'],
    WF_DOC_DEYE => ['status' => 'OK', 'text' => 'Deye SUN-10K-SG04LP3-EU']];

/** Baza po przebiegu runnera: 1 VERIFIED GoodWe, 2 OWN, 3 NO_MPN, 4 BUNDLE, 5 REVIEW, 6 VERIFIED Deye, 7 formuła w nazwie. */
function wq_db(array $net): PDO
{
    $pdo = identity_sqlite_schema();
    foreach ([
        wf_product_row(1, 'GoodWe GW12K-ET-20 G2, AFCI, falownik hybrydowy', 7),
        wf_product_row(2, 'EMS Klema końcowa H=40mm, L=50mm', 9),
        wf_product_row(3, 'Klema montażowa skrajna dla T=30mm', 0),
        wf_product_row(4, 'GoodWe zestaw: falownik GW10KN-ET + bateria', 7),
        wf_product_row(5, 'FoxESS T15-G3, 2MPPT, Wifi, falownik', 11),
        wf_product_row(6, 'Deye SUN-10K-SG04LP3-EU falownik', 8),
        wf_product_row(7, '=HYPERLINK("x") Klema AB12', 0),
    ] as $row) {
        wf_insert_row($pdo, $row);
    }
    $f = [];
    wf_runner($pdo, wf_jelonek_profile($net, null, $f), true)->run(['apply' => true]);

    return $pdo;
}

/** @return array<int, array<string, mixed>> identity_id => wiersz eksportu */
function wq_by_product(array $rows): array
{
    $out = [];
    foreach ($rows as $r) {
        $out[(int) $r['product_id']] = $r;
    }

    return $out;
}

$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'wq_' . getmypid();
@mkdir($tmp);

echo "== eksport\n";
$pdo = wq_db($okNet);
$rows = (new SqlIdentityQueue($pdo))->exportRows();
$by = wq_by_product($rows);
sprawdz('Q1 eksport: 7 pozycji kolejki (REVIEW/UNKNOWN), kolumny w kontrakcie', count($rows) === 7 && array_keys($rows[0]) === SqlIdentityQueue::COLUMNS);
$v = $by[1];
sprawdz('Q2 VERIFIED: sugerowany kandydat + evidence (oficjalne tier A), wstępnie wpisane decision_candidate/evidence_id, decision_action PUSTE',
    $v['reason_code'] === 'VERIFIED_MANUFACTURER_MPN' && $v['suggested_code'] === 'GW12K-ET-20' && $v['decision_candidate_id'] === $v['suggested_candidate_id']
    && $v['decision_evidence_id'] === $v['suggested_evidence_id'] && $v['decision_action'] === '' && str_contains($v['suggested_evidence'], 'tier=A official=1'),
    json_encode($v));
sprawdz('Q3 pozycja bez evidence: brak wstępnych id (operator decyduje sam)', $by[2]['suggested_candidate_id'] === '' && $by[2]['decision_candidate_id'] === ''
    && $by[2]['suggested_action'] === 'SET_OWN_CODE');
sprawdz('Q4 fingerprint 64 hex, revision, rules_version z głowy', preg_match('/^[0-9a-f]{64}$/', $v['fingerprint']) === 1 && $v['revision'] === 1
    && $v['rules_version'] === 'cand-v3|dec-v3|brand-v1|pdfnorm-v2|host-v3');
$only = (new SqlIdentityQueue($pdo))->exportRows('VERIFIED_MANUFACTURER_MPN');
sprawdz('Q5 filtr --reason', count($only) === 2 && array_unique(array_column($only, 'reason_code')) === ['VERIFIED_MANUFACTURER_MPN']);
$csv = $tmp . DIRECTORY_SEPARATOR . 'q.csv';
$lines = [];
identity_queue_export_run(['out' => $csv, 'reason' => null], $pdo, static function (string $l) use (&$lines): void {
    $lines[] = $l;
});
$raw = (string) file_get_contents($csv);
sprawdz('Q6 CSV: BOM, separator `;`, formuła w nazwie zneutralizowana prefiksem apostrofu', str_starts_with($raw, "\xEF\xBB\xBF")
    && str_contains($raw, "'=HYPERLINK") && !str_contains($raw, ';=HYPERLINK') && !str_contains($raw, ';"=HYPERLINK'));
$back = identity_queue_read_csv($csv);
sprawdz('Q7 CSV roundtrip: te same pozycje i identyfikatory', count($back) === 7 && $back[0]['identity_id'] === (string) $rows[0]['identity_id']
    && $back[0]['fingerprint'] === $rows[0]['fingerprint']);

echo "== dry-run = reguły writera, zero zapisu\n";
$accept = $by[1];
$accept['decision_action'] = 'ACCEPT_CANDIDATE';
$own = $by[2];
$own['decision_action'] = 'SET_CODE';
$own['decision_value'] = 'SL-EMS-KK-40';
$own['decision_own'] = '1';
$nompn = $by[3];
$nompn['decision_action'] = 'MARK_NO_MPN';
$q = new SqlIdentityQueue($pdo);
$res = $q->apply([$accept, $own, $nompn], 'operator.test', false);
sprawdz('D1 dry-run: 3 x WOULD_APPLY, ZERO decyzji w bazie', array_column($res, 'result') === ['WOULD_APPLY', 'WOULD_APPLY', 'WOULD_APPLY']
    && wf_count($pdo, 'product_identity_decisions') === 0, json_encode($res));
sprawdz('D2 dry-run ACCEPT bierze kod kandydata (nie wartość z pliku)', str_contains($res[0]['detail'], 'value=GW12K-ET-20'), $res[0]['detail']);

echo "== apply przez SqlIdentityDecisionWriter\n";
$res = $q->apply([$accept, $own, $nompn], 'operator.test', true);
$heads = $pdo->query('SELECT product_id, verification_status, accepted_code, accepted_source_type FROM product_identity WHERE product_id IN (1,2,3) ORDER BY product_id')
    ->fetchAll(PDO::FETCH_ASSOC);
sprawdz('A1 apply: 3 x APPLIED; ACCEPT -> ACCEPTED z kodem kandydata; SET_CODE own -> ACCEPTED kod własny; MARK_NO_MPN -> NO_MPN',
    array_column($res, 'result') === ['APPLIED', 'APPLIED', 'APPLIED'] && $heads === [
        ['product_id' => 1, 'verification_status' => 'ACCEPTED', 'accepted_code' => 'GW12K-ET-20', 'accepted_source_type' => 'operator'],
        ['product_id' => 2, 'verification_status' => 'ACCEPTED', 'accepted_code' => 'SL-EMS-KK-40', 'accepted_source_type' => 'operator'],
        // IdentityRecomputeHead: decyzja Dc (także MARK_NO_MPN) -> accepted_source_type='operator' (kto zamknął), bez kodu
        ['product_id' => 3, 'verification_status' => 'NO_MPN', 'accepted_code' => null, 'accepted_source_type' => 'operator']], json_encode([$res, $heads]));
$d = $pdo->query('SELECT action, is_own_code, evidence_id, decided_by, status FROM product_identity_decisions ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
sprawdz('A2 decyzje: ACCEPT z evidence_id, SET_CODE is_own_code=1, decided_by z --by, ACTIVE', $d[0]['action'] === 'ACCEPT_CANDIDATE'
    && (int) $d[0]['evidence_id'] === (int) $accept['decision_evidence_id'] && (int) $d[1]['is_own_code'] === 1 && $d[2]['action'] === 'MARK_NO_MPN'
    && $d[0]['decided_by'] === 'operator.test' && array_unique(array_column($d, 'status')) === ['ACTIVE'], json_encode($d));
$again = $q->apply([$accept], 'operator.test', true);
sprawdz('A3 ten sam plik drugi raz -> REFUSED STALE_DECISION (revision wzrosło), zero nowych decyzji', $again[0]['result'] === 'REFUSED'
    && $again[0]['detail'] === 'STALE_DECISION' && wf_count($pdo, 'product_identity_decisions') === 3, json_encode($again));
// append-only: nowa decyzja z aktualnym stanem zastępuje poprzednią (REPLACED), nic nie jest nadpisane
$fresh = wq_by_product((new SqlIdentityQueue($pdo))->exportRows());
sprawdz('A4 pozycje z decyzją finalną zniknęły z kolejki', !isset($fresh[1]) && !isset($fresh[2]) && !isset($fresh[3]) && isset($fresh[5]));
$h1 = $pdo->query('SELECT * FROM product_identity WHERE product_id = 1')->fetch(PDO::FETCH_ASSOC);
$repl = ['identity_id' => $h1['id'], 'revision' => $h1['revision'], 'fingerprint' => rtrim($h1['identity_fingerprint']), 'rules_version' => $h1['rules_version'],
    'decision_action' => 'SET_CODE', 'decision_value' => 'GW12K-ET-20-X', 'decision_own' => '', 'decision_candidate_id' => '', 'decision_evidence_id' => '', 'decision_note' => ''];
$res = $q->apply([$repl], 'operator.test', true);
$st = $pdo->query('SELECT status FROM product_identity_decisions WHERE identity_id = ' . (int) $h1['id'] . ' ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);
sprawdz('A5 append-only: zastąpienie = nowa decyzja ACTIVE + poprzednia REPLACED (4 wiersze łącznie)', $res[0]['result'] === 'APPLIED'
    && $st === ['REPLACED', 'ACTIVE'] && wf_count($pdo, 'product_identity_decisions') === 4, json_encode([$res, $st]));

echo "== odmowy (fail-closed)\n";
$pdo = wq_db($okNet);
$q = new SqlIdentityQueue($pdo);
$by = wq_by_product($q->exportRows());
$mk = static function (array $row, array $over): array {
    return array_replace($row, $over);
};
$cases = [
    'O1 zła revision -> STALE_DECISION' => [$mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE', 'revision' => '0']), 'WOULD_REFUSE', 'STALE_DECISION'],
    'O2 zły fingerprint -> STALE_DECISION' => [$mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE', 'fingerprint' => str_repeat('b', 64)]), 'WOULD_REFUSE', 'STALE_DECISION'],
    'O3 kandydat innej identity -> CANDIDATE_NOT_CURRENT' => [$mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE',
        'decision_candidate_id' => (string) $by[6]['suggested_candidate_id']]), 'WOULD_REFUSE', 'CANDIDATE_NOT_CURRENT'],
    'O4 evidence innego kandydata -> INVALID (C1)' => [$mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE',
        'decision_evidence_id' => (string) $by[6]['suggested_evidence_id']]), 'INVALID', 'nie należy do evidence oceny E'],
    'O5 ACCEPT bez evidence -> INVALID (MPN tylko z evidence)' => [$mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE', 'decision_evidence_id' => '']), 'INVALID', 'brak decision_evidence_id'],
    'O6 akcja spoza kontraktu (np. AUTO) -> INVALID' => [$mk($by[1], ['decision_action' => 'CONFIRM_OWN_ROLE']), 'INVALID', ''],
    'O7 SET_CODE bez wartości -> INVALID' => [$mk($by[2], ['decision_action' => 'SET_CODE']), 'INVALID', ''],
    'O8 own=1 przy MARK_NO_MPN -> INVALID' => [$mk($by[3], ['decision_action' => 'MARK_NO_MPN', 'decision_own' => '1']), 'INVALID', ''],
    'O9 value przy ACCEPT -> INVALID (ACCEPT bierze kod kandydata)' => [$mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE', 'decision_value' => 'INNY']), 'INVALID', ''],
];
foreach ($cases as $opis => [$row, $exp, $detail]) {
    foreach ([false, true] as $applyMode) {
        $r = $q->apply([$row], 'operator.test', $applyMode)[0];
        $expR = $applyMode && $exp === 'WOULD_REFUSE' ? 'REFUSED' : $exp;
        sprawdz($opis . ($applyMode ? ' [apply]' : ' [dry-run]'), $r['result'] === $expR && ($detail === '' || str_contains($r['detail'], $detail)), json_encode($r));
    }
}
sprawdz('O10 po wszystkich odmowach: ZERO decyzji', wf_count($pdo, 'product_identity_decisions') === 0);
$dup = $mk($by[1], ['decision_action' => 'ACCEPT_CANDIDATE']);
$res = $q->apply([$dup, $dup], 'operator.test', true);
sprawdz('O11 ta sama identity dwa razy w pliku -> oba INVALID DUPLICATE, zero decyzji', array_column($res, 'detail') === ['DUPLICATE_IDENTITY_IN_FILE', 'DUPLICATE_IDENTITY_IN_FILE']
    && wf_count($pdo, 'product_identity_decisions') === 0);
sprawdz('O12 zły --by -> wyjątek', (static function () use ($q, $dup): bool {
    try {
        $q->apply([$dup], 'x', true);

        return false;
    } catch (InvalidArgumentException $e) {
        return true;
    }
})());
$bund = $mk($by[4], ['decision_action' => 'MARK_NO_MPN']);
$res = $q->apply([$bund], 'operator.test', true);
sprawdz('O13 zestaw (DECIDE_BUNDLE) zamknięty istniejącą akcją MARK_NO_MPN', $res[0]['result'] === 'APPLIED'
    && $pdo->query('SELECT verification_status FROM product_identity WHERE product_id = 4')->fetchColumn() === 'NO_MPN');

echo "== CLI apply: kody wyjścia i plik\n";
$pdo = wq_db($okNet);
$csv = $tmp . DIRECTORY_SEPARATOR . 'a.csv';
$rows = (new SqlIdentityQueue($pdo))->exportRows('VERIFIED_MANUFACTURER_MPN');
foreach ($rows as &$r) {
    $r['decision_action'] = 'ACCEPT_CANDIDATE';
}
unset($r);
identity_queue_write_csv($csv, $rows);
$out = [];
$code = identity_queue_apply_run(['file' => $csv, 'by' => 'operator.test', 'apply' => false], $pdo, static function (string $l) use (&$out): void {
    $out[] = $l;
});
sprawdz('C1 CLI dry-run wsadowe zatwierdzenie VERIFIED: exit 0, 2 x WOULD_APPLY, zero zapisu', $code === 0 && str_contains(implode("\n", $out), 'WOULD_APPLY=2')
    && wf_count($pdo, 'product_identity_decisions') === 0, implode(' | ', $out));
$code = identity_queue_apply_run(['file' => $csv, 'by' => 'operator.test', 'apply' => true], $pdo, static function (string $l): void {
});
sprawdz('C2 CLI apply wsadowe: exit 0, 2 decyzje ACCEPT', $code === 0 && wf_count($pdo, 'product_identity_decisions', "action = 'ACCEPT_CANDIDATE'") === 2);
$code = identity_queue_apply_run(['file' => $csv, 'by' => 'operator.test', 'apply' => true], $pdo, static function (string $l): void {
});
sprawdz('C3 powtórka pliku: exit 3 (odmowy STALE), zero nowych decyzji', $code === 3 && wf_count($pdo, 'product_identity_decisions') === 2);
file_put_contents($tmp . DIRECTORY_SEPARATOR . 'bad.csv', "identity_id;decision_action\n1;ACCEPT_CANDIDATE\n");
sprawdz('C4 plik bez kolumn eksportu -> odmowa (InvalidArgumentException)', (static function () use ($tmp): bool {
    try {
        identity_queue_read_csv($tmp . DIRECTORY_SEPARATOR . 'bad.csv');

        return false;
    } catch (InvalidArgumentException $e) {
        return true;
    }
})());
sprawdz('C5 argumenty: --file i --by wymagane; nieznana flaga odrzucona', (static function (): bool {
    foreach ([['x', '--file=a.csv'], ['x', '--by=op'], ['x', '--file=a.csv', '--by=op', '--force']] as $argv) {
        try {
            identity_queue_apply_parse_args($argv);

            return false;
        } catch (InvalidArgumentException $e) {
        }
    }

    return identity_queue_apply_parse_args(['x', '--file=a.csv', '--by=op'])['apply'] === false;
})());
$src = (string) file_get_contents(__DIR__ . '/../lib/identity/repo/SqlIdentityQueue.php');
sprawdz('C5b eksport: --out tylko NOWY plik .csv (istniejący / inne rozszerzenie odrzucone)', (static function () use ($csv): bool {
    foreach ([['x', '--out=' . $csv], ['x', '--out=wynik.php'], ['x']] as $argv) {
        try {
            identity_queue_export_parse_args($argv);

            return false;
        } catch (InvalidArgumentException $e) {
        }
    }

    return identity_queue_export_parse_args(['x', '--out=' . sys_get_temp_dir() . '/nie_istnieje_' . getmypid() . '.csv'])['reason'] === null;
})());
sprawdz('C5c eksport: formuła w supplier_id / source_product_ref też neutralizowana', identity_queue_cell('source_product_ref', '=1+1') === "'=1+1"
    && identity_queue_cell('supplier_id', '@x') === "'@x" && identity_queue_cell('decision_action', '=X') === '=X');
sprawdz('C6 SqlIdentityQueue: zero bezpośrednich zapisów SQL (wyłącznie SqlIdentityDecisionWriter)', preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE)\s/i', $src) !== 1);

foreach (glob($tmp . DIRECTORY_SEPARATOR . '*') ?: [] as $fdel) {
    @unlink($fdel);
}
@rmdir($tmp);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
