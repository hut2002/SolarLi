<?php
declare(strict_types=1);
/**
 * Testy CZYSTEGO planera transakcji decyzji operatora (MPN / product identity — S6).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_decision_plan_test.php
 *   (ext/intl potrzebne: SET_CODE COMPONENT_ROLE liczy candidate_key przez IdentityNormalizer).
 *
 * ZERO DB / sieci — planer to funkcja czysta (arrays -> plan | odmowa). Weryfikuje:
 *   1. odmowy (kolejność v4.2.2 §3 (ii); STALE, NO_EVALUATION, WITHDRAWN, CANDIDATE_x, COMPONENT_ROLE)
 *      — wszystkie z IdentityDecisionRules, nie zduplikowane w planerze
 *   2. sekwencje zapisu: REPLACED (v4.1 §3.2) pre/post insert; REVOKED ROLE (v4.2 §3.4a);
 *      REOPEN rewokuje WSZYSTKIE CODE {ACTIVE,SUPERSEDED} (v4.1 §3.11)
 *   3. mutacje candidates.status (I18, v4.2 §3.3): ACCEPT -> SELECTED; SET_CODE/MARK_NO_MPN/REOPEN -> SUPERSEDED; REJECT -> REJECTED
 *   4. is_own_code: own=1 NIE zamyka ROLE (3.4b); own=0 / MARK_NO_MPN zamyka ROLE SUPERSEDED (3.4a, I22)
 *   5. fail-closed: > 1 bieżąca decyzja CODE = wyjątek; CONFIRM_OWN_ROLE bez manufacturer_id = wyjątek; nieznana akcja = wyjątek
 * Poziom dowodu: runtime tested (logika czysta). Sekwencja na realnych więzach + atomiczność = identity_decision_writer_test.php.
 */

require_once __DIR__ . '/../lib/identity/IdentityDecisionPlan.php';
require_once __DIR__ . '/../lib/identity/IdentityDecisionRules.php';
require_once __DIR__ . '/../lib/identity/IdentityNormalizer.php';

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

/** Głowa referencyjna: REVIEW, ostatnia ocena 100, revision 3, fp/rv ustalone. */
function glowa(array $over = []): array
{
    return array_merge([
        'id' => 1, 'revision' => 3, 'identity_fingerprint' => 'fp', 'rules_version' => 'rv',
        'verification_status' => 'REVIEW', 'accepted_source_type' => null, 'last_evaluation_id' => 100,
    ], $over);
}

/** Żądanie zgodne z głową (nie-stale); nadpisz do testów. */
function zadanie(array $over = []): array
{
    return array_merge([
        'decided_on_revision' => 3, 'decided_on_fingerprint' => 'fp', 'decided_on_rules' => 'rv',
        'is_own_code' => 0,
    ], $over);
}

/** E = ostatnia ocena DONE. */
function ocena(array $over = []): array
{
    return array_merge([
        'id' => 100, 'run_state' => 'DONE', 'result_status' => 'REVIEW', 'selected_candidate_id' => null,
    ], $over);
}

function kandydat(int $id, string $status = 'PROPOSED', ?string $role = null, ?string $code = null): array
{
    return [
        'id' => $id, 'candidate_code' => $code ?? "CODE{$id}", 'candidate_key' => IdentityNormalizer::candidateKey($code ?? "CODE{$id}"),
        'candidate_source' => 'local_name', 'designation_role' => $role, 'status' => $status,
    ];
}

function decyzja(int $id, string $action, string $status, array $over = []): array
{
    return array_merge(['id' => $id, 'action' => $action, 'status' => $status, 'candidate_id' => null, 'manufacturer_id' => null, 'is_own_code' => 0], $over);
}

/** @param array<int, array<string, mixed>> $list */
function znajdz(array $list, int $id): ?array
{
    foreach ($list as $u) {
        if ((int) $u['id'] === $id) {
            return $u;
        }
    }

    return null;
}

// ===========================================================================
// 1. ODMOWY — wspólny prefiks (wszystkie akcje) + specyficzne
// ===========================================================================
echo "1. ODMOWY (kolejność v4.2.2 §3 (ii))\n";

$cands = [kandydat(5)];
// STALE: seen_revision != head.revision
$p = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5, 'decided_on_revision' => 2]), glowa(), ocena(), $cands, []);
sprawdz('STALE_DECISION: seen_revision != head.revision', ($p['refused'] ?? null) === 'STALE_DECISION');

$p = IdentityDecisionPlan::plan('REOPEN', zadanie(['decided_on_fingerprint' => 'INNE']), glowa(), ocena(), [], []);
sprawdz('STALE_DECISION dotyczy też REOPEN (fingerprint)', ($p['refused'] ?? null) === 'STALE_DECISION');

// NO_EVALUATION: head.last_evaluation_id === null
$p = IdentityDecisionPlan::plan('MARK_NO_MPN', zadanie(), glowa(['last_evaluation_id' => null, 'verification_status' => 'PENDING']), null, [], []);
sprawdz('NO_EVALUATION: last_evaluation_id NULL (PENDING)', ($p['refused'] ?? null) === 'NO_EVALUATION');

// WITHDRAWN: E.result_status = WITHDRAWN
$p = IdentityDecisionPlan::plan('CONFIRM_OWN_ROLE', zadanie(['manufacturer_id' => 7]), glowa(['verification_status' => 'REJECTED']), ocena(['result_status' => 'WITHDRAWN']), [], []);
sprawdz('WITHDRAWN: E WITHDRAWN blokuje każdą akcję (tu CONFIRM_OWN_ROLE)', ($p['refused'] ?? null) === 'WITHDRAWN');

// ACCEPT: CANDIDATE_NOT_CURRENT (kandydat spoza E)
$p = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 999]), glowa(), ocena(), $cands, []);
sprawdz('ACCEPT CANDIDATE_NOT_CURRENT (kandydat spoza E)', ($p['refused'] ?? null) === 'CANDIDATE_NOT_CURRENT');

// ACCEPT: COMPONENT_ROLE (kandydat COMPONENT)
$compCands = [kandydat(5, 'PROPOSED', 'COMPONENT', 'LUNA2000-5-E0')];
$p = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(), ocena(), $compCands, []);
sprawdz('ACCEPT COMPONENT_ROLE (SYSTEM MPN != COMPONENT MPN)', ($p['refused'] ?? null) === 'COMPONENT_ROLE');

// ACCEPT: CANDIDATE_NOT_PROPOSED (status REJECTED)
$p = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(), ocena(), [kandydat(5, 'REJECTED')], []);
sprawdz('ACCEPT CANDIDATE_NOT_PROPOSED (kandydat REJECTED)', ($p['refused'] ?? null) === 'CANDIDATE_NOT_PROPOSED');

// SET_CODE: COMPONENT_ROLE (value = klucz kandydata COMPONENT)
$p = IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'LUNA2000-5-E0']), glowa(), ocena(), $compCands, []);
sprawdz('SET_CODE COMPONENT_ROLE (value = klucz COMPONENT, v4.2 §4)', ($p['refused'] ?? null) === 'COMPONENT_ROLE');

// SET_CODE: kod spoza kandydatów E przechodzi
$p = IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'DEYE-SUN-8K']), glowa(), ocena(), $compCands, []);
sprawdz('SET_CODE kodu spoza COMPONENT przechodzi (nie odmowa)', !isset($p['refused']));

// REJECT: CANDIDATE_ACCEPTED (odrzucenie kandydata Dc)
$dcAccept = decyzja(10, 'ACCEPT_CANDIDATE', 'ACTIVE', ['candidate_id' => 5, 'value' => 'CODE5']);
$p = IdentityDecisionPlan::plan('REJECT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']), ocena(), [kandydat(5, 'SELECTED')], [$dcAccept]);
sprawdz('REJECT CANDIDATE_ACCEPTED (kandydat wskazany przez Dc)', ($p['refused'] ?? null) === 'CANDIDATE_ACCEPTED');

// ===========================================================================
// 2. ACCEPT_CANDIDATE — sekwencja + kandydaci
// ===========================================================================
echo "2. ACCEPT_CANDIDATE\n";

// A1: brak wcześniejszej Dc -> INSERT ACTIVE, zero pre/post, kandydat -> SELECTED
$p = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(), ocena(), [kandydat(5), kandydat(6)], []);
sprawdz('ACCEPT A1: new_decision ACTIVE, action=ACCEPT_CANDIDATE', ($p['new_decision']['status'] ?? '') === 'ACTIVE' && ($p['new_decision']['action'] ?? '') === 'ACCEPT_CANDIDATE');
sprawdz('ACCEPT A1: value = candidate_code kandydata', ($p['new_decision']['value'] ?? '') === 'CODE5' && (int) $p['new_decision']['candidate_id'] === 5);
sprawdz('ACCEPT A1: brak pre/post insert (brak wcześniejszej Dc)', $p['pre_insert'] === [] && $p['post_insert'] === []);
sprawdz('ACCEPT A1: kandydat 5 -> SELECTED (operator)', znajdz($p['candidate_updates'], 5) === ['id' => 5, 'status' => 'SELECTED', 'status_by' => 'operator']);

// A2: wcześniejsza Dc ACTIVE (kandydat 6 SELECTED) -> REPLACED + kandydat 6 SUPERSEDED, 5 SELECTED
$dcOld = decyzja(10, 'SET_CODE', 'ACTIVE', ['value' => 'OLD']);
$p = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(), ocena(), [kandydat(5), kandydat(6, 'SELECTED')], [$dcOld]);
sprawdz('ACCEPT A2: pre_insert REPLACED starej Dc (OPERATOR_REPLACE)', znajdz($p['pre_insert'], 10) === ['id' => 10, 'status' => 'REPLACED', 'status_reason' => 'OPERATOR_REPLACE']);
sprawdz('ACCEPT A2: post_insert wskaźnik replaced_by starej Dc', znajdz($p['post_insert'], 10) === ['id' => 10, 'pointer' => 'replaced_by_decision_id']);
sprawdz('ACCEPT A2: poprzedni SELECTED (6) -> SUPERSEDED', znajdz($p['candidate_updates'], 6) === ['id' => 6, 'status' => 'SUPERSEDED', 'status_by' => 'operator']);
sprawdz('ACCEPT A2: nowy (5) -> SELECTED', znajdz($p['candidate_updates'], 5) === ['id' => 5, 'status' => 'SELECTED', 'status_by' => 'operator']);

// A3: is_own_code=0 + ROLE SUPERSEDED -> ROLE REVOKED (3.4a); is_own_code=1 -> ROLE zostaje (3.4b)
$roleSup = decyzja(11, 'CONFIRM_OWN_ROLE', 'SUPERSEDED_PENDING_REVIEW', ['manufacturer_id' => 7]);
$p0 = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5, 'is_own_code' => 0]), glowa(), ocena(), [kandydat(5)], [$roleSup]);
sprawdz('ACCEPT A3 own=0: ROLE SUPERSEDED -> REVOKED (3.4a, I22)', znajdz($p0['post_insert'], 11) === ['id' => 11, 'status' => 'REVOKED', 'status_reason' => 'OPERATOR_REPLACE', 'pointer' => 'revoked_by_decision_id']);
$p1 = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5, 'is_own_code' => 1]), glowa(), ocena(), [kandydat(5)], [$roleSup]);
sprawdz('ACCEPT A3 own=1: ROLE SUPERSEDED NIE rewokowana (3.4b)', znajdz($p1['post_insert'], 11) === null && (int) $p1['new_decision']['is_own_code'] === 1);

// ===========================================================================
// 3. SET_CODE / MARK_NO_MPN
// ===========================================================================
echo "3. SET_CODE / MARK_NO_MPN\n";

$p = IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'DEYE-SUN-8K']), glowa(), ocena(), [kandydat(6, 'SELECTED')], []);
sprawdz('SET_CODE: new_decision ACTIVE, value, candidate_id NULL', ($p['new_decision']['status'] ?? '') === 'ACTIVE' && $p['new_decision']['value'] === 'DEYE-SUN-8K' && $p['new_decision']['candidate_id'] === null);
sprawdz('SET_CODE: evidence_id NULL (ck_dec_evidence_pair)', $p['new_decision']['evidence_id'] === null);
sprawdz('SET_CODE: SELECTED kandydat E -> SUPERSEDED', znajdz($p['candidate_updates'], 6) === ['id' => 6, 'status' => 'SUPERSEDED', 'status_by' => 'operator']);

$p = IdentityDecisionPlan::plan('MARK_NO_MPN', zadanie(), glowa(), ocena(), [kandydat(6, 'SELECTED')], [$roleSup]);
sprawdz('MARK_NO_MPN: new_decision ACTIVE, value NULL', ($p['new_decision']['status'] ?? '') === 'ACTIVE' && $p['new_decision']['value'] === null && ($p['new_decision']['action'] ?? '') === 'MARK_NO_MPN');
sprawdz('MARK_NO_MPN: ROLE SUPERSEDED -> REVOKED niezależnie od own (I22)', znajdz($p['post_insert'], 11) !== null && znajdz($p['post_insert'], 11)['status'] === 'REVOKED');
sprawdz('MARK_NO_MPN: SELECTED -> SUPERSEDED', znajdz($p['candidate_updates'], 6) !== null);

// ===========================================================================
// 4. CONFIRM_OWN_ROLE
// ===========================================================================
echo "4. CONFIRM_OWN_ROLE\n";

$p = IdentityDecisionPlan::plan('CONFIRM_OWN_ROLE', zadanie(['manufacturer_id' => 7]), glowa(), ocena(), [], []);
sprawdz('CONFIRM_OWN_ROLE: new_decision ACTIVE, manufacturer_id, brak zmian kandydatów', ($p['new_decision']['status'] ?? '') === 'ACTIVE' && (int) $p['new_decision']['manufacturer_id'] === 7 && $p['candidate_updates'] === []);
sprawdz('CONFIRM_OWN_ROLE: brak wcześniejszej roli -> zero pre/post', $p['pre_insert'] === [] && $p['post_insert'] === []);

$roleActive = decyzja(11, 'CONFIRM_OWN_ROLE', 'ACTIVE', ['manufacturer_id' => 7]);
$p = IdentityDecisionPlan::plan('CONFIRM_OWN_ROLE', zadanie(['manufacturer_id' => 8]), glowa(), ocena(), [], [$roleActive]);
sprawdz('CONFIRM_OWN_ROLE: wcześniejsza ROLE ACTIVE -> REPLACED + replaced_by', znajdz($p['pre_insert'], 11) === ['id' => 11, 'status' => 'REPLACED', 'status_reason' => 'OPERATOR_REPLACE'] && znajdz($p['post_insert'], 11) === ['id' => 11, 'pointer' => 'replaced_by_decision_id']);

sprawdz('CONFIRM_OWN_ROLE bez manufacturer_id -> IdentityInvariantException', rzuca(static fn() => IdentityDecisionPlan::plan('CONFIRM_OWN_ROLE', zadanie(), glowa(), ocena(), [], [])) === 'IdentityInvariantException');

// ===========================================================================
// 5. REJECT_CANDIDATE (+ G1-3)
// ===========================================================================
echo "5. REJECT_CANDIDATE + G1-3\n";

$p = IdentityDecisionPlan::plan('REJECT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(), ocena(), [kandydat(5), kandydat(6)], []);
sprawdz('REJECT: new_decision RECORDED (EVENT), candidate_id', ($p['new_decision']['status'] ?? '') === 'RECORDED' && (int) $p['new_decision']['candidate_id'] === 5);
// R-2: rejection_reason = OPERATOR_REJECTED (v4 §4.2)
sprawdz('R-2 REJECT: kandydat 5 -> REJECTED + rejection_reason OPERATOR_REJECTED', znajdz($p['candidate_updates'], 5) === ['id' => 5, 'status' => 'REJECTED', 'status_by' => 'operator', 'rejection_reason' => 'OPERATOR_REJECTED']);
// R-2: SELECTED/SUPERSEDED (ACCEPT/SET_CODE) NIE dostają rejection_reason
$pAcc = IdentityDecisionPlan::plan('ACCEPT_CANDIDATE', zadanie(['candidate_id' => 5]), glowa(), ocena(), [kandydat(5)], []);
sprawdz('R-2: SELECTED bez rejection_reason', !array_key_exists('rejection_reason', znajdz($pAcc['candidate_updates'], 5) ?? []));

// G1-3: po REJECT 0 PROPOSED bez Dc/R -> REQUEST_SUPPLIER_DATA (reguła transakcji, tu przez DecisionRules)
$candsAfterReject = [kandydat(5, 'REJECTED'), kandydat(6, 'REJECTED')];
sprawdz('G1-3: 0 PROPOSED + brak Dc/R -> REQUEST_SUPPLIER_DATA', IdentityDecisionRules::rejectSuggestedAction($candsAfterReject, [], 100) === 'REQUEST_SUPPLIER_DATA');
sprawdz('G1-3: >=1 PROPOSED -> null (brak override)', IdentityDecisionRules::rejectSuggestedAction([kandydat(5, 'REJECTED'), kandydat(6, 'PROPOSED')], [], 100) === null);

// ===========================================================================
// 6. REOPEN — rewokuje WSZYSTKIE CODE {ACTIVE,SUPERSEDED} + supersede SELECTED
// ===========================================================================
echo "6. REOPEN (v4.1 §3.11)\n";

// nie może współistnieć > 1 CODE open, ale REOPEN musi rewokować i ACTIVE, i (gdyby był) SUPERSEDED — testujemy oba osobno
$dcActive = decyzja(10, 'ACCEPT_CANDIDATE', 'ACTIVE', ['candidate_id' => 5, 'value' => 'CODE5']);
$p = IdentityDecisionPlan::plan('REOPEN', zadanie(), glowa(['verification_status' => 'ACCEPTED', 'accepted_source_type' => 'operator']), ocena(), [kandydat(5, 'SELECTED')], [$dcActive]);
sprawdz('REOPEN: new_decision RECORDED (EVENT)', ($p['new_decision']['status'] ?? '') === 'RECORDED' && ($p['new_decision']['action'] ?? '') === 'REOPEN');
sprawdz('REOPEN: CODE ACTIVE -> REVOKED (OPERATOR_REOPEN, revoked_by)', znajdz($p['post_insert'], 10) === ['id' => 10, 'status' => 'REVOKED', 'status_reason' => 'OPERATOR_REOPEN', 'pointer' => 'revoked_by_decision_id']);
sprawdz('REOPEN: SELECTED kandydat (Dc) -> SUPERSEDED (I18)', znajdz($p['candidate_updates'], 5) === ['id' => 5, 'status' => 'SUPERSEDED', 'status_by' => 'operator']);

$dcSup = decyzja(12, 'SET_CODE', 'SUPERSEDED_PENDING_REVIEW', ['value' => 'X']);
$p = IdentityDecisionPlan::plan('REOPEN', zadanie(), glowa(), ocena(), [], [$dcSup]);
sprawdz('REOPEN: CODE SUPERSEDED_PENDING_REVIEW też -> REVOKED', znajdz($p['post_insert'], 12) !== null && znajdz($p['post_insert'], 12)['status'] === 'REVOKED');

// ===========================================================================
// 7. R-3 — OPERATOR_RECONFIRM vs OPERATOR_REPLACE (v4 §4.2, kryterium: value identyczne)
// ===========================================================================
echo "7. R-3 RECONFIRM vs REPLACE\n";

// CODE: SET_CODE tą samą wartością (value identyczne) -> RECONFIRM
$dcCode = decyzja(10, 'SET_CODE', 'ACTIVE', ['value' => 'CODE-X']);
$p = IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'CODE-X']), glowa(), ocena(), [], [$dcCode]);
sprawdz('R-3 CODE: SET_CODE tej samej wartości -> OPERATOR_RECONFIRM', znajdz($p['pre_insert'], 10)['status_reason'] === 'OPERATOR_RECONFIRM');
// CODE: inna wartość -> REPLACE
$p = IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'CODE-Y']), glowa(), ocena(), [], [$dcCode]);
sprawdz('R-3 CODE: inna wartość -> OPERATOR_REPLACE', znajdz($p['pre_insert'], 10)['status_reason'] === 'OPERATOR_REPLACE');
// CODE: MARK_NO_MPN po MARK_NO_MPN (NULL===NULL) -> RECONFIRM
$dcNoMpn = decyzja(12, 'MARK_NO_MPN', 'ACTIVE', ['value' => null]);
$p = IdentityDecisionPlan::plan('MARK_NO_MPN', zadanie(), glowa(), ocena(), [], [$dcNoMpn]);
sprawdz('R-3 CODE: MARK_NO_MPN po MARK_NO_MPN (NULL===NULL) -> RECONFIRM', znajdz($p['pre_insert'], 12)['status_reason'] === 'OPERATOR_RECONFIRM');

// ROLE: ten sam manufacturer_id -> RECONFIRM; inny -> REPLACE
$roleA = decyzja(11, 'CONFIRM_OWN_ROLE', 'ACTIVE', ['manufacturer_id' => 7]);
$p = IdentityDecisionPlan::plan('CONFIRM_OWN_ROLE', zadanie(['manufacturer_id' => 7]), glowa(), ocena(), [], [$roleA]);
sprawdz('R-3 ROLE: ten sam manufacturer_id -> OPERATOR_RECONFIRM', znajdz($p['pre_insert'], 11)['status_reason'] === 'OPERATOR_RECONFIRM');
$p = IdentityDecisionPlan::plan('CONFIRM_OWN_ROLE', zadanie(['manufacturer_id' => 8]), glowa(), ocena(), [], [$roleA]);
sprawdz('R-3 ROLE: inny manufacturer_id -> OPERATOR_REPLACE', znajdz($p['pre_insert'], 11)['status_reason'] === 'OPERATOR_REPLACE');

// ===========================================================================
// 8. R-4 — SET_CODE walidacja I5/P5 (IdentityCandidateRules::acceptedCodeValid)
// ===========================================================================
echo "8. R-4 SET_CODE walidacja I5\n";

sprawdz('R-4: SET_CODE z tokenem ilości ("10 szt") -> IdentityInvariantException', rzuca(static fn() => IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => '10 szt']), glowa(), ocena(), [], [])) === 'IdentityInvariantException');
sprawdz('R-4: SET_CODE pusty -> IdentityInvariantException', rzuca(static fn() => IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => '   ']), glowa(), ocena(), [], [])) === 'IdentityInvariantException');
sprawdz('R-4: poprawny kod SET_CODE przechodzi (bez odmowy, bez wyjątku)', !isset(IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'SUN-8K-SG01LP1-EU']), glowa(), ocena(), [], [])['refused']));

// ===========================================================================
// 9. FAIL-CLOSED
// ===========================================================================
echo "9. FAIL-CLOSED\n";

// > 1 bieżąca decyzja CODE (ACTIVE + SUPERSEDED jednocześnie) — stan niespójny -> wyjątek przy CODE action
$twoOpen = [decyzja(10, 'SET_CODE', 'ACTIVE', ['value' => 'A']), decyzja(11, 'ACCEPT_CANDIDATE', 'SUPERSEDED_PENDING_REVIEW', ['candidate_id' => 5, 'value' => 'B'])];
sprawdz('> 1 bieżąca CODE (ACTIVE+SUPERSEDED) -> IdentityInvariantException', rzuca(static fn() => IdentityDecisionPlan::plan('SET_CODE', zadanie(['value' => 'C']), glowa(), ocena(), [], $twoOpen)) === 'IdentityInvariantException');

sprawdz('nieznana akcja -> IdentityInvariantException', rzuca(static fn() => IdentityDecisionPlan::plan('NOPE', zadanie(), glowa(), ocena(), [], [])) === 'IdentityInvariantException');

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
