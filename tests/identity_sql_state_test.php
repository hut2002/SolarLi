<?php
declare(strict_types=1);
/**
 * Testy kontraktowe SqlIdentityState (MPN / product identity — S5 warstwa odczytu SQL).
 *
 * Uruchomienie:  php tests/identity_sql_state_test.php
 *                (ext/intl NIE wymagane — ten plik nie dotyka IdentityNormalizer)
 *
 * ZERO produkcyjnej bazy, ZERO config.php, ZERO sieci. Schemat i dane budowane w PDO SQLite
 * :memory: (sterownik pdo_sqlite; wyłącznie na potrzeby testu). Reader używa przenośnego SQL
 * (SELECT/WHERE/ORDER BY/LIMIT + placeholdery `?`), więc te same zapytania działają na MariaDB
 * (produkcja) i SQLite (test) — testujemy semantykę scope / ORDER BY / null / fail-closed,
 * NIE dialekt DDL MariaDB (to S10, poza S5).
 *
 * Weryfikuje:
 *   1. scope po identity_id (decisionsFor) i po evaluation_id (candidatesOf/evidenceOf)
 *   2. ORDER BY id ASC (I14) — kolejność po id, nie po kolejności wstawienia
 *   3. lastDoneEvaluation = max id z run_state='DONE' (ignoruje FAILED nawet o wyższym id)
 *   4. *ById: trafienie + null przy braku
 *   5. hasForeignDiscoveryAfter — pełna tabela prawdy predykatu SHARED_DOC e2
 *   6. PARITY: SqlIdentityState i InMemoryIdentityState są WYMIENNE — te same wiersze feedowane
 *      do IdentityRecomputeHead::compute i IdentityPredicates dają identyczny wynik (dowód, że
 *      decyzje o stanie zostają w logice domenowej, a JSON-string z bazy = tablica z pamięci)
 *   7. FAIL-CLOSED: błąd zapytania (brak tabel) => IdentityAdapterException (nie ciche []);
 *      brak wiersza FK => domena rzuca IdentityInvariantException; duplikat id => IdentityInvariantException
 * Poziom dowodu: runtime tested (SQLite in-memory); MariaDB DDL/constraints = S10, poza zakresem.
 */

require_once __DIR__ . '/../lib/identity/IdentityStateReader.php';
require_once __DIR__ . '/../lib/identity/IdentityAdapterException.php';
require_once __DIR__ . '/../lib/identity/IdentityInvariantException.php';
require_once __DIR__ . '/../lib/identity/IdentityPredicates.php';
require_once __DIR__ . '/../lib/identity/IdentityRecomputeHead.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityState.php';
require_once __DIR__ . '/support/InMemoryIdentityState.php';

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

/** @return string nazwa klasy wyjątku albo '' gdy brak wyjątku */
function rzuca(callable $fn): string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return get_class($e);
    }

    return '';
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "FAIL  brak sterownika pdo_sqlite — testu nie da się wykonać\n";
    exit(2);
}

/**
 * Buduje PDO SQLite :memory: z minimalnym schematem identity (wyłącznie kolumny czytane przez
 * reader / recompute — plan v1 §3.3 A4-A7). To NIE jest odwzorowanie DDL MariaDB.
 */
function pustaBaza(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_EVALUATIONS . ' (
        id INTEGER PRIMARY KEY, identity_id INTEGER NOT NULL, run_state TEXT NOT NULL,
        result_status TEXT, identity_fingerprint TEXT, rules_version TEXT, registry_hash TEXT,
        resolved_manufacturer_type TEXT, resolved_manufacturer_id INTEGER, resolved_identity_class TEXT,
        selected_candidate_id INTEGER, selected_evidence_id INTEGER, policy_path TEXT,
        component_codes_json TEXT, reason_code TEXT, suggested_action TEXT, retry_after_signal TEXT,
        confidence TEXT, input_snapshot_json TEXT, finished_at TEXT)');
    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_CANDIDATES . ' (
        id INTEGER PRIMARY KEY, evaluation_id INTEGER NOT NULL, identity_id INTEGER NOT NULL,
        candidate_code TEXT, candidate_key TEXT, candidate_source TEXT, designation_role TEXT, status TEXT)');
    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_EVIDENCE . ' (
        id INTEGER PRIMARY KEY, evaluation_id INTEGER NOT NULL, identity_id INTEGER NOT NULL,
        candidate_id INTEGER, result TEXT, document_hash TEXT, checked_at TEXT, tier TEXT)');
    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_DECISIONS . ' (
        id INTEGER PRIMARY KEY, identity_id INTEGER NOT NULL, action TEXT NOT NULL, status TEXT NOT NULL,
        value TEXT, candidate_id INTEGER, evidence_id INTEGER, manufacturer_id INTEGER,
        is_own_code INTEGER, decided_at TEXT, decided_on_evaluation_id INTEGER)');

    return $pdo;
}

/** @param array<string, mixed> $row */
function wstaw(PDO $pdo, string $table, array $row): void
{
    $cols = array_keys($row);
    $ph = implode(', ', array_fill(0, count($cols), '?'));
    $sql = 'INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . $ph . ')';
    $pdo->prepare($sql)->execute(array_values($row));
}

// ===========================================================================
// 1-5. SEMANTYKA ODCZYTU na SQLite
// ===========================================================================
echo "1-5. SqlIdentityState — scope / ORDER BY / lastDone / *ById / hasForeignDiscoveryAfter\n";

$pdo = pustaBaza();

// dwie identity (10, 20); dla identity 10: DONE id=5 i FAILED id=7 (FAILED wyższy — ma być pominięty)
wstaw($pdo, SqlIdentityState::T_EVALUATIONS, ['id' => 5, 'identity_id' => 10, 'run_state' => 'DONE', 'result_status' => 'REVIEW', 'finished_at' => '2026-09-17 07:00:00']);
wstaw($pdo, SqlIdentityState::T_EVALUATIONS, ['id' => 7, 'identity_id' => 10, 'run_state' => 'FAILED', 'result_status' => null, 'finished_at' => '2026-09-17 07:05:00']);
wstaw($pdo, SqlIdentityState::T_EVALUATIONS, ['id' => 9, 'identity_id' => 20, 'run_state' => 'DONE', 'result_status' => 'REVIEW', 'finished_at' => '2026-09-17 07:10:00']);

// kandydaci: eval 5 -> wstawione w kolejności id 3,1,2 (test ORDER BY id ASC); eval 9 -> id 4 (inny scope)
wstaw($pdo, SqlIdentityState::T_CANDIDATES, ['id' => 3, 'evaluation_id' => 5, 'identity_id' => 10, 'candidate_key' => 'K3', 'status' => 'PROPOSED']);
wstaw($pdo, SqlIdentityState::T_CANDIDATES, ['id' => 1, 'evaluation_id' => 5, 'identity_id' => 10, 'candidate_key' => 'K1', 'status' => 'PROPOSED']);
wstaw($pdo, SqlIdentityState::T_CANDIDATES, ['id' => 2, 'evaluation_id' => 5, 'identity_id' => 10, 'candidate_key' => 'K2', 'status' => 'PROPOSED']);
wstaw($pdo, SqlIdentityState::T_CANDIDATES, ['id' => 4, 'evaluation_id' => 9, 'identity_id' => 20, 'candidate_key' => 'K4', 'status' => 'PROPOSED']);

// evidence: eval 5 -> id 8 (discovery FOUND, candidate_id NULL, hash H) ; eval 9 -> id 12 (obcy discovery FOUND hash H)
wstaw($pdo, SqlIdentityState::T_EVIDENCE, ['id' => 8, 'evaluation_id' => 5, 'identity_id' => 10, 'candidate_id' => null, 'result' => 'FOUND', 'document_hash' => 'H', 'checked_at' => '2026-09-17 06:59:00']);
wstaw($pdo, SqlIdentityState::T_EVIDENCE, ['id' => 12, 'evaluation_id' => 9, 'identity_id' => 20, 'candidate_id' => null, 'result' => 'FOUND', 'document_hash' => 'H', 'checked_at' => '2026-09-17 07:09:00']);
// evidence MATCH (candidate_id ustawione) z hash H, obca identity — NIE liczy się do SHARED_DOC (discovery = candidate_id NULL)
wstaw($pdo, SqlIdentityState::T_EVIDENCE, ['id' => 13, 'evaluation_id' => 9, 'identity_id' => 20, 'candidate_id' => 4, 'result' => 'FOUND', 'document_hash' => 'H', 'checked_at' => '2026-09-17 07:09:30']);
// discovery hash 'OWN' należący WYŁĄCZNIE do identity 10 (do testu filtra identity_id <> ?)
wstaw($pdo, SqlIdentityState::T_EVIDENCE, ['id' => 14, 'evaluation_id' => 5, 'identity_id' => 10, 'candidate_id' => null, 'result' => 'FOUND', 'document_hash' => 'OWN', 'checked_at' => '2026-09-17 06:59:30']);

// decyzje identity 10 — wstawione poza kolejnością (id 30,10,20) do testu ORDER BY id ASC
wstaw($pdo, SqlIdentityState::T_DECISIONS, ['id' => 30, 'identity_id' => 10, 'action' => 'REOPEN', 'status' => 'RECORDED', 'decided_at' => '2026-09-17 09:00:00', 'decided_on_evaluation_id' => 5]);
wstaw($pdo, SqlIdentityState::T_DECISIONS, ['id' => 10, 'identity_id' => 10, 'action' => 'SET_CODE', 'status' => 'REPLACED', 'value' => 'OLD', 'is_own_code' => 0, 'decided_at' => '2026-09-17 08:00:00', 'decided_on_evaluation_id' => 5]);
wstaw($pdo, SqlIdentityState::T_DECISIONS, ['id' => 20, 'identity_id' => 10, 'action' => 'SET_CODE', 'status' => 'ACTIVE', 'value' => 'NEW', 'is_own_code' => 0, 'decided_at' => '2026-09-17 08:30:00', 'decided_on_evaluation_id' => 5]);

$sql = new SqlIdentityState($pdo);

// scope + ORDER BY
$dec = $sql->decisionsFor(10);
sprawdz('decisionsFor: scope po identity_id (3 wiersze)', count($dec) === 3, 'got=' . count($dec));
sprawdz('decisionsFor: ORDER BY id ASC (10,20,30)', array_map(static fn($d) => (int) $d['id'], $dec) === [10, 20, 30]);
sprawdz('decisionsFor: inna identity pusta', $sql->decisionsFor(99) === []);

$cand = $sql->candidatesOf(5);
sprawdz('candidatesOf: scope po evaluation_id (3 wiersze eval 5)', count($cand) === 3, 'got=' . count($cand));
sprawdz('candidatesOf: ORDER BY id ASC (1,2,3)', array_map(static fn($c) => (int) $c['id'], $cand) === [1, 2, 3]);
sprawdz('candidatesOf: eval 9 rozłączny (1 wiersz)', count($sql->candidatesOf(9)) === 1);

$evd = $sql->evidenceOf(9);
sprawdz('evidenceOf: scope po evaluation_id (2 wiersze eval 9)', count($evd) === 2, 'got=' . count($evd));
sprawdz('evidenceOf: ORDER BY id ASC (12,13)', array_map(static fn($e) => (int) $e['id'], $evd) === [12, 13]);

// lastDoneEvaluation
$last = $sql->lastDoneEvaluation(10);
sprawdz('lastDoneEvaluation: max id DONE = 5 (pomija FAILED id=7)', $last !== null && (int) $last['id'] === 5, $last === null ? 'null' : (string) $last['id']);
sprawdz('lastDoneEvaluation: brak DONE -> null', $sql->lastDoneEvaluation(99) === null);

// *ById
sprawdz('evaluationById: trafienie', ($e5 = $sql->evaluationById(5)) !== null && (int) $e5['id'] === 5);
sprawdz('evaluationById: brak -> null', $sql->evaluationById(404) === null);
sprawdz('evidenceById: trafienie', ($x = $sql->evidenceById(8)) !== null && $x['document_hash'] === 'H');
sprawdz('evidenceById: brak -> null', $sql->evidenceById(404) === null);

// hasForeignDiscoveryAfter — tabela prawdy
sprawdz('hFDA: obcy discovery FOUND po id oceny -> true', $sql->hasForeignDiscoveryAfter('H', 10, 5) === true);
sprawdz('hFDA: after >= id obcej oceny (9) -> false', $sql->hasForeignDiscoveryAfter('H', 10, 9) === false);
sprawdz('hFDA: własna identity wykluczona (hash OWN tylko u identity 10)', $sql->hasForeignDiscoveryAfter('OWN', 10, 0) === false);
sprawdz('hFDA: ten sam hash OWN widziany jako obcy przez inną identity', $sql->hasForeignDiscoveryAfter('OWN', 99, 0) === true);
sprawdz('hFDA: inny hash -> false', $sql->hasForeignDiscoveryAfter('INNY', 10, 0) === false);
sprawdz('hFDA: MATCH (candidate_id != NULL) nie jest discovery', (function () use ($pdo) {
    // usuwamy discovery id=12, zostaje tylko MATCH id=13 (candidate_id=4) z hash H, obca identity
    $pdo->exec('DELETE FROM ' . SqlIdentityState::T_EVIDENCE . ' WHERE id = 12');
    $s = new SqlIdentityState($pdo);

    return $s->hasForeignDiscoveryAfter('H', 10, 5) === false;
})());

// ===========================================================================
// 6. PARITY — SqlIdentityState vs InMemoryIdentityState przez logikę domenową
// ===========================================================================
echo "6. PARITY recompute_head + predykaty (Sql vs InMemory)\n";

// scenariusz recompute: identity 10, ocena DONE, gałąź E (brak decyzji CODE/ROLE ACTIVE branych do recompute
//   -> tu recompute dostaje decisions=[] celowo, bo test recompute jest o mapowaniu E, nie o predykatach)
$pdoP = pustaBaza();
$eRow = [
    'id' => 100, 'identity_id' => 10, 'run_state' => 'DONE', 'result_status' => 'REVIEW',
    'identity_fingerprint' => 'fp1', 'rules_version' => 'rv1', 'registry_hash' => 'rh1',
    'resolved_manufacturer_type' => 'UNKNOWN', 'resolved_manufacturer_id' => null, 'resolved_identity_class' => 'UNKNOWN',
    'selected_candidate_id' => null, 'selected_evidence_id' => null, 'policy_path' => null,
    'component_codes_json' => null, 'reason_code' => 'SOME_REASON', 'suggested_action' => 'SOME_ACTION',
    'retry_after_signal' => null, 'confidence' => null,
    'input_snapshot_json' => '{"availability":"present"}', 'finished_at' => '2026-09-17 07:00:00',
];
wstaw($pdoP, SqlIdentityState::T_EVALUATIONS, $eRow);
$sqlP = new SqlIdentityState($pdoP);

$mem = new InMemoryIdentityState();
// InMemory: te same wartości; input_snapshot_json jako TABLICA (pamięć), reszta 1:1
$memEval = $eRow;
$memEval['input_snapshot_json'] = ['availability' => 'present'];
$mem->addEvaluation($memEval);

$eSql = $sqlP->lastDoneEvaluation(10);
$eMem = $mem->lastDoneEvaluation(10);
$recSql = IdentityRecomputeHead::compute($eSql, $sqlP->candidatesOf(100), $sqlP->decisionsFor(10), $sqlP->evidenceOf(100));
$recMem = IdentityRecomputeHead::compute($eMem, $mem->candidatesOf(100), $mem->decisionsFor(10), $mem->evidenceOf(100));
sprawdz('parity: recompute_head identyczny (Sql==InMemory)', $recSql === $recMem, 'sql=' . json_encode($recSql) . ' mem=' . json_encode($recMem));
sprawdz('parity: recompute verification_status=REVIEW (gałąź E)', $recSql['verification_status'] === 'REVIEW');
sprawdz('parity: recompute availability_state z JSON-string = present', $recSql['availability_state'] === 'present');
sprawdz('parity: recompute last_evaluation_id=100 (int)', $recSql['last_evaluation_id'] === 100);

// predykaty na decyzjach z pkt 1-5 (identity 10 na $pdo): Dc = SET_CODE ACTIVE id=20
$dcSql = IdentityPredicates::codeActive($sql->decisionsFor(10));
sprawdz('predykat: codeActive wybiera ACTIVE SET_CODE id=20', $dcSql !== null && (int) $dcSql['id'] === 20, $dcSql === null ? 'null' : (string) $dcSql['id']);
// R(head): REOPEN RECORDED id=30 na last_evaluation_id=5, brak późniejszego ACTIVE CODE o id>30 -> zwraca 30
$rSql = IdentityPredicates::reopenPending($sql->decisionsFor(10), 5);
sprawdz('predykat: reopenPending zwraca REOPEN id=30', $rSql !== null && (int) $rSql['id'] === 30, $rSql === null ? 'null' : (string) $rSql['id']);

// ===========================================================================
// 7. FAIL-CLOSED
// ===========================================================================
echo "7. FAIL-CLOSED\n";

// (a) brak tabel -> błąd zapytania -> IdentityAdapterException, NIE ciche []
$goly = new PDO('sqlite::memory:');
$goly->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$sqlGoly = new SqlIdentityState($goly);
sprawdz('fail-closed: brak tabeli -> IdentityAdapterException (nie [])', rzuca(static fn() => $sqlGoly->decisionsFor(1)) === 'IdentityAdapterException');
sprawdz('fail-closed: hasForeignDiscoveryAfter na braku tabeli też rzuca', rzuca(static fn() => $sqlGoly->hasForeignDiscoveryAfter('H', 1, 0)) === 'IdentityAdapterException');

// (b) fail-closed niezależny od trybu błędów wstrzykniętego PDO (SILENT)
$silent = new PDO('sqlite::memory:');
$silent->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);
$sqlSilent = new SqlIdentityState($silent);
sprawdz('fail-closed: PDO w trybie SILENT + brak tabeli -> i tak IdentityAdapterException', rzuca(static fn() => $sqlSilent->evaluationById(1)) === 'IdentityAdapterException');

// (c) brak wiersza FK -> reader zwraca null -> domena rzuca (SHARED_DOC)
$head = ['id' => 10, 'verification_status' => 'AUTO_CANDIDATE', 'accepted_source_type' => 'auto', 'last_evaluation_id' => 999];
sprawdz('fail-closed: SHARED_DOC z brakującą oceną (reader->null) -> IdentityInvariantException',
    rzuca(static fn() => IdentityPredicates::sharedDocHash($head, $sql)) === 'IdentityInvariantException');

// (d) duplikat id po kluczu jednoznacznym -> IdentityInvariantException
$dup = new PDO('sqlite::memory:');
$dup->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
// tabela BEZ PRIMARY KEY, by wymusić duplikat id (symulacja naruszenia UNIQUE planu §3.3)
$dup->exec('CREATE TABLE ' . SqlIdentityState::T_EVIDENCE . ' (id INTEGER, evaluation_id INTEGER, identity_id INTEGER, candidate_id INTEGER, result TEXT, document_hash TEXT, checked_at TEXT, tier TEXT)');
wstaw($dup, SqlIdentityState::T_EVIDENCE, ['id' => 1, 'evaluation_id' => 1, 'identity_id' => 1, 'result' => 'FOUND']);
wstaw($dup, SqlIdentityState::T_EVIDENCE, ['id' => 1, 'evaluation_id' => 1, 'identity_id' => 1, 'result' => 'FOUND']);
$sqlDup = new SqlIdentityState($dup);
sprawdz('fail-closed: 2 wiersze o tym samym id -> IdentityInvariantException', rzuca(static fn() => $sqlDup->evidenceById(1)) === 'IdentityInvariantException');

// ---------------------------------------------------------------------------
echo "\n";
if ($bledy === []) {
    echo "WSZYSTKIE TESTY ZALICZONE ({$zaliczone})\n";
    exit(0);
}
echo count($bledy) . " BŁĘDÓW (zaliczone {$zaliczone}):\n";
foreach ($bledy as $b) {
    echo "  - {$b}\n";
}
exit(1);
