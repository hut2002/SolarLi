<?php
declare(strict_types=1);
/**
 * Testy integracyjne SqlIdentityEvaluationPublisher (publikacja oceny DONE + kandydaci + evidence).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_evaluation_publisher_test.php
 *
 * ZERO produkcyjnej bazy / config / sieci. PDO SQLite :memory: ze schematem z tests/support/identity_sqlite_schema.php
 * (semantyka więzów 001/002: UNIQUE, FK złożone, CHECK-i, generated idem_key/dedup_key/active_key).
 * Pełna ścieżka przez REALNE komponenty: adapter -> bootstrap H0 -> ekstraktor -> publisher -> SqlIdentityDecisionWriter.
 * Pokrycie E1-E14 z briefu + supersede (v4.1 3.5) + withdrawn + guard transakcji.
 * Poziom dowodu: runtime tested (SQLite). FOR UPDATE / dialekt MariaDB = statically reviewed.
 */

require_once __DIR__ . '/support/identity_sqlite_schema.php';
require_once __DIR__ . '/../lib/identity/adapter/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityBootstrap.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityState.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityEvaluationPublisher.php';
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
    echo "FAIL  brak sterownika pdo_sqlite\n";
    exit(2);
}
if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_evaluation_publisher_test.php\n";
    exit(2);
}

const REG = 'a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f60718293a4b5c6d7e8f90';
const NOW = '2026-09-22 10:00:00';

/** @return array<string, mixed> wiersz products */
function produktRow(PDO $pdo, int $id): array
{
    $r = $pdo->query('SELECT id, shoper_product_id, availability_status, raw_json FROM products WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);

    return $r === false ? [] : $r;
}

function kod(): array
{
    return ['rules_version' => IdentityRulesVersion::current(), 'registry_hash' => REG, 'enabled_paths' => [], 'freshness_days' => null,
        'now' => new DateTimeImmutable(NOW)];
}

/** Baza + produkt + głowa H0; zwraca [pdo, identity_id, adapterInput, candidates]. */
function scena(array $raw = [], array $row = []): array
{
    $pdo = identity_sqlite_schema();
    identity_sqlite_insert_product($pdo, 15, 6792, $raw, $row);
    $adapter = new JelonekShoperIdentityAdapter();
    $in = $adapter->identityInput(produktRow($pdo, 15));
    $boot = (new SqlIdentityBootstrap($pdo))->bootstrapHead($in, REG, null, NOW);
    $cands = IdentityCandidateExtractor::extract($in['identity_fields']);

    return [$pdo, (int) $boot['identity_id'], $in, $cands];
}

function evidenceDatasheet(?array $ref, array $over = []): array
{
    return $over + [
        'source_type' => 'manufacturer_datasheet',
        'candidate_ref' => $ref,
        'source_url' => 'https://example.invalid/datasheet.pdf',
        'result' => 'FOUND', 'tier' => 'A', 'polarity' => 'FOR', 'match_kind' => 'MATCH_EXACT',
        'extracted_string' => 'ABC-1000-X', 'extraction_method' => 'operator_manual', 'is_official_source' => 1,
        'checked_at' => '2026-09-22 09:30:00', 'note' => 'operator: karta katalogowa',
    ];
}

function glowa(PDO $pdo, int $id): array
{
    return $pdo->query('SELECT * FROM product_identity WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC) ?: [];
}

function licz(PDO $pdo, string $t): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM ' . $t)->fetchColumn();
}

function publisher(PDO $pdo): SqlIdentityEvaluationPublisher
{
    return new SqlIdentityEvaluationPublisher($pdo, new SqlIdentityState($pdo));
}

// ===========================================================================
echo "E1-E3. publikacja DONE end-to-end\n";
[$pdo, $iid, $in, $cands] = scena();
$skuRef = ['candidate_source' => 'local_sku', 'candidate_key' => 'ABC-1000-X'];
$res = publisher($pdo)->publish(['identity_id' => $iid, 'adapter' => $in, 'code' => kod(), 'candidates' => $cands,
    'evidence' => [evidenceDatasheet($skuRef)], 'now' => NOW]);
sprawdz('E1: status PUBLISHED, triage NEW, result REVIEW, revision 0 -> 1', $res['status'] === 'PUBLISHED' && $res['triage'] === 'NEW' && $res['result_status'] === 'REVIEW' && $res['revision'] === 1, json_encode($res));
$E = $pdo->query('SELECT * FROM product_identity_evaluations WHERE id = ' . (int) $res['evaluation_id'])->fetch(PDO::FETCH_ASSOC);
sprawdz('E1: ocena DONE, base 0, policy_version stała, resolved_* UNKNOWN, selected_* NULL, snapshot z availability', $E['run_state'] === 'DONE' && (int) $E['base_evaluation_id'] === 0
    && $E['policy_version'] === SqlIdentityEvaluationPublisher::POLICY_VERSION && $E['resolved_manufacturer_type'] === 'UNKNOWN' && $E['resolved_identity_class'] === 'UNKNOWN'
    && $E['selected_candidate_id'] === null && $E['selected_evidence_id'] === null && json_decode((string) $E['input_snapshot_json'], true)['availability'] === 'present');
sprawdz('E1: reason_code NULL, suggested_action ACCEPT_CANDIDATE (słownik), confidence NULL', $E['reason_code'] === null && $E['suggested_action'] === 'ACCEPT_CANDIDATE' && $E['confidence'] === null);
$h = glowa($pdo, $iid);
sprawdz('E1: głowa REVIEW, last_evaluation_id = E, accepted_code NULL, projection PENDING, revision 1', $h['verification_status'] === 'REVIEW' && (int) $h['last_evaluation_id'] === (int) $res['evaluation_id'] && $h['accepted_code'] === null && $h['projection_status'] === 'PENDING' && (int) $h['revision'] === 1);
$cRows = $pdo->query('SELECT * FROM product_identity_candidates ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
$eRows = $pdo->query('SELECT * FROM product_identity_evidence ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
sprawdz('E2: kandydaci (2) i evidence (1) przypięte do tej oceny i identity', count($cRows) === 2 && count($eRows) === 1
    && (int) $cRows[0]['evaluation_id'] === (int) $res['evaluation_id'] && (int) $cRows[0]['identity_id'] === $iid && (int) $eRows[0]['evaluation_id'] === (int) $res['evaluation_id'] && (int) $eRows[0]['identity_id'] === $iid);
$skuRow = null;
foreach ($cRows as $c) {
    if ($c['candidate_source'] === 'local_sku') {
        $skuRow = $c;
    }
}
sprawdz('E2: evidence.candidate_id = id kandydata local_sku (mapa (source,key) -> id), match_kind/tier/polarity zapisane', $skuRow !== null && (int) $eRows[0]['candidate_id'] === (int) $skuRow['id'] && $eRows[0]['match_kind'] === 'MATCH_EXACT' && $eRows[0]['tier'] === 'A' && $eRows[0]['polarity'] === 'FOR');
sprawdz('E2: kandydaci PROPOSED / status_by pipeline / generator_version = cand', $cRows[0]['status'] === 'PROPOSED' && $cRows[0]['status_by'] === 'pipeline' && $cRows[0]['generator_version'] === IdentityRulesVersion::generatorVersion());
$reader = new SqlIdentityState($pdo);
$rec = IdentityRecomputeHead::compute($reader->lastDoneEvaluation($iid), $reader->candidatesOf((int) $res['evaluation_id']), $reader->decisionsFor($iid), $reader->evidenceOf((int) $res['evaluation_id']));
sprawdz('E3: głowa == recompute_head (diffI7 pusty)', IdentityRecomputeHead::diffI7($h, $rec) === [], implode(',', IdentityRecomputeHead::diffI7($h, $rec)));
sprawdz('E3: transakcja zamknięta', $pdo->inTransaction() === false);

// ===========================================================================
echo "E10. retry / idempotencja\n";
$res2 = publisher($pdo)->publish(['identity_id' => $iid, 'adapter' => $in, 'code' => kod(), 'candidates' => $cands, 'evidence' => [], 'now' => NOW]);
sprawdz('E10: retry po COMMIT -> REFUSED UNCHANGED z evaluation_id opublikowanej oceny i revision', $res2['status'] === 'REFUSED' && $res2['code'] === 'UNCHANGED' && $res2['evaluation_id'] === (int) $res['evaluation_id'] && $res2['revision'] === 1, json_encode($res2));
sprawdz('E10: retry -> zero nowych wierszy, revision bez zmian', licz($pdo, 'product_identity_evaluations') === 1 && licz($pdo, 'product_identity_candidates') === 2 && (int) glowa($pdo, $iid)['revision'] === 1);
// I9 NO_OP: ocena DONE o tych samych składnikach idem istnieje, ale głowa jej nie wskazuje (retry po częściowo widocznym stanie)
[$pdoI, $iidI, $inI, $candsI] = scena();
$fpI = IdentityFingerprint::compute($inI['identity_fields']);
$pdoI->prepare("INSERT INTO product_identity_evaluations (identity_id, run_state, triage, trigger_ref, identity_fingerprint, rules_version, registry_hash, policy_version, base_evaluation_id, result_status, resolved_manufacturer_type, resolved_identity_class, input_snapshot_json, started_at, finished_at) VALUES (?, 'DONE', 'NEW', '', ?, ?, ?, 'p', 0, 'REVIEW', 'UNKNOWN', 'UNKNOWN', '{\"availability\":\"present\"}', ?, ?)")
    ->execute([$iidI, $fpI, IdentityRulesVersion::current(), REG, NOW, NOW]);
$resI = publisher($pdoI)->publish(['identity_id' => $iidI, 'adapter' => $inI, 'code' => kod(), 'candidates' => $candsI, 'evidence' => [], 'now' => NOW]);
sprawdz('E10 (I9): identyczny idem (fp, rules, NEW, "", base 0) już DONE -> NO_OP z jej id, zero zapisu', $resI['status'] === 'NO_OP' && $resI['evaluation_id'] === 1 && licz($pdoI, 'product_identity_evaluations') === 1 && (int) glowa($pdoI, $iidI)['revision'] === 0, json_encode($resI));

// R-1: głowa wskazuje ocenę, która nie jest ostatnią DONE (tu: FAILED bez dzieci) -> niespójność -> fail-closed
[$pdoR, $iidR, $inR, $candsR] = scena();
$pdoR->prepare("INSERT INTO product_identity_evaluations (identity_id, run_state, fail_reason, triage, trigger_ref, identity_fingerprint, rules_version, registry_hash, policy_version, base_evaluation_id, result_status, input_snapshot_json, started_at, finished_at) VALUES (?, 'FAILED', 'STALE_PUBLISH', 'NEW', '', 'fp', 'rv', ?, 'p', 0, NULL, '{}', ?, ?)")
    ->execute([$iidR, REG, NOW, NOW]);
$pdoR->exec("UPDATE product_identity SET last_evaluation_id = 1, verification_status = 'REVIEW' WHERE id = " . $iidR);
$kR = rzuca(static fn() => publisher($pdoR)->publish(['identity_id' => $iidR, 'adapter' => $inR, 'code' => kod(), 'candidates' => $candsR, 'evidence' => [], 'now' => NOW]));
sprawdz('R-1: head.last_evaluation_id wskazuje ocenę FAILED (brak DONE) -> IdentityInvariantException, zero nowych wierszy, tx zamknięta', $kR === 'IdentityInvariantException' && licz($pdoR, 'product_identity_evaluations') === 1 && licz($pdoR, 'product_identity_candidates') === 0 && $pdoR->inTransaction() === false, $kR);
$pdoR->prepare("INSERT INTO product_identity_evaluations (identity_id, run_state, triage, trigger_ref, identity_fingerprint, rules_version, registry_hash, policy_version, base_evaluation_id, result_status, resolved_manufacturer_type, resolved_identity_class, input_snapshot_json, started_at, finished_at) VALUES (?, 'DONE', 'NEW', 'x', 'fp', 'rv', ?, 'p', 0, 'REVIEW', 'UNKNOWN', 'UNKNOWN', '{\"availability\":\"present\"}', ?, ?)")
    ->execute([$iidR, REG, NOW, NOW]);
$kR2 = rzuca(static fn() => publisher($pdoR)->publish(['identity_id' => $iidR, 'adapter' => $inR, 'code' => kod(), 'candidates' => $candsR, 'evidence' => [], 'now' => NOW]));
sprawdz('R-1: nowsza ocena DONE (id 2) niż wskazuje głowa (1) -> IdentityInvariantException, zero zapisu', $kR2 === 'IdentityInvariantException' && licz($pdoR, 'product_identity_evaluations') === 2 && (int) glowa($pdoR, $iidR)['revision'] === 0, $kR2);

// ===========================================================================
echo "E7. stale / niezgodność głowy\n";
[$pdo7, $iid7, $in7, $cands7] = scena();
$r7 = publisher($pdo7)->publish(['identity_id' => $iid7, 'adapter' => $in7, 'code' => kod(), 'candidates' => $cands7, 'evidence' => [], 'expected_revision' => 5, 'now' => NOW]);
sprawdz('E7: expected_revision != head.revision -> REFUSED STALE_PUBLISH, zero zapisu', $r7['status'] === 'REFUSED' && $r7['code'] === 'STALE_PUBLISH' && licz($pdo7, 'product_identity_evaluations') === 0);
$r7b = publisher($pdo7)->publish(['identity_id' => $iid7, 'adapter' => $in7, 'code' => kod(), 'candidates' => $cands7, 'evidence' => [], 'expected_revision' => 0, 'now' => NOW]);
sprawdz('E7: expected_revision == head.revision -> PUBLISHED', $r7b['status'] === 'PUBLISHED');
$inObcy = $in7;
$inObcy['product_id'] = 999;
sprawdz('E7: adapter wskazuje inny product_id niż głowa -> IdentityInvariantException, zero zapisu', rzuca(static fn() => publisher($pdo7)->publish(['identity_id' => $iid7, 'adapter' => $inObcy, 'code' => kod(), 'candidates' => [], 'evidence' => [], 'now' => NOW])) === 'IdentityInvariantException' && licz($pdo7, 'product_identity_evaluations') === 1);
// zmiana pola tożsamości -> CHANGED (normalna ścieżka, nie błąd)
$pdo7->exec("UPDATE products SET raw_json = json_set(raw_json, '$.translations.pl_PL.name', 'Falownik ZMIENIONY ABC-1000-X') WHERE id = 15");
$in7c = (new JelonekShoperIdentityAdapter())->identityInput(produktRow($pdo7, 15));
$r7c = publisher($pdo7)->publish(['identity_id' => $iid7, 'adapter' => $in7c, 'code' => kod(), 'candidates' => IdentityCandidateExtractor::extract($in7c['identity_fields']), 'evidence' => [], 'now' => NOW]);
sprawdz('E7: inny fingerprint -> triage CHANGED, base = poprzednia ocena, revision 2', $r7c['status'] === 'PUBLISHED' && $r7c['triage'] === 'CHANGED' && $r7c['revision'] === 2
    && (int) $pdo7->query('SELECT base_evaluation_id FROM product_identity_evaluations WHERE id = ' . (int) $r7c['evaluation_id'])->fetchColumn() === (int) $r7b['evaluation_id']);

// ===========================================================================
echo "E6/E8/E12/E13. fail-closed\n";
sprawdz('E6: brak głowy -> IdentityInvariantException', rzuca(static fn() => publisher($pdo7)->publish(['identity_id' => 424242, 'adapter' => $in7, 'code' => kod(), 'candidates' => [], 'evidence' => [], 'now' => NOW])) === 'IdentityInvariantException');
[$pdo8, $iid8, $in8, $cands8] = scena();
$base8 = ['identity_id' => $iid8, 'adapter' => $in8, 'code' => kod(), 'candidates' => $cands8, 'now' => NOW];
$zle = [
    'bez url i hash' => evidenceDatasheet($skuRef, ['source_url' => null]),
    'tier przy NOT_FOUND' => evidenceDatasheet($skuRef, ['result' => 'NOT_FOUND']),
    'match_kind bez kandydata' => evidenceDatasheet(null, ['candidate_ref' => null]),
    'kandydat bez match_kind' => evidenceDatasheet($skuRef, ['match_kind' => null]),
    'nieznany candidate_ref' => evidenceDatasheet(['candidate_source' => 'local_sku', 'candidate_key' => 'NIE-MA']),
    'source_type spoza enum' => evidenceDatasheet($skuRef, ['source_type' => 'google']),
    'NO_MATCH + FOR' => evidenceDatasheet($skuRef, ['match_kind' => 'NO_MATCH']),
    'NOT_ATTEMPTED z checked_at' => evidenceDatasheet(null, ['candidate_ref' => null, 'match_kind' => null, 'polarity' => null, 'tier' => null, 'result' => 'NOT_ATTEMPTED']),
    'polarity bez kandydata' => evidenceDatasheet(null, ['candidate_ref' => null, 'match_kind' => null, 'tier' => null, 'result' => 'NOT_FOUND', 'checked_at' => NOW]),
    'document_hash nie-hex' => evidenceDatasheet($skuRef, ['document_hash' => 'xyz']),
];
foreach ($zle as $etykieta => $ev) {
    $k = rzuca(static fn() => publisher($pdo8)->publish(array_replace($base8, ['evidence' => [$ev]])));
    sprawdz("E8: evidence {$etykieta} -> wyjątek domenowy przed zapisem", in_array($k, ['IdentityAdapterException', 'IdentityInvariantException'], true) && licz($pdo8, 'product_identity_evaluations') === 0, $k);
}
sprawdz('E8: candidates nie-lista / kandydat spoza enum źródeł -> IdentityAdapterException', rzuca(static fn() => publisher($pdo8)->publish(array_replace($base8, ['candidates' => ['x' => 1], 'evidence' => []]))) === 'IdentityAdapterException'
    && rzuca(static fn() => publisher($pdo8)->publish(array_replace($base8, ['candidates' => [['candidate_source' => 'google', 'candidate_code' => 'A1', 'candidate_key' => 'A1']], 'evidence' => []]))) === 'IdentityAdapterException');
sprawdz('E8: registry_hash zły kształt -> IdentityAdapterException', rzuca(static fn() => publisher($pdo8)->publish(array_replace($base8, ['code' => ['registry_hash' => 'short'] + kod(), 'evidence' => []]))) === 'IdentityAdapterException');
// E13: dedup_key — dwa identyczne evidence w jednym wejściu -> 23000 -> IdentityInvariantException, zero wierszy (E14)
$k13 = rzuca(static fn() => publisher($pdo8)->publish(array_replace($base8, ['evidence' => [evidenceDatasheet($skuRef), evidenceDatasheet($skuRef, ['note' => 'inna notatka'])]])));
sprawdz('E13/E14: duplikat evidence (dedup_key UNIQUE) -> IdentityInvariantException, ROLLBACK: 0 ocen, 0 kandydatów, 0 evidence, głowa PENDING rev 0', $k13 === 'IdentityInvariantException'
    && licz($pdo8, 'product_identity_evaluations') === 0 && licz($pdo8, 'product_identity_candidates') === 0 && licz($pdo8, 'product_identity_evidence') === 0
    && glowa($pdo8, $iid8)['verification_status'] === 'PENDING' && (int) glowa($pdo8, $iid8)['revision'] === 0 && $pdo8->inTransaction() === false, $k13);
// E12: SQL injection jako dane
$inj = "X'); DROP TABLE product_identity; --";
$r12 = publisher($pdo8)->publish(array_replace($base8, ['candidates' => [['candidate_source' => 'operator', 'candidate_code' => $inj, 'candidate_key' => IdentityNormalizer::candidateKey($inj)]], 'evidence' => [evidenceDatasheet(['candidate_source' => 'operator', 'candidate_key' => IdentityNormalizer::candidateKey($inj)], ['extracted_string' => $inj, 'note' => $inj])]]));
sprawdz('E12: payload SQL injection pozostaje danymi (tabela istnieje, wartość zapisana literalnie)', $r12['status'] === 'PUBLISHED' && licz($pdo8, 'product_identity') === 1
    && $pdo8->query('SELECT candidate_code FROM product_identity_candidates')->fetchColumn() === $inj && $pdo8->query('SELECT note FROM product_identity_evidence')->fetchColumn() === $inj);

// ===========================================================================
echo "E4/E5/E14. rollback przy błędzie w środku sekwencji\n";
[$pdo4, $iid4, $in4, $cands4] = scena();
$pdo4->exec("CREATE TRIGGER boom_cand BEFORE INSERT ON product_identity_candidates WHEN NEW.candidate_source = 'name_token' BEGIN SELECT RAISE(ABORT, 'boom'); END");
$k4 = rzuca(static fn() => publisher($pdo4)->publish(['identity_id' => $iid4, 'adapter' => $in4, 'code' => kod(), 'candidates' => $cands4, 'evidence' => [evidenceDatasheet($skuRef)], 'now' => NOW]));
sprawdz('E4: błąd INSERT kandydata -> wyjątek, ROLLBACK: 0 ocen / 0 kandydatów (także local_sku wstawiony wcześniej) / 0 evidence, głowa PENDING', $k4 !== ''
    && licz($pdo4, 'product_identity_evaluations') === 0 && licz($pdo4, 'product_identity_candidates') === 0 && licz($pdo4, 'product_identity_evidence') === 0 && glowa($pdo4, $iid4)['verification_status'] === 'PENDING' && $pdo4->inTransaction() === false, $k4);
[$pdo5, $iid5, $in5, $cands5] = scena();
$pdo5->exec("CREATE TRIGGER boom_evd BEFORE INSERT ON product_identity_evidence BEGIN SELECT RAISE(ABORT, 'boom'); END");
$k5 = rzuca(static fn() => publisher($pdo5)->publish(['identity_id' => $iid5, 'adapter' => $in5, 'code' => kod(), 'candidates' => $cands5, 'evidence' => [evidenceDatasheet($skuRef)], 'now' => NOW]));
sprawdz('E5: błąd INSERT evidence -> ROLLBACK całości (0 ocen, 0 kandydatów), revision 0', $k5 !== '' && licz($pdo5, 'product_identity_evaluations') === 0 && licz($pdo5, 'product_identity_candidates') === 0 && (int) glowa($pdo5, $iid5)['revision'] === 0 && $pdo5->inTransaction() === false, $k5);
$pdo5->beginTransaction();
sprawdz('guard: PDO już w transakcji -> IdentityInvariantException', rzuca(static fn() => publisher($pdo5)->publish(['identity_id' => $iid5, 'adapter' => $in5, 'code' => kod(), 'candidates' => [], 'evidence' => [], 'now' => NOW])) === 'IdentityInvariantException');
$pdo5->rollBack();

// ===========================================================================
echo "E9/E11. kandydat odrzucony nigdy accepted; decyzja WYŁĄCZNIE przez SqlIdentityDecisionWriter\n";
[$pdo9, $iid9, $in9, $cands9] = scena(['code' => 'Jinko 560W_20250805103618', 'translations' => ['pl_PL' => ['name' => 'Panel 560W']]]);
sprawdz('E9: przygotowanie — jedyny kandydat (sku) ma TIMESTAMP_SUFFIX', count($cands9) === 1 && $cands9[0]['rejection_reason'] === 'TIMESTAMP_SUFFIX');
$r9 = publisher($pdo9)->publish(['identity_id' => $iid9, 'adapter' => $in9, 'code' => kod(), 'candidates' => $cands9, 'evidence' => [], 'now' => NOW]);
$c9 = $pdo9->query('SELECT status, rejection_reason FROM product_identity_candidates')->fetch(PDO::FETCH_ASSOC);
sprawdz('E9: kandydat zapisany jako REJECTED z rejection_reason z reguł; 0 PROPOSED -> result UNKNOWN, suggested REQUEST_SUPPLIER_DATA, głowa UNKNOWN, accepted NULL',
    $c9['status'] === 'REJECTED' && $c9['rejection_reason'] === 'TIMESTAMP_SUFFIX' && $r9['result_status'] === 'UNKNOWN'
    && $pdo9->query('SELECT suggested_action FROM product_identity_evaluations')->fetchColumn() === 'REQUEST_SUPPLIER_DATA'
    && glowa($pdo9, $iid9)['verification_status'] === 'UNKNOWN' && glowa($pdo9, $iid9)['accepted_code'] === null);
$w9 = new SqlIdentityDecisionWriter($pdo9, new SqlIdentityState($pdo9));
$c9id = (int) $pdo9->query('SELECT id FROM product_identity_candidates')->fetchColumn();
$d9 = $w9->apply(['identity_id' => $iid9, 'action' => 'ACCEPT_CANDIDATE', 'candidate_id' => $c9id, 'decided_by' => 'op', 'seen_fingerprint' => glowa($pdo9, $iid9)['identity_fingerprint'], 'seen_rules' => IdentityRulesVersion::current(), 'seen_revision' => 1]);
sprawdz('E9: ACCEPT kandydata REJECTED przez DecisionWriter -> DECISION_REFUSED CANDIDATE_NOT_PROPOSED (reguły wygrywają)', $d9['status'] === 'DECISION_REFUSED' && $d9['code'] === 'CANDIDATE_NOT_PROPOSED', json_encode($d9));

// E11: na scenie E1 (pdo, iid) — po publikacji decyzja operatora przechodzi przez istniejący writer
sprawdz('E11: po publikacji głowa nie jest ACCEPTED, żaden kandydat nie jest SELECTED', glowa($pdo, $iid)['verification_status'] === 'REVIEW' && (int) $pdo->query("SELECT COUNT(*) FROM product_identity_candidates WHERE status = 'SELECTED'")->fetchColumn() === 0);
$w = new SqlIdentityDecisionWriter($pdo, new SqlIdentityState($pdo));
$dStale = $w->apply(['identity_id' => $iid, 'action' => 'ACCEPT_CANDIDATE', 'candidate_id' => (int) $skuRow['id'], 'decided_by' => 'op', 'seen_fingerprint' => $h['identity_fingerprint'], 'seen_rules' => IdentityRulesVersion::current(), 'seen_revision' => 0]);
sprawdz('E11: seen_revision 0 (sprzed publikacji) -> STALE_DECISION (publisher bumpnął revision)', $dStale['status'] === 'DECISION_REFUSED' && $dStale['code'] === 'STALE_DECISION');
$dOk = $w->apply(['identity_id' => $iid, 'action' => 'ACCEPT_CANDIDATE', 'candidate_id' => (int) $skuRow['id'], 'evidence_id' => (int) $eRows[0]['id'], 'decided_by' => 'op', 'seen_fingerprint' => $h['identity_fingerprint'], 'seen_rules' => IdentityRulesVersion::current(), 'seen_revision' => 1]);
$hA = glowa($pdo, $iid);
sprawdz('E11: ACCEPT_CANDIDATE z evidence przez SqlIdentityDecisionWriter -> ACCEPTED-operator, accepted_code = kandydat, accepted_evidence_id, revision 2', $dOk['status'] === 'APPLIED' && $hA['verification_status'] === 'ACCEPTED' && $hA['accepted_code'] === 'ABC-1000-X' && $hA['accepted_source_type'] === 'operator' && (int) $hA['accepted_evidence_id'] === (int) $eRows[0]['id'] && (int) $hA['revision'] === 2, json_encode($dOk));
sprawdz('E11: historia decyzji: 1 wiersz ACTIVE z evidence_snapshot_json', (int) $pdo->query("SELECT COUNT(*) FROM product_identity_decisions WHERE status = 'ACTIVE'")->fetchColumn() === 1);
$src = php_strip_whitespace(__DIR__ . '/../lib/identity/repo/SqlIdentityEvaluationPublisher.php');
sprawdz('E11 (statycznie): publisher nie pisze do decisions poza supersede i nie ustawia ACCEPTED', !preg_match('/INSERT INTO\s+\'?\s*\.?\s*SqlIdentityState::T_DECISIONS|INSERT INTO product_identity_decisions/i', $src) && !preg_match('/verification_status\s*=\s*[\'"]ACCEPTED/', $src) && !preg_match('/[\'"]ACCEPTED_BY_POLICY[\'"]\s*[,;)]/', preg_replace('/===\s*[\'"]ACCEPTED_BY_POLICY[\'"]/', '', $src) ?? ''));

// ===========================================================================
echo "supersede (v4.1 3.5) + withdrawn\n";
// głowa ACCEPTED-operator (po E11, pdo/iid); zmiana tożsamości -> CHANGED -> Dc SUPERSEDED, głowa REVIEW OPERATOR_DECISION_INVALIDATED
$pdo->exec("UPDATE products SET raw_json = json_set(raw_json, '$.translations.pl_PL.name', 'Falownik NOWY ABC-1000-X') WHERE id = 15");
$inS = (new JelonekShoperIdentityAdapter())->identityInput(produktRow($pdo, 15));
$rS = publisher($pdo)->publish(['identity_id' => $iid, 'adapter' => $inS, 'code' => kod(), 'candidates' => IdentityCandidateExtractor::extract($inS['identity_fields']), 'evidence' => [], 'now' => '2026-09-22 11:00:00']);
$dRow = $pdo->query('SELECT status, status_reason, superseded_by_evaluation_id FROM product_identity_decisions ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);
$hS = glowa($pdo, $iid);
sprawdz('supersede: CHANGED -> Dc ACTIVE -> SUPERSEDED_PENDING_REVIEW (FINGERPRINT_CHANGED, superseded_by = nowa ocena)', $rS['status'] === 'PUBLISHED' && $rS['triage'] === 'CHANGED' && $dRow['status'] === 'SUPERSEDED_PENDING_REVIEW' && $dRow['status_reason'] === 'FINGERPRINT_CHANGED' && (int) $dRow['superseded_by_evaluation_id'] === (int) $rS['evaluation_id'], json_encode([$rS, $dRow]));
sprawdz('supersede: głowa REVIEW / OPERATOR_DECISION_INVALIDATED / RECONFIRM_OR_REPLACE (P liczone po re-read decyzji), accepted NULL, revision 3', $hS['verification_status'] === 'REVIEW' && $hS['reason_code'] === 'OPERATOR_DECISION_INVALIDATED' && $hS['suggested_action'] === 'RECONFIRM_OR_REPLACE' && $hS['accepted_code'] === null && (int) $hS['revision'] === 3, json_encode($hS));
$rS2 = publisher($pdo)->publish(['identity_id' => $iid, 'adapter' => $inS, 'code' => kod(), 'candidates' => IdentityCandidateExtractor::extract($inS['identity_fields']), 'evidence' => [], 'now' => '2026-09-22 11:01:00']);
sprawdz('supersede: kolejny run bez zmian -> UNCHANGED (P nie promuje, bez auto)', $rS2['status'] === 'REFUSED' && $rS2['code'] === 'UNCHANGED');
[$pdoW, $iidW, $inW, $candsW] = scena([], ['availability_status' => 'missing']);
$rW = publisher($pdoW)->publish(['identity_id' => $iidW, 'adapter' => $inW, 'code' => kod(), 'candidates' => $candsW, 'evidence' => [], 'now' => NOW]);
sprawdz('withdrawn: availability missing -> REFUSED WITHDRAWN_NOT_SUPPORTED, zero zapisu', $rW['status'] === 'REFUSED' && $rW['code'] === 'WITHDRAWN_NOT_SUPPORTED' && licz($pdoW, 'product_identity_evaluations') === 0);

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
