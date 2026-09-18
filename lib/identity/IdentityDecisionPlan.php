<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityDecisionRules.php';
require_once __DIR__ . '/IdentityPredicates.php';
require_once __DIR__ . '/IdentityNormalizer.php';
require_once __DIR__ . '/IdentityCandidateRules.php';
require_once __DIR__ . '/IdentityInvariantException.php';

/**
 * Planer transakcji decyzji operatora (S6) — CZYSTA funkcja, zero DB/sieci.
 *
 * Z (action, żądanie, GŁOWA, ostatnia ocena DONE E, kandydaci E, wszystkie decyzje)
 * liczy albo ODMOWĘ (DECISION_REFUSED:<code>), albo uporządkowany PLAN zapisu:
 *   - new_decision       pola nowego wiersza decisions (bez id/audytu — dokłada je warstwa zapisu)
 *   - pre_insert         zmiany statusu WCZEŚNIEJSZYCH decyzji do wykonania PRZED INSERT (REPLACED: active_key -> NULL)
 *   - post_insert        zmiany WCZEŚNIEJSZYCH decyzji PO INSERT (wskaźnik replaced_by/revoked_by -> nowa decyzja)
 *   - candidate_updates  mutacje candidates.status (I18), status_by='operator'
 *
 * Kolejność pre/insert/post wynika z braku odroczenia więzów w InnoDB (v4.1 §3.2 REPLACED,
 * v4.1 §3.11 / v4.2 §3.4 REVOKED). Warstwa zapisu (repo/) wykonuje: pre_insert -> INSERT ->
 * post_insert -> candidate_updates -> recompute_head -> UPDATE głowy (revision+1). ODMOWA = zero zapisów.
 *
 * Reguły ODMOWY nie są duplikowane — pochodzą wyłącznie z IdentityDecisionRules
 * (kolejność v4.2.2 §3 (ii)); predykaty Dc/Dr/R z IdentityPredicaTes. Ten planer decyduje
 * WYŁĄCZNIE o sekwencji zapisu i mutacjach — nie liczy kolumn głowy (to IdentityRecomputeHead).
 *
 * Wymiary (E-1, bez kolumny dimension — po action):
 *   CODE = ACCEPT_CANDIDATE|SET_CODE|MARK_NO_MPN ; ROLE = CONFIRM_OWN_ROLE ; EVENT = REJECT_CANDIDATE|REOPEN.
 */
final class IdentityDecisionPlan
{
    public const ACTIONS = [
        'ACCEPT_CANDIDATE', 'SET_CODE', 'MARK_NO_MPN', 'CONFIRM_OWN_ROLE', 'REJECT_CANDIDATE', 'REOPEN',
    ];

    /** Stany "bieżącej" decyzji wymiaru CODE/ROLE (przechodzą w REPLACED przy nowej decyzji tego wymiaru). */
    private const OPEN_STATES = ['ACTIVE', 'SUPERSEDED_PENDING_REVIEW'];

    public const REASON_OPERATOR_REPLACE = 'OPERATOR_REPLACE';
    public const REASON_OPERATOR_RECONFIRM = 'OPERATOR_RECONFIRM';
    public const REASON_OPERATOR_REOPEN = 'OPERATOR_REOPEN';

    /** rejection_reason dla candidates.status='REJECTED' po REJECT_CANDIDATE (v4 §4.2, słownik A5). */
    public const REJECTION_OPERATOR_REJECTED = 'OPERATOR_REJECTED';

    /**
     * @param array<string, mixed>              $req           {candidate_id?, value?, evidence_id?, manufacturer_id?, is_own_code?, decided_on_revision?, decided_on_fingerprint?, decided_on_rules?}
     * @param array<string, mixed>              $head          GŁOWA (revision, identity_fingerprint, rules_version, verification_status, accepted_source_type, last_evaluation_id)
     * @param array<string, mixed>|null         $E             ostatnia ocena DONE albo null (PENDING)
     * @param array<int, array<string, mixed>>  $candidatesOfE kandydaci E (evaluation_id = head.last_evaluation_id)
     * @param array<int, array<string, mixed>>  $decisions     decisionsFor(identity), ORDER BY id ASC
     * @return array<string, mixed> ['refused'=>CODE] albo ['new_decision'=>…, 'pre_insert'=>[…], 'post_insert'=>[…], 'candidate_updates'=>[…]]
     */
    public static function plan(string $action, array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): array
    {
        switch ($action) {
            case 'ACCEPT_CANDIDATE':
                return self::planAccept($req, $head, $E, $candidatesOfE, $decisions);
            case 'SET_CODE':
                return self::planSetCode($req, $head, $E, $candidatesOfE, $decisions);
            case 'MARK_NO_MPN':
                return self::planMarkNoMpn($req, $head, $E, $candidatesOfE, $decisions);
            case 'CONFIRM_OWN_ROLE':
                return self::planConfirmOwnRole($req, $head, $E, $decisions);
            case 'REJECT_CANDIDATE':
                return self::planReject($req, $head, $E, $candidatesOfE, $decisions);
            case 'REOPEN':
                return self::planReopen($req, $head, $E, $candidatesOfE, $decisions);
            default:
                throw new IdentityInvariantException("IdentityDecisionPlan: nieznana akcja '{$action}'");
        }
    }

    /**
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     * @param array<string, mixed>|null $E
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>
     */
    private static function planAccept(array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): array
    {
        $refused = IdentityDecisionRules::refuseAccept($req, $head, $E, $candidatesOfE);
        if ($refused !== null) {
            return ['refused' => $refused];
        }
        $c = self::candidateInE($candidatesOfE, (int) $req['candidate_id']);
        if ($c === null) {
            throw new IdentityInvariantException('IdentityDecisionPlan: ACCEPT przeszedł odmowy, ale kandydat nie należy do E');
        }
        $isOwn = self::ownFlag($req);
        $plan = self::codeReplacePlan([
            'action' => 'ACCEPT_CANDIDATE',
            'value' => (string) $c['candidate_code'],
            'candidate_id' => (int) $c['id'],
            'evidence_id' => self::intOrNull($req['evidence_id'] ?? null),
            'manufacturer_id' => null,
            'is_own_code' => $isOwn,
            'status' => 'ACTIVE',
        ], $decisions, $isOwn === 1, false);

        // I18 / v4.2 §3.3: zaakceptowany kandydat -> SELECTED (operator); pozostali SELECTED w E -> SUPERSEDED.
        $updates = [];
        foreach ($candidatesOfE as $cand) {
            if (($cand['status'] ?? null) !== 'SELECTED') {
                continue;
            }
            if ((int) $cand['id'] !== (int) $c['id']) {
                $updates[] = self::candUpdate((int) $cand['id'], 'SUPERSEDED');
            }
        }
        $updates[] = self::candUpdate((int) $c['id'], 'SELECTED');
        $plan['candidate_updates'] = $updates;

        return $plan;
    }

    /**
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     * @param array<string, mixed>|null $E
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>
     */
    private static function planSetCode(array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): array
    {
        $refused = IdentityDecisionRules::refuseSetCode($req, $head, $E, $candidatesOfE);
        if ($refused !== null) {
            return ['refused' => $refused];
        }
        // R-4: accepted_code operatora musi przejść I5/P5 (walidacja kształtu wejścia, nie odmowa ze słownika);
        // ten sam walidator co pipeline (design v1 §7.3, plan v1 §5), bez kopiowania I5 lokalnie.
        $value = (string) ($req['value'] ?? '');
        if (trim($value) === '' || !IdentityCandidateRules::acceptedCodeValid($value)) {
            throw new IdentityInvariantException("IdentityDecisionPlan: SET_CODE — accepted_code '{$value}' nie przechodzi I5/P5 (pusty albo token ilości)");
        }
        $isOwn = self::ownFlag($req);
        $plan = self::codeReplacePlan([
            'action' => 'SET_CODE',
            'value' => (string) $req['value'],
            'candidate_id' => null,
            'evidence_id' => null, // ck_dec_evidence_pair: evidence_id wymaga candidate_id
            'manufacturer_id' => null,
            'is_own_code' => $isOwn,
            'status' => 'ACTIVE',
        ], $decisions, $isOwn === 1, false);
        $plan['candidate_updates'] = self::supersedeSelected($candidatesOfE);

        return $plan;
    }

    /**
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     * @param array<string, mixed>|null $E
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>
     */
    private static function planMarkNoMpn(array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): array
    {
        $refused = IdentityDecisionRules::refuseMarkNoMpn($req, $head, $E);
        if ($refused !== null) {
            return ['refused' => $refused];
        }
        // MARK_NO_MPN zawsze zamyka ROLE SUPERSEDED (v4.2 §3.4a, I22), niezależnie od is_own_code.
        $plan = self::codeReplacePlan([
            'action' => 'MARK_NO_MPN',
            'value' => null,
            'candidate_id' => null,
            'evidence_id' => null,
            'manufacturer_id' => null,
            'is_own_code' => 0,
            'status' => 'ACTIVE',
        ], $decisions, false, true);
        $plan['candidate_updates'] = self::supersedeSelected($candidatesOfE);

        return $plan;
    }

    /**
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     * @param array<string, mixed>|null $E
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>
     */
    private static function planConfirmOwnRole(array $req, array $head, ?array $E, array $decisions): array
    {
        $refused = IdentityDecisionRules::refuseConfirmOwnRole($req, $head, $E);
        if ($refused !== null) {
            return ['refused' => $refused];
        }
        if (($req['manufacturer_id'] ?? null) === null) {
            throw new IdentityInvariantException('IdentityDecisionPlan: CONFIRM_OWN_ROLE wymaga manufacturer_id (ck_dec_role_manufacturer)');
        }
        $preInsert = [];
        $postInsert = [];
        $currentRole = self::currentOpen($decisions, true);
        if ($currentRole !== null) {
            // ROLE ACTIVE lub SUPERSEDED_PENDING_REVIEW -> REPLACED (v4.1 §3.11: rola zamykana wyłącznie przez CONFIRM_OWN_ROLE).
            // R-3 (v4 §4.2): ROLE nie ma value -> "identyczne" = ten sam manufacturer_id (RECONFIRM), inaczej REPLACE.
            $reason = ((int) ($currentRole['manufacturer_id'] ?? 0) === (int) $req['manufacturer_id'])
                ? self::REASON_OPERATOR_RECONFIRM : self::REASON_OPERATOR_REPLACE;
            $preInsert[] = self::statusUpdate((int) $currentRole['id'], 'REPLACED', $reason);
            $postInsert[] = self::pointerUpdate((int) $currentRole['id'], 'replaced_by_decision_id');
        }

        return [
            'new_decision' => [
                'action' => 'CONFIRM_OWN_ROLE',
                'value' => null,
                'candidate_id' => null,
                'evidence_id' => null,
                'manufacturer_id' => (int) $req['manufacturer_id'],
                'is_own_code' => 0,
                'status' => 'ACTIVE',
            ],
            'pre_insert' => $preInsert,
            'post_insert' => $postInsert,
            'candidate_updates' => [],
        ];
    }

    /**
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     * @param array<string, mixed>|null $E
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>
     */
    private static function planReject(array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): array
    {
        $refused = IdentityDecisionRules::refuseReject($req, $head, $E, $candidatesOfE, $decisions);
        if ($refused !== null) {
            return ['refused' => $refused];
        }
        $c = self::candidateInE($candidatesOfE, (int) $req['candidate_id']);
        if ($c === null) {
            throw new IdentityInvariantException('IdentityDecisionPlan: REJECT przeszedł odmowy, ale kandydat nie należy do E');
        }

        return [
            'new_decision' => [
                'action' => 'REJECT_CANDIDATE',
                'value' => null,
                'candidate_id' => (int) $c['id'],
                'evidence_id' => self::intOrNull($req['evidence_id'] ?? null),
                'manufacturer_id' => null,
                'is_own_code' => 0,
                'status' => 'RECORDED',
            ],
            'pre_insert' => [],
            'post_insert' => [],
            // R-2 (v4 §4.2): REJECTED z rejection_reason='OPERATOR_REJECTED' (słownik A5).
            'candidate_updates' => [self::candUpdate((int) $c['id'], 'REJECTED', self::REJECTION_OPERATOR_REJECTED)],
        ];
    }

    /**
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     * @param array<string, mixed>|null $E
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>
     */
    private static function planReopen(array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): array
    {
        $refused = IdentityDecisionRules::refuseReopen($req, $head, $E);
        if ($refused !== null) {
            return ['refused' => $refused];
        }
        // v4.1 §3.11: WSZYSTKIE decyzje CODE w {ACTIVE, SUPERSEDED_PENDING_REVIEW} -> REVOKED (revoked_by = REOPEN).
        $postInsert = [];
        foreach ($decisions as $d) {
            if (!IdentityPredicates::isCodeAction((string) $d['action'])) {
                continue;
            }
            if (!in_array($d['status'] ?? null, self::OPEN_STATES, true)) {
                continue;
            }
            $postInsert[] = self::revokeUpdate((int) $d['id'], self::REASON_OPERATOR_REOPEN);
        }

        return [
            'new_decision' => [
                'action' => 'REOPEN',
                'value' => null,
                'candidate_id' => null,
                'evidence_id' => null,
                'manufacturer_id' => null,
                'is_own_code' => 0,
                'status' => 'RECORDED',
            ],
            'pre_insert' => [],
            'post_insert' => $postInsert,
            // I18: po REOPEN głowa nie jest ACCEPTED — żaden kandydat E nie może zostać SELECTED.
            'candidate_updates' => self::supersedeSelected($candidatesOfE),
        ];
    }

    /**
     * Wspólny szkielet decyzji CODE (ACCEPT/SET_CODE/MARK_NO_MPN): REPLACED bieżącej Dc/CODE
     * (v4.1 §3.2) + ewentualne zamknięcie ROLE SUPERSEDED (v4.2 §3.4a).
     *
     * @param array<string, mixed>              $newDecision
     * @param array<int, array<string, mixed>>  $decisions
     * @param bool                              $isOwn        is_own_code decyzji CODE
     * @param bool                              $isNoMpn      MARK_NO_MPN (zawsze zamyka ROLE SUPERSEDED)
     * @return array<string, mixed>
     */
    private static function codeReplacePlan(array $newDecision, array $decisions, bool $isOwn, bool $isNoMpn): array
    {
        $preInsert = [];
        $postInsert = [];

        $currentCode = self::currentOpen($decisions, false);
        if ($currentCode !== null) {
            // R-3 (v4 §4.2): OPERATOR_RECONFIRM gdy value identyczne, inaczej OPERATOR_REPLACE (MARK_NO_MPN: NULL===NULL -> RECONFIRM).
            $reason = (($currentCode['value'] ?? null) === ($newDecision['value'] ?? null))
                ? self::REASON_OPERATOR_RECONFIRM : self::REASON_OPERATOR_REPLACE;
            $preInsert[] = self::statusUpdate((int) $currentCode['id'], 'REPLACED', $reason);
            $postInsert[] = self::pointerUpdate((int) $currentCode['id'], 'replaced_by_decision_id');
        }

        // v4.2 §3.4a: CODE is_own_code=0 albo MARK_NO_MPN -> ROLE SUPERSEDED_PENDING_REVIEW -> REVOKED (I22).
        if ($isNoMpn || !$isOwn) {
            $roleSuperseded = self::roleSuperseded($decisions);
            if ($roleSuperseded !== null) {
                $postInsert[] = self::revokeUpdate((int) $roleSuperseded['id'], self::REASON_OPERATOR_REPLACE);
            }
        }

        return [
            'new_decision' => $newDecision,
            'pre_insert' => $preInsert,
            'post_insert' => $postInsert,
            'candidate_updates' => [],
        ];
    }

    /**
     * Jedyna "bieżąca" decyzja wymiaru w stanie {ACTIVE, SUPERSEDED_PENDING_REVIEW} (≤ 1;
     * cykl ACTIVE->SUPERSEDED->REPLACED nigdy nie zostawia dwóch). > 1 = niespójność.
     *
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>|null
     */
    private static function currentOpen(array $decisions, bool $role): ?array
    {
        $found = null;
        foreach ($decisions as $d) {
            $matchesDimension = $role
                ? ($d['action'] === IdentityPredicates::ROLE_ACTION)
                : IdentityPredicates::isCodeAction((string) $d['action']);
            if (!$matchesDimension || !in_array($d['status'] ?? null, self::OPEN_STATES, true)) {
                continue;
            }
            if ($found !== null) {
                $dim = $role ? 'ROLE' : 'CODE';
                throw new IdentityInvariantException("IdentityDecisionPlan: > 1 bieżąca decyzja {$dim} w stanie ACTIVE/SUPERSEDED dla identity");
            }
            $found = $d;
        }

        return $found;
    }

    /**
     * ROLE w statusie SUPERSEDED_PENDING_REVIEW (≤ 1).
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>|null
     */
    private static function roleSuperseded(array $decisions): ?array
    {
        foreach ($decisions as $d) {
            if ($d['action'] === IdentityPredicates::ROLE_ACTION && ($d['status'] ?? null) === 'SUPERSEDED_PENDING_REVIEW') {
                return $d;
            }
        }

        return null;
    }

    /**
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @return array<int, array<string, mixed>>
     */
    private static function supersedeSelected(array $candidatesOfE): array
    {
        $updates = [];
        foreach ($candidatesOfE as $cand) {
            if (($cand['status'] ?? null) === 'SELECTED') {
                $updates[] = self::candUpdate((int) $cand['id'], 'SUPERSEDED');
            }
        }

        return $updates;
    }

    /** @return array{id:int, status:string, status_reason:string} */
    private static function statusUpdate(int $id, string $status, string $reason): array
    {
        return ['id' => $id, 'status' => $status, 'status_reason' => $reason];
    }

    /** @return array{id:int, pointer:string} tylko wskaźnik (status już ustawiony w pre_insert) */
    private static function pointerUpdate(int $id, string $pointer): array
    {
        return ['id' => $id, 'pointer' => $pointer];
    }

    /** @return array{id:int, status:string, status_reason:string, pointer:string} */
    private static function revokeUpdate(int $id, string $reason): array
    {
        return ['id' => $id, 'status' => 'REVOKED', 'status_reason' => $reason, 'pointer' => 'revoked_by_decision_id'];
    }

    /**
     * @param ?string $rejectionReason klucz rejection_reason dołączany TYLKO dla REJECTED (R-2); inne statusy bez niego
     * @return array<string, mixed> {id, status, status_by[, rejection_reason]}
     */
    private static function candUpdate(int $id, string $status, ?string $rejectionReason = null): array
    {
        $u = ['id' => $id, 'status' => $status, 'status_by' => 'operator'];
        if ($rejectionReason !== null) {
            $u['rejection_reason'] = $rejectionReason;
        }

        return $u;
    }

    private static function ownFlag(array $req): int
    {
        return (int) ($req['is_own_code'] ?? 0) === 1 ? 1 : 0;
    }

    /**
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @return array<string, mixed>|null
     */
    private static function candidateInE(array $candidatesOfE, int $candidateId): ?array
    {
        foreach ($candidatesOfE as $c) {
            if ((int) $c['id'] === $candidateId) {
                return $c;
            }
        }

        return null;
    }

    private static function intOrNull(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }
}
