<?php
declare(strict_types=1);
/**
 * Testy integracyjne SqlIdentityDecisionWriter (MPN / product identity — S6 pisarz decyzji).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_decision_writer_test.php
 *   (ext/intl: SET_CODE COMPONENT_ROLE liczy candidate_key przez IdentityNormalizer).
 *
 * ZERO produkcyjnej bazy / config / sieci. PDO SQLite :memory: ze schematem odwzorowującym
 * SEMANTYKĘ więzów planu v1 §3.3 (active_key UNIQUE, ck_dec_event/value/candidate/role,
 * ck_dec_replaced/revoked, FK manufacturer_id) — NIE dialekt DDL MariaDB (IF/CONCAT -> CASE/||).
 * Blokada wiersza FOR UPDATE = MariaDB (pomijana dla SQLite; transakcja serializuje) — statically reviewed.
 *
 * Weryfikuje END-TO-END przez realny pisarz:
 *   1. APPLIED: decyzja ACTIVE + recompute głowy + revision+1 + projection_status='PENDING' (I23: decided_on_revision < revision)
 *   2. REPLACED (v4.1 §3.2) na REALNYM UNIQUE(active_key): kolejność pre_insert->INSERT->post_insert nie łamie unikatu
 *   3. WSPÓŁBIEŻNOŚĆ: STALE_DECISION przy nieaktualnym seen_revision -> zero zapisów, revision bez zmian
 *   4. odmowy NO_EVALUATION / WITHDRAWN -> zero zapisów
 *   5. MARK_NO_MPN -> NO_MPN; CONFIRM_OWN_ROLE -> OWN_PROVED; REOPEN -> REVIEW + Dc REVOKED + kandydat SUPERSEDED
 *   6. REJECT + 0 PROPOSED -> suggested_action = REQUEST_SUPPLIER_DATA (G1-3)
 *   7. 3.4a: ACCEPT own=0 przy ROLE SUPERSEDED -> ROLE REVOKED (I22)
 *   8. ATOMICZNOŚĆ: błąd w środku sekwencji (FK) -> ROLLBACK całości; wcześniejsza decyzja NIE zmieniona, revision bez zmian
 * Poziom dowodu: runtime tested (SQLite in-memory). Dialekt DDL / FOR UPDATE na MariaDB = S10.
 */

require_once __DIR__ . '/../lib/identity/repo/SqlIdentityState.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityDecisionWriter.php';
require_once __DIR__ . '/../lib/identity/IdentityAdapterException.php';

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

/** Schemat identity mirrorujący więzy §3.3 (SQLite; CASE/|| zamiast IF/CONCAT). */
function bazaS6(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec('CREATE TABLE manufacturers (id INTEGER PRIMARY KEY, canonical_name TEXT NOT NULL)');
    $pdo->exec('INSERT INTO manufacturers (id, canonical_name) VALUES (7, ' . "'Deye'" . ')');

    $pdo->exec('CREATE TABLE ' . SqlIdentityDecisionWriter::T_IDENTITY . ' (
        id INTEGER PRIMARY KEY, supplier_id TEXT, source_product_ref TEXT, product_id INTEGER,
        revision INTEGER NOT NULL, identity_fingerprint TEXT, rules_version TEXT, registry_hash TEXT,
        availability_state TEXT, manufacturer_type TEXT, manufacturer_id INTEGER, identity_class TEXT,
        verification_status TEXT NOT NULL, accepted_code TEXT, accepted_source_type TEXT, accepted_policy_path TEXT,
        accepted_evidence_id INTEGER, accepted_decision_id INTEGER, accepted_at TEXT, component_codes_json TEXT,
        confidence TEXT, reason_code TEXT, suggested_action TEXT, retry_after_signal TEXT,
        last_evaluation_id INTEGER, last_evaluated_at TEXT, freshness_checked_at TEXT,
        projection_status TEXT NOT NULL, projection_error TEXT, projected_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        CHECK ((verification_status = ' . "'PENDING'" . ') = (last_evaluation_id IS NULL)),
        FOREIGN KEY (manufacturer_id) REFERENCES manufacturers(id))');

    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_EVALUATIONS . ' (
        id INTEGER PRIMARY KEY, identity_id INTEGER NOT NULL, run_state TEXT NOT NULL, result_status TEXT,
        identity_fingerprint TEXT, rules_version TEXT, registry_hash TEXT,
        resolved_manufacturer_type TEXT, resolved_manufacturer_id INTEGER, resolved_identity_class TEXT,
        selected_candidate_id INTEGER, selected_evidence_id INTEGER, policy_path TEXT,
        component_codes_json TEXT, reason_code TEXT, suggested_action TEXT, retry_after_signal TEXT,
        confidence TEXT, input_snapshot_json TEXT NOT NULL, finished_at TEXT)');

    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_CANDIDATES . ' (
        id INTEGER PRIMARY KEY, evaluation_id INTEGER NOT NULL, identity_id INTEGER NOT NULL,
        candidate_code TEXT, candidate_key TEXT, candidate_source TEXT, designation_role TEXT,
        status TEXT NOT NULL, status_by TEXT, status_at TEXT, rejection_reason TEXT)');

    // evidence: kolumny candidate_id/polarity/match_kind istotne dla wiązania C1.
    // ŚWIADOMIE BEZ fk_dec_evidence_candidate — mirror pozostaje fail-open na poziomie DB, żeby
    // testy C1 dowiodły, że to PHP odrzuca złą parę PRZED jakąkolwiek próbą zapisu (nie FK bazy).
    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_EVIDENCE . ' (
        id INTEGER PRIMARY KEY, evaluation_id INTEGER NOT NULL, identity_id INTEGER NOT NULL,
        candidate_id INTEGER, result TEXT, polarity TEXT, match_kind TEXT, document_hash TEXT, checked_at TEXT, tier TEXT)');

    // decisions z generowanym active_key + CHECK-ami §3.3 A7 (odwzorowanie semantyki)
    $pdo->exec('CREATE TABLE ' . SqlIdentityState::T_DECISIONS . ' (
        id INTEGER PRIMARY KEY, identity_id INTEGER NOT NULL, action TEXT NOT NULL,
        value TEXT, candidate_id INTEGER, evidence_id INTEGER, manufacturer_id INTEGER, is_own_code INTEGER NOT NULL DEFAULT 0,
        decided_by TEXT NOT NULL, decided_at TEXT NOT NULL, decided_on_fingerprint TEXT NOT NULL, decided_on_rules TEXT NOT NULL,
        decided_on_revision INTEGER NOT NULL, decided_on_evaluation_id INTEGER NOT NULL, evidence_snapshot_json TEXT NOT NULL,
        status TEXT NOT NULL, status_at TEXT NOT NULL, status_reason TEXT,
        superseded_by_evaluation_id INTEGER, replaced_by_decision_id INTEGER, revoked_by_decision_id INTEGER, note TEXT,
        active_key TEXT GENERATED ALWAYS AS (
            CASE WHEN status = ' . "'ACTIVE'" . ' THEN identity_id || ' . "':'" . ' || (CASE WHEN action = ' . "'CONFIRM_OWN_ROLE'" . ' THEN ' . "'ROLE'" . ' ELSE ' . "'CODE'" . ' END) ELSE NULL END
        ) STORED,
        CHECK ((action IN (' . "'REJECT_CANDIDATE','REOPEN'" . ')) = (status = ' . "'RECORDED'" . ')),
        CHECK ((action IN (' . "'ACCEPT_CANDIDATE','SET_CODE'" . ')) = (value IS NOT NULL)),
        CHECK ((action IN (' . "'ACCEPT_CANDIDATE','REJECT_CANDIDATE'" . ')) <= (candidate_id IS NOT NULL)),
        CHECK ((action = ' . "'CONFIRM_OWN_ROLE'" . ') = (manufacturer_id IS NOT NULL)),
        CHECK ((evidence_id IS NULL) OR (candidate_id IS NOT NULL)),
        CHECK ((replaced_by_decision_id IS NOT NULL) <= (status = ' . "'REPLACED'" . ')),
        CHECK ((status = ' . "'REVOKED'" . ') <= (revoked_by_decision_id IS NOT NULL)),
        FOREIGN KEY (manufacturer_id) REFERENCES manufacturers(id))');
    $pdo->exec('CREATE UNIQUE INDEX uq_dec_active ON ' . SqlIdentityState::T_DECISIONS . ' (active_key)');

    return $pdo;
}

/** @param array<string,mixed> $row */
function wstawRow(PDO $pdo, string $table, array $row): void
{
    $cols = array_keys($row);
    $ph = implode(', ', array_fill(0, count($cols), '?'));
    $pdo->prepare('INSERT INTO ' . $table . ' (' . implode(', ', $cols) . ') VALUES (' . $ph . ')')->execute(array_values($row));
}

/** Głowa z sensownymi domyślnymi; nadpisz do scenariusza. @param array<string,mixed> $over */
function wstawGlowe(PDO $pdo, array $over = []): void
{
    wstawRow($pdo, SqlIdentityDecisionWriter::T_IDENTITY, array_merge([
        'id' => 1, 'supplier_id' => 'sup', 'source_product_ref' => 'ref', 'product_id' => 500,
        'revision' => 3, 'identity_fingerprint' => 'fp', 'rules_version' => 'rv', 'registry_hash' => 'rh',
        'availability_state' => 'present', 'manufacturer_type' => 'UNKNOWN', 'manufacturer_id' => null, 'identity_class' => 'UNKNOWN',
        'verification_status' => 'REVIEW', 'accepted_code' => null, 'accepted_source_type' => null, 'accepted_policy_path' => null,
        'accepted_evidence_id' => null, 'accepted_decision_id' => null, 'accepted_at' => null, 'component_codes_json' => null,
        'confidence' => null, 'reason_code' => null, 'suggested_action' => null, 'retry_after_signal' => null,
        'last_evaluation_id' => 100, 'last_evaluated_at' => '2026-09-17 07:00:00', 'freshness_checked_at' => null,
        'projection_status' => 'OK', 'projection_error' => null, 'projected_at' => null,
        'created_at' => '2026-09-17 06:00:00', 'updated_at' => '2026-09-17 07:00:00',
    ], $over));
}

/** @param array<string,mixed> $over */
function wstawOcene(PDO $pdo, array $over = []): void
{
    wstawRow($pdo, SqlIdentityState::T_EVALUATIONS, array_merge([
        'id' => 100, 'identity_id' => 1, 'run_state' => 'DONE', 'result_status' => 'REVIEW',
        'identity_fingerprint' => 'fp', 'rules_version' => 'rv', 'registry_hash' => 'rh',
        'resolved_manufacturer_type' => 'UNKNOWN', 'resolved_manufacturer_id' => null, 'resolved_identity_class' => 'UNKNOWN',
        'selected_candidate_id' => null, 'selected_evidence_id' => null, 'policy_path' => null,
        'component_codes_json' => null, 'reason_code' => 'AUTO_REASON', 'suggested_action' => 'AUTO_ACTION',
        'retry_after_signal' => null, 'confidence' => null,
        'input_snapshot_json' => '{"availability":"present"}', 'finished_at' => '2026-09-17 07:00:00',
    ], $over));
}

/** @param array<string,mixed> $over */
function wstawKandydat(PDO $pdo, int $id, array $over = []): void
{
    wstawRow($pdo, SqlIdentityState::T_CANDIDATES, array_merge([
        'id' => $id, 'evaluation_id' => 100, 'identity_id' => 1, 'candidate_code' => "CODE{$id}",
        'candidate_key' => "code{$id}", 'candidate_source' => 'local_name', 'designation_role' => null,
        'status' => 'PROPOSED', 'status_by' => 'pipeline', 'status_at' => '2026-09-17 07:00:00',
    ], $over));
}

/** Wiersz evidence oceny E (100). @param array<string,mixed> $over */
function wstawEvidence(PDO $pdo, int $id, array $over = []): void
{
    wstawRow($pdo, SqlIdentityState::T_EVIDENCE, array_merge([
        'id' => $id, 'evaluation_id' => 100, 'identity_id' => 1, 'candidate_id' => null,
        'result' => 'FOUND', 'polarity' => null, 'match_kind' => null, 'document_hash' => null,
        'checked_at' => '2026-09-17 07:00:00', 'tier' => null,
    ], $over));
}

function wejscie(string $action, array $over = []): array
{
    return array_merge([
        'identity_id' => 1, 'action' => $action, 'decided_by' => 'op1',
        'seen_fingerprint' => 'fp', 'seen_rules' => 'rv', 'seen_revision' => 3,
    ], $over);
}

/** @return array<string,mixed>|null */
function glowaZ(PDO $pdo): ?array
{
    $r = $pdo->query('SELECT * FROM ' . SqlIdentityDecisionWriter::T_IDENTITY . ' WHERE id = 1')->fetch(PDO::FETCH_ASSOC);

    return $r === false ? null : $r;
}

/** @return array<int,array<string,mixed>> */
function decyzjeZ(PDO $pdo): array
{
    return $pdo->query('SELECT * FROM ' . SqlIdentityState::T_DECISIONS . ' WHERE identity_id = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
}

function kandydatStatus(PDO $pdo, int $id): ?string
{
    $s = $pdo->query('SELECT status FROM ' . SqlIdentityState::T_CANDIDATES . ' WHERE id = ' . $id)->fetchColumn();

    return $s === false ? null : (string) $s;
}

function kandydatReason(PDO $pdo, int $id): ?string
{
    $s = $pdo->query('SELECT rejection_reason FROM ' . SqlIdentityState::T_CANDIDATES . ' WHERE id = ' . $id)->fetchColumn();

    return ($s === false || $s === null) ? null : (string) $s;
}

// ===========================================================================
// 1. ACCEPT_CANDIDATE — APPLIED end-to-end
// ===========================================================================
echo "1. ACCEPT_CANDIDATE (APPLIED)\n";

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
wstawKandydat($pdo, 5);
$writer = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));

$res = $writer->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5]));
sprawdz('ACCEPT: status APPLIED', ($res['status'] ?? '') === 'APPLIED');
sprawdz('ACCEPT: revision 3 -> 4 (v4.2 §3.5)', ($res['revision'] ?? 0) === 4);
$h = glowaZ($pdo);
sprawdz('ACCEPT: głowa ACCEPTED, accepted_code=CODE5, source=operator', $h['verification_status'] === 'ACCEPTED' && $h['accepted_code'] === 'CODE5' && $h['accepted_source_type'] === 'operator');
sprawdz('ACCEPT: projection_status -> PENDING (decyzja unieważnia projekcję)', $h['projection_status'] === 'PENDING');
sprawdz('ACCEPT: kandydat 5 -> SELECTED', kandydatStatus($pdo, 5) === 'SELECTED');
$decs = decyzjeZ($pdo);
sprawdz('ACCEPT: dokładnie 1 decyzja ACTIVE CODE', count(array_filter($decs, static fn($d) => $d['status'] === 'ACTIVE')) === 1);
sprawdz('ACCEPT: I23 decided_on_revision (3) < head.revision (4)', (int) $decs[0]['decided_on_revision'] === 3 && (int) $h['revision'] === 4);
sprawdz('ACCEPT: evidence_snapshot_json niepusty JSON', is_string($decs[0]['evidence_snapshot_json']) && $decs[0]['evidence_snapshot_json'] !== '');

// ===========================================================================
// 2. REPLACED na realnym UNIQUE(active_key) + STALE_DECISION
// ===========================================================================
echo "2. REPLACED (v4.1 §3.2) + STALE_DECISION\n";

// druga akceptacja z NIEAKTUALNYM seen_revision (3, a jest 4) -> STALE, zero zapisu
$resStale = $writer->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'seen_revision' => 3]));
sprawdz('STALE_DECISION: seen_revision nieaktualny -> odmowa', ($resStale['status'] ?? '') === 'DECISION_REFUSED' && ($resStale['code'] ?? '') === 'STALE_DECISION');
sprawdz('STALE_DECISION: zero nowych decyzji (wciąż 1)', count(decyzjeZ($pdo)) === 1);
sprawdz('STALE_DECISION: revision bez zmian (4)', (int) glowaZ($pdo)['revision'] === 4);

// druga akceptacja z AKTUALNYM seen_revision (4) -> REPLACED starej Dc, nowa ACTIVE (UNIQUE nienaruszony)
wstawKandydat($pdo, 6);
$res2 = $writer->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 6, 'seen_revision' => 4]));
sprawdz('REPLACED: druga akceptacja APPLIED (UNIQUE active_key nienaruszony)', ($res2['status'] ?? '') === 'APPLIED' && ($res2['revision'] ?? 0) === 5);
$decs = decyzjeZ($pdo);
$old = $decs[0];
$new = $decs[1];
sprawdz('REPLACED: stara Dc -> REPLACED z replaced_by = nowa', $old['status'] === 'REPLACED' && (int) $old['replaced_by_decision_id'] === (int) $new['id']);
sprawdz('REPLACED: dokładnie 1 ACTIVE CODE po replace', count(array_filter($decs, static fn($d) => $d['status'] === 'ACTIVE')) === 1);
sprawdz('REPLACED: kandydat 5 -> SUPERSEDED, 6 -> SELECTED', kandydatStatus($pdo, 5) === 'SUPERSEDED' && kandydatStatus($pdo, 6) === 'SELECTED');

// ===========================================================================
// 3. NO_EVALUATION / WITHDRAWN -> zero zapisów
// ===========================================================================
echo "3. NO_EVALUATION / WITHDRAWN\n";

$pdo = bazaS6();
wstawGlowe($pdo, ['verification_status' => 'PENDING', 'last_evaluation_id' => null]);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('MARK_NO_MPN'));
sprawdz('NO_EVALUATION: głowa PENDING -> odmowa, zero decyzji', ($r['code'] ?? '') === 'NO_EVALUATION' && count(decyzjeZ($pdo)) === 0);

$pdo = bazaS6();
wstawGlowe($pdo, ['verification_status' => 'REJECTED']);
wstawOcene($pdo, ['result_status' => 'WITHDRAWN']);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('REOPEN'));
sprawdz('WITHDRAWN: E WITHDRAWN -> odmowa, zero decyzji, revision bez zmian', ($r['code'] ?? '') === 'WITHDRAWN' && count(decyzjeZ($pdo)) === 0 && (int) glowaZ($pdo)['revision'] === 3);

// ===========================================================================
// 4. MARK_NO_MPN / CONFIRM_OWN_ROLE / REOPEN
// ===========================================================================
echo "4. MARK_NO_MPN / CONFIRM_OWN_ROLE / REOPEN\n";

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('MARK_NO_MPN'));
sprawdz('MARK_NO_MPN: głowa NO_MPN', ($r['verification_status'] ?? '') === 'NO_MPN' && glowaZ($pdo)['verification_status'] === 'NO_MPN');

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('CONFIRM_OWN_ROLE', ['manufacturer_id' => 7]));
$h = glowaZ($pdo);
sprawdz('CONFIRM_OWN_ROLE: manufacturer_type OWN_PROVED, manufacturer_id=7', $h['manufacturer_type'] === 'OWN_PROVED' && (int) $h['manufacturer_id'] === 7);
sprawdz('CONFIRM_OWN_ROLE: decyzja ROLE ACTIVE zapisana', count(array_filter(decyzjeZ($pdo), static fn($d) => $d['action'] === 'CONFIRM_OWN_ROLE' && $d['status'] === 'ACTIVE')) === 1);

// REOPEN na głowie zaakceptowanej przez operatora
$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
wstawKandydat($pdo, 5, ['status' => 'PROPOSED']);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5])); // revision -> 4, Dc ACTIVE, kandydat SELECTED
$rRe = $w->apply(wejscie('REOPEN', ['seen_revision' => 4]));
$h = glowaZ($pdo);
sprawdz('REOPEN: głowa REVIEW (reason OPERATOR_REOPEN)', $h['verification_status'] === 'REVIEW' && $h['reason_code'] === 'OPERATOR_REOPEN');
$decs = decyzjeZ($pdo);
$dcAccept = $decs[0];
sprawdz('REOPEN: Dc CODE -> REVOKED z revoked_by = REOPEN', $dcAccept['status'] === 'REVOKED' && (int) $dcAccept['revoked_by_decision_id'] === (int) $decs[1]['id']);
sprawdz('REOPEN: kandydat 5 -> SUPERSEDED (I18)', kandydatStatus($pdo, 5) === 'SUPERSEDED');
sprawdz('REOPEN: 0 CODE w ACTIVE/SUPERSEDED (v4.1 §3.11)', count(array_filter($decs, static fn($d) => in_array($d['action'], ['ACCEPT_CANDIDATE', 'SET_CODE', 'MARK_NO_MPN'], true) && in_array($d['status'], ['ACTIVE', 'SUPERSEDED_PENDING_REVIEW'], true))) === 0);

// ===========================================================================
// 5. REJECT_CANDIDATE + G1-3
// ===========================================================================
echo "5. REJECT_CANDIDATE + G1-3\n";

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
wstawKandydat($pdo, 5); // jedyny PROPOSED
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('REJECT_CANDIDATE', ['candidate_id' => 5]));
$h = glowaZ($pdo);
sprawdz('REJECT: APPLIED + kandydat REJECTED', ($r['status'] ?? '') === 'APPLIED' && kandydatStatus($pdo, 5) === 'REJECTED');
sprawdz('R-2: rejection_reason = OPERATOR_REJECTED zapisany na kandydacie', kandydatReason($pdo, 5) === 'OPERATOR_REJECTED');
sprawdz('REJECT: RECORDED (EVENT) + revision+1', decyzjeZ($pdo)[0]['status'] === 'RECORDED' && (int) $h['revision'] === 4);
sprawdz('G1-3: 0 PROPOSED bez Dc/R -> suggested_action = REQUEST_SUPPLIER_DATA', $h['suggested_action'] === 'REQUEST_SUPPLIER_DATA');

// ===========================================================================
// 6. 3.4a — ACCEPT own=0 przy ROLE SUPERSEDED -> ROLE REVOKED (I22)
// ===========================================================================
echo "6. v4.2 §3.4a — zamknięcie ROLE SUPERSEDED (I22)\n";

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
wstawKandydat($pdo, 5);
// istniejąca decyzja ROLE w SUPERSEDED_PENDING_REVIEW (po pipeline supersede)
wstawRow($pdo, SqlIdentityState::T_DECISIONS, [
    'id' => 50, 'identity_id' => 1, 'action' => 'CONFIRM_OWN_ROLE', 'manufacturer_id' => 7,
    'decided_by' => 'op0', 'decided_at' => '2026-09-16 10:00:00', 'decided_on_fingerprint' => 'fp0',
    'decided_on_rules' => 'rv', 'decided_on_revision' => 1, 'decided_on_evaluation_id' => 99,
    'evidence_snapshot_json' => '[]', 'status' => 'SUPERSEDED_PENDING_REVIEW', 'status_at' => '2026-09-17 07:00:00',
]);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'is_own_code' => 0]));
$rolRow = null;
foreach (decyzjeZ($pdo) as $d) {
    if ((int) $d['id'] === 50) {
        $rolRow = $d;
    }
}
sprawdz('3.4a: ROLE SUPERSEDED -> REVOKED (revoked_by = decyzja CODE)', $rolRow !== null && $rolRow['status'] === 'REVOKED' && $rolRow['revoked_by_decision_id'] !== null);
sprawdz('I22: 0 ROLE w SUPERSEDED_PENDING_REVIEW po decyzji CODE own=0', count(array_filter(decyzjeZ($pdo), static fn($d) => $d['action'] === 'CONFIRM_OWN_ROLE' && $d['status'] === 'SUPERSEDED_PENDING_REVIEW')) === 0);

// ===========================================================================
// 7. ATOMICZNOŚĆ — błąd FK w środku sekwencji -> ROLLBACK całości
// ===========================================================================
echo "7. ATOMICZNOŚĆ (rollback partial write)\n";

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
// istniejąca ROLE ACTIVE (manufacturer 7) — CONFIRM_OWN_ROLE nową rolą z manufacturer_id=999 (FK brak)
wstawRow($pdo, SqlIdentityState::T_DECISIONS, [
    'id' => 60, 'identity_id' => 1, 'action' => 'CONFIRM_OWN_ROLE', 'manufacturer_id' => 7,
    'decided_by' => 'op0', 'decided_at' => '2026-09-16 10:00:00', 'decided_on_fingerprint' => 'fp0',
    'decided_on_rules' => 'rv', 'decided_on_revision' => 1, 'decided_on_evaluation_id' => 99,
    'evidence_snapshot_json' => '[]', 'status' => 'ACTIVE', 'status_at' => '2026-09-17 07:00:00',
]);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$klasa = rzuca(static fn() => $w->apply(wejscie('CONFIRM_OWN_ROLE', ['manufacturer_id' => 999]))); // FK -> błąd po pre_insert REPLACED
sprawdz('ATOMICZNOŚĆ: błąd FK -> IdentityAdapterException', $klasa === 'IdentityAdapterException');
$decs = decyzjeZ($pdo);
$rol60 = null;
foreach ($decs as $d) {
    if ((int) $d['id'] === 60) {
        $rol60 = $d;
    }
}
sprawdz('ATOMICZNOŚĆ: stara ROLE (60) wciąż ACTIVE (pre_insert wycofany)', $rol60 !== null && $rol60['status'] === 'ACTIVE');
sprawdz('ATOMICZNOŚĆ: zero nowych decyzji (wciąż 1)', count($decs) === 1);
sprawdz('ATOMICZNOŚĆ: revision głowy bez zmian (3)', (int) glowaZ($pdo)['revision'] === 3);
sprawdz('ATOMICZNOŚĆ: PDO nie został w otwartej transakcji', $pdo->inTransaction() === false);

// ===========================================================================
// 8. R-1 — E niespójne z head.last_evaluation_id -> wyjątek, zero zapisów
// ===========================================================================
echo "8. R-1 — spójność E vs head.last_evaluation_id\n";

$pdo = bazaS6();
wstawGlowe($pdo, ['last_evaluation_id' => 100]);        // głowa wskazuje ocenę 100
wstawOcene($pdo, ['id' => 100, 'run_state' => 'FAILED', 'result_status' => null]); // 100 = FAILED (nie E)
wstawOcene($pdo, ['id' => 101, 'run_state' => 'DONE', 'result_status' => 'REVIEW']); // DONE 101 nowsza niż wskazuje głowa
wstawKandydat($pdo, 5, ['evaluation_id' => 101]);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$klasa = rzuca(static fn() => $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5])));
sprawdz('R-1: lastDoneEvaluation (101) != head.last_evaluation_id (100) -> IdentityInvariantException', $klasa === 'IdentityInvariantException');
sprawdz('R-1: zero decyzji (brak partial write)', count(decyzjeZ($pdo)) === 0);
sprawdz('R-1: revision głowy bez zmian (3), tx zamknięta', (int) glowaZ($pdo)['revision'] === 3 && $pdo->inTransaction() === false);

// ===========================================================================
// 9. R-5 — seen_revision jako string normalizowany do int; malformed odrzucony
// ===========================================================================
echo "9. R-5 — normalizacja seen_revision\n";

$pdo = bazaS6();
wstawGlowe($pdo);            // revision = 3 (int w kolumnie)
wstawOcene($pdo);
wstawKandydat($pdo, 5);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r = $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'seen_revision' => '3'])); // string "3" == revision 3
sprawdz('R-5: seen_revision "3" (string) == revision 3 -> APPLIED (nie fałszywy STALE)', ($r['status'] ?? '') === 'APPLIED');

$pdo = bazaS6();
wstawGlowe($pdo);
wstawOcene($pdo);
wstawKandydat($pdo, 5);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$klasa = rzuca(static fn() => $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'seen_revision' => '5x'])));
sprawdz('R-5: seen_revision "5x" (malformed) -> IdentityInvariantException (fail-closed, przed tx)', $klasa === 'IdentityInvariantException');
sprawdz('R-5: malformed -> zero decyzji, revision bez zmian', count(decyzjeZ($pdo)) === 0 && (int) glowaZ($pdo)['revision'] === 3);
$klasaNull = rzuca(static fn() => $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'seen_revision' => null])));
sprawdz('R-5: seen_revision null -> IdentityInvariantException', $klasaNull === 'IdentityInvariantException');

// ===========================================================================
// 10. C1 — wiązanie evidence↔kandydat (fail-closed w PHP, niezależnie od FK MariaDB)
// ===========================================================================
echo "10. C1 — evidence/candidate binding (ACCEPT/REJECT)\n";

/** Baza C1: głowa + ocena + kandydaci 5,6 + zestaw evidence. */
function bazaC1(): PDO
{
    $pdo = bazaS6();
    wstawGlowe($pdo);
    wstawOcene($pdo);
    wstawKandydat($pdo, 5);
    wstawKandydat($pdo, 6);
    // 902: prawidłowy dowód ZA kandydatem 5 (FOR / MATCH_EXACT)
    wstawEvidence($pdo, 902, ['candidate_id' => 5, 'polarity' => 'FOR', 'match_kind' => 'MATCH_EXACT']);
    // 900: dowód bez kandydata (np. UNAVAILABLE attempt)
    wstawEvidence($pdo, 900, ['candidate_id' => null, 'result' => 'UNAVAILABLE']);
    // 901: dowód związany z INNYM kandydatem (6)
    wstawEvidence($pdo, 901, ['candidate_id' => 6, 'polarity' => 'FOR', 'match_kind' => 'MATCH_EXACT']);
    // 903: związany z kandydatem 5, ale PRZECIW (NO_MATCH / AGAINST)
    wstawEvidence($pdo, 903, ['candidate_id' => 5, 'polarity' => 'AGAINST', 'match_kind' => 'NO_MATCH']);
    // 904: kandydat 5, MATCH_EXACT ale polarity=AGAINST — izoluje bramkę polarity od match_kind
    wstawEvidence($pdo, 904, ['candidate_id' => 5, 'polarity' => 'AGAINST', 'match_kind' => 'MATCH_EXACT']);
    // 905: kandydat 5, realny kształt „przeciw” z PdfEvidenceBuilder: NOT_FOUND / REFUSE / polarity NULL
    wstawEvidence($pdo, 905, ['candidate_id' => 5, 'result' => 'NOT_FOUND', 'polarity' => null, 'match_kind' => 'REFUSE']);
    // 906: kandydat 5, FOR ale NIE-exact (MATCH_FAMILY) — allowlista MATCH_EXACT musi go odrzucić dla ACCEPT
    wstawEvidence($pdo, 906, ['candidate_id' => 5, 'polarity' => 'FOR', 'match_kind' => 'MATCH_FAMILY']);
    // 907: kandydat 5, FOUND + MATCH_EXACT, ale polarity NULL — izoluje człon polarity allowlisty (N1):
    //   samo „nie AGAINST" NIE wystarcza, wymagane polarity=FOR.
    wstawEvidence($pdo, 907, ['candidate_id' => 5, 'result' => 'FOUND', 'polarity' => null, 'match_kind' => 'MATCH_EXACT']);
    // 908: kandydat 5, MATCH_EXACT + FOR, ale result != FOUND (NOT_FOUND) — izoluje człon result allowlisty (N1):
    //   MATCH_EXACT/FOR bez result=FOUND jest niespójnym kształtem i musi fail-closed.
    wstawEvidence($pdo, 908, ['candidate_id' => 5, 'result' => 'NOT_FOUND', 'polarity' => 'FOR', 'match_kind' => 'MATCH_EXACT']);
    // 910: inna ocena/identity (evaluation_id=200) — nie należy do evidence E (100)
    wstawEvidence($pdo, 910, ['evaluation_id' => 200, 'candidate_id' => 5, 'polarity' => 'FOR', 'match_kind' => 'MATCH_EXACT']);

    return $pdo;
}

/** Sprawdza, że apply() jest fail-closed: rzuca IdentityInvariantException, zero decyzji, revision=3, tx zamknięta. */
function failClosed(string $nazwa, array $input): void
{
    $pdo = bazaC1();
    $w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
    $klasa = rzuca(static fn() => $w->apply($input));
    sprawdz(
        $nazwa,
        $klasa === 'IdentityInvariantException' && count(decyzjeZ($pdo)) === 0
            && (int) glowaZ($pdo)['revision'] === 3 && $pdo->inTransaction() === false,
        "klasa={$klasa}, decyzje=" . count(decyzjeZ($pdo)) . ", rev=" . (int) glowaZ($pdo)['revision']
    );
}

// A (PASS): candidate 5 + prawidłowy evidence 902 -> ACCEPTED, accepted_evidence_id=902
$pdo = bazaC1();
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$rA = $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 902]));
$hA = glowaZ($pdo);
sprawdz('C1-A: ACCEPT 5 + evidence 902 (FOR, kandydat 5) -> APPLIED/ACCEPTED', ($rA['status'] ?? '') === 'APPLIED' && $hA['verification_status'] === 'ACCEPTED');
sprawdz('C1-A: accepted_evidence_id wskazuje realny dowód kandydata (902)', (int) $hA['accepted_evidence_id'] === 902);

// B (FAIL): candidate 5 + dowód bez kandydata (900)
failClosed('C1-B: ACCEPT 5 + evidence bez candidate_id (900) -> fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 900]));

// C (FAIL): candidate 5 + dowód innego kandydata (901 -> kandydat 6)
failClosed('C1-C: ACCEPT 5 + evidence obcego kandydata (901/kand.6) -> fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 901]));

// D (FAIL): candidate 5 + dowód z innej oceny/identity (910, evaluation 200)
failClosed('C1-D: ACCEPT 5 + evidence z innej oceny (910) -> fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 910]));

// E (FAIL): nieistniejący evidence_id (999) -> deterministycznie, nie „raw FK surprise”
failClosed('C1-E: ACCEPT 5 + nieistniejący evidence_id (999) -> deterministyczny fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 999]));

// F (FAIL): dowód związany z 5, ale semantycznie PRZECIW (903: AGAINST / NO_MATCH)
failClosed('C1-F: ACCEPT 5 + evidence przeciw (903 AGAINST/NO_MATCH) -> fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 903]));

// F-pol (FAIL): MATCH_EXACT ale polarity=AGAINST — izoluje człon polarity bramki (4)
failClosed('C1-F-pol: ACCEPT 5 + MATCH_EXACT z polarity=AGAINST (904) -> fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 904]));

// F-refuse (FAIL): realny kształt „przeciw” buildera (REFUSE / NOT_FOUND / polarity NULL)
failClosed('C1-F-refuse: ACCEPT 5 + REFUSE/NOT_FOUND (905) -> fail-closed', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 905]));

// F-family (FAIL): FOR ale nie-exact (MATCH_FAMILY) — allowlista MATCH_EXACT musi odrzucić (P1)
failClosed('C1-F-family: ACCEPT 5 + MATCH_FAMILY/FOR (906) -> fail-closed (nie-exact niedopuszczalny)', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 906]));

// F-polnull (FAIL, N1): MATCH_EXACT + FOUND ale polarity NULL — allowlista wymaga polarity=FOR, nie „nie AGAINST"
failClosed('C1-F-polnull: ACCEPT 5 + MATCH_EXACT/FOUND z polarity NULL (907) -> fail-closed (wymagane polarity=FOR)', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 907]));

// F-result (FAIL, N1): MATCH_EXACT + FOR ale result != FOUND — allowlista wymaga result=FOUND
failClosed('C1-F-result: ACCEPT 5 + MATCH_EXACT/FOR z result=NOT_FOUND (908) -> fail-closed (wymagane result=FOUND)', wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 908]));

// Wiązanie obowiązuje też REJECT: dowód obcego kandydata odrzucony
failClosed('C1-REJECT: REJECT 5 + evidence obcego kandydata (901/kand.6) -> fail-closed', wejscie('REJECT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 901]));

// Bramka semantyczna (match_kind/polarity) dotyczy WYŁĄCZNIE ACCEPT: REJECT wolno cytować dowód PRZECIW
$pdo = bazaC1();
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$rRej = $w->apply(wejscie('REJECT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 903]));
sprawdz('C1-REJECT-AGAINST: REJECT 5 + evidence przeciw (903) -> APPLIED (bramka MATCH_EXACT nie dotyczy REJECT)', ($rRej['status'] ?? '') === 'APPLIED' && kandydatStatus($pdo, 5) === 'REJECTED');

// evidence_id = null nadal działa dla ACCEPT (dowód opcjonalny; regresja istniejącej ścieżki)
$pdo = bazaC1();
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$rNull = $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5]));
sprawdz('C1-NULL: ACCEPT 5 bez evidence_id -> APPLIED, accepted_evidence_id NULL', ($rNull['status'] ?? '') === 'APPLIED' && glowaZ($pdo)['accepted_evidence_id'] === null);

// evidence_id = null działa też dla REJECT (opcjonalność evidence dla REJECT — luka wskazana przez review)
$pdo = bazaC1();
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$rRejNull = $w->apply(wejscie('REJECT_CANDIDATE', ['candidate_id' => 5]));
sprawdz('C1-REJECT-NULL: REJECT 5 bez evidence_id -> APPLIED, kandydat REJECTED', ($rRejNull['status'] ?? '') === 'APPLIED' && kandydatStatus($pdo, 5) === 'REJECTED');

// Ścieżka REPLACED (pre_insert NIEpusty): bramka C1 działa też przy DRUGIEJ decyzji CODE.
// 1. ACCEPT 5 + 902 (poprawne) -> APPLIED, rev 3->4, Dc ACTIVE. 2. ACCEPT 6 + 902 (902 wiąże kand.5, nie 6) -> fail-closed.
$pdo = bazaC1();
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$r1 = $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 5, 'evidence_id' => 902]));
$klasaRep = rzuca(static fn() => $w->apply(wejscie('ACCEPT_CANDIDATE', ['candidate_id' => 6, 'evidence_id' => 902, 'seen_revision' => 4])));
sprawdz(
    'C1-REPLACED: druga ACCEPT (kand.6 + evidence kand.5) -> fail-closed PRZED replace, pierwsza decyzja nietknięta',
    ($r1['status'] ?? '') === 'APPLIED' && $klasaRep === 'IdentityInvariantException'
        && count(decyzjeZ($pdo)) === 1 && (int) glowaZ($pdo)['revision'] === 4 && kandydatStatus($pdo, 5) === 'SELECTED'
);

// ===========================================================================
echo "\n";
if ($bledy === []) {
    echo 'WYNIK: ' . $zaliczone . " PASS, 0 FAIL\n";
    exit(0);
}
echo 'WYNIK: ' . $zaliczone . ' PASS, ' . count($bledy) . " FAIL\n";
foreach ($bledy as $b) {
    echo "  - {$b}\n";
}
exit(1);
