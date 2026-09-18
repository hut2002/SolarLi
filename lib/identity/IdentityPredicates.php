<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityInvariantException.php';
require_once __DIR__ . '/IdentityStateReader.php';

/**
 * Predykaty czyste warstwy tożsamości — JEDNA definicja każdego, używana przez
 * recompute_head, triage i bramkę 0 (v4.2.2 §2 (ii): "bez lokalnych wariantów").
 *
 * Wymiary decyzji (E-1 z RA verify: decisions NIE MA kolumny dimension):
 *   CODE  = action IN ('ACCEPT_CANDIDATE','SET_CODE','MARK_NO_MPN')
 *   ROLE  = action = 'CONFIRM_OWN_ROLE'
 *   EVENT = action IN ('REJECT_CANDIDATE','REOPEN')   (status zawsze RECORDED)
 */
final class IdentityPredicates
{
    public const CODE_ACTIONS = ['ACCEPT_CANDIDATE', 'SET_CODE', 'MARK_NO_MPN'];
    public const ROLE_ACTION = 'CONFIRM_OWN_ROLE';
    public const EVENT_ACTIONS = ['REJECT_CANDIDATE', 'REOPEN'];

    /** Zbiór supersede (v4.1 3.5): jedyne triage, które przenoszą ACTIVE -> SUPERSEDED_PENDING_REVIEW. */
    public static function supersedes(string $triage, string $triggerRef): bool
    {
        return $triage === 'CHANGED' || ($triage === 'REVERIFY' && $triggerRef === 'rules');
    }

    public static function isCodeAction(string $action): bool
    {
        return in_array($action, self::CODE_ACTIONS, true);
    }

    /**
     * Dc — decyzja CODE ACTIVE (v4 4.3). UNIQUE(active_key) gwarantuje ≤ 1; > 1 = naruszenie.
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>|null
     */
    public static function codeActive(array $decisions): ?array
    {
        return self::singleActive($decisions, static fn(array $d): bool => self::isCodeAction((string) $d['action']), 'CODE');
    }

    /**
     * Dr — decyzja ROLE ACTIVE (v4 4.3).
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>|null
     */
    public static function roleActive(array $decisions): ?array
    {
        return self::singleActive($decisions, static fn(array $d): bool => $d['action'] === self::ROLE_ACTION, 'ROLE');
    }

    /**
     * P — EXISTS decisions status='SUPERSEDED_PENDING_REVIEW' (CODE lub ROLE; v4.1 3.11).
     * @param array<int, array<string, mixed>> $decisions
     */
    public static function pendingReview(array $decisions): bool
    {
        foreach ($decisions as $d) {
            if ($d['status'] === 'SUPERSEDED_PENDING_REVIEW') {
                return true;
            }
        }

        return false;
    }

    /**
     * R(head) — v4.2.2 §2 (i) z E-1 (predykat po action, bez kolumny dimension):
     *
     *   EXISTS d ( d.action='REOPEN' AND d.status='RECORDED'
     *              AND d.decided_on_evaluation_id = head.last_evaluation_id
     *              AND NOT EXISTS d2 ( d2.action IN CODE AND d2.status='ACTIVE' AND d2.id > d.id ) )
     *
     * Zwraca wiersz d o NAJWIĘKSZYM id spełniający R (trigger_ref 'decision:<MAX(d.id)>',
     * plan v1 NOTE-5) albo null (R FALSE). last_evaluation_id NULL (PENDING) -> R FALSE.
     *
     * @param array<int, array<string, mixed>> $decisions
     * @return array<string, mixed>|null
     */
    public static function reopenPending(array $decisions, ?int $lastEvaluationId): ?array
    {
        if ($lastEvaluationId === null) {
            return null;
        }
        $best = null;
        foreach ($decisions as $d) {
            if ($d['action'] !== 'REOPEN' || $d['status'] !== 'RECORDED') {
                continue;
            }
            if ((int) $d['decided_on_evaluation_id'] !== $lastEvaluationId) {
                continue;
            }
            $consumed = false;
            foreach ($decisions as $d2) {
                if ($d2['status'] === 'ACTIVE' && self::isCodeAction((string) $d2['action']) && (int) $d2['id'] > (int) $d['id']) {
                    $consumed = true;
                    break;
                }
            }
            if ($consumed) {
                continue;
            }
            if ($best === null || (int) $d['id'] > (int) $best['id']) {
                $best = $d;
            }
        }

        return $best;
    }

    /**
     * P_after (v4.2.1 §2 (i)): P OR (EXISTS ACTIVE CODE|ROLE AND triage runu ∈ zbioru supersede).
     * Liczony w fazie pracy i PONOWNIE pod FOR UPDATE (asercja fail-closed, v4.2.1 §2 (iii)).
     * @param array<int, array<string, mixed>> $decisions
     */
    public static function pAfter(array $decisions, string $triage, string $triggerRef): bool
    {
        if (self::pendingReview($decisions)) {
            return true;
        }
        if (!self::supersedes($triage, $triggerRef)) {
            return false;
        }
        foreach ($decisions as $d) {
            if ($d['status'] === 'ACTIVE' && (self::isCodeAction((string) $d['action']) || $d['action'] === self::ROLE_ACTION)) {
                return true;
            }
        }

        return false;
    }

    /**
     * role_component(E, key) (v4.2.1 §3 (i)): EXISTS c ∈ E z c.candidate_key = key AND
     * c.designation_role = 'COMPONENT' — NIEZALEŻNIE od c.status i c.candidate_source.
     * @param array<int, array<string, mixed>> $candidatesOfE
     */
    public static function roleComponent(array $candidatesOfE, string $candidateKey): bool
    {
        foreach ($candidatesOfE as $c) {
            if ($c['candidate_key'] === $candidateKey && ($c['designation_role'] ?? null) === 'COMPONENT') {
                return true;
            }
        }

        return false;
    }

    /**
     * eligible(E) (v4.2.1 §3 (iv) + v4.1 3.6): c.status='PROPOSED' AND
     * (role IN ('SYSTEM','BASE') OR role IS NULL) AND NOT role_component(E, c.candidate_key);
     * jeśli EXISTS c ∈ eligible z rolą SYSTEM -> eligible := eligible ∩ {SYSTEM}.
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @return array<int, array<string, mixed>>
     */
    public static function eligible(array $candidatesOfE): array
    {
        $eligible = [];
        foreach ($candidatesOfE as $c) {
            $role = $c['designation_role'] ?? null;
            if ($c['status'] !== 'PROPOSED') {
                continue;
            }
            if (!($role === null || $role === 'SYSTEM' || $role === 'BASE')) {
                continue;
            }
            if (self::roleComponent($candidatesOfE, (string) $c['candidate_key'])) {
                continue;
            }
            $eligible[] = $c;
        }
        $hasSystem = false;
        foreach ($eligible as $c) {
            if (($c['designation_role'] ?? null) === 'SYSTEM') {
                $hasSystem = true;
                break;
            }
        }
        if ($hasSystem) {
            $eligible = array_values(array_filter($eligible, static fn(array $c): bool => ($c['designation_role'] ?? null) === 'SYSTEM'));
        }

        return $eligible;
    }

    /**
     * SHARED_DOC(head) (v4.1 3.5, porządek po evaluation_id): zwraca document_hash dokumentu
     * wybranego/zaakceptowanego, gdy inny produkt opublikował discovery tego hasha PO naszej
     * ocenie; inaczej null. ACCEPTED-operator zawsze null (I15).
     *
     * @param array<string, mixed> $head
     */
    public static function sharedDocHash(array $head, IdentityStateReader $reader): ?string
    {
        $status = $head['verification_status'];
        if ($status !== 'AUTO_CANDIDATE' && $status !== 'ACCEPTED') {
            return null;
        }
        if (($head['accepted_source_type'] ?? null) === 'operator') {
            return null;
        }
        $lastEvaluationId = $head['last_evaluation_id'] ?? null;
        if ($lastEvaluationId === null) {
            return null;
        }
        if ($status === 'ACCEPTED') {
            $evidenceId = $head['accepted_evidence_id'] ?? null;
        } else {
            $e = $reader->evaluationById((int) $lastEvaluationId);
            if ($e === null) {
                throw new IdentityInvariantException("SHARED_DOC: head.last_evaluation_id={$lastEvaluationId} nie istnieje (FK)");
            }
            $evidenceId = $e['selected_evidence_id'] ?? null;
        }
        if ($evidenceId === null) {
            return null;
        }
        $ev = $reader->evidenceById((int) $evidenceId);
        if ($ev === null) {
            throw new IdentityInvariantException("SHARED_DOC: evidence id={$evidenceId} nie istnieje (FK)");
        }
        $hash = $ev['document_hash'] ?? null;
        if ($hash === null || $hash === '') {
            return null;
        }
        if (!$reader->hasForeignDiscoveryAfter((string) $hash, (int) $head['id'], (int) $lastEvaluationId)) {
            return null;
        }

        return (string) $hash;
    }

    /**
     * @param array<int, array<string, mixed>> $decisions
     * @param callable(array<string, mixed>): bool $matches
     * @return array<string, mixed>|null
     */
    private static function singleActive(array $decisions, callable $matches, string $dimension): ?array
    {
        $found = null;
        foreach ($decisions as $d) {
            if ($d['status'] !== 'ACTIVE' || !$matches($d)) {
                continue;
            }
            if ($found !== null) {
                throw new IdentityInvariantException("IdentityPredicates: > 1 decyzja {$dimension} ACTIVE dla identity (UNIQUE active_key naruszony)");
            }
            $found = $d;
        }

        return $found;
    }
}
