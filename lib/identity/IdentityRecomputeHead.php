<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityPredicates.php';
require_once __DIR__ . '/IdentityInvariantException.php';

/**
 * recompute_head — czysta, TOTALNA funkcja z (E, C, Dc, Dr, R, P) na kolumny I7 głowy
 * (frozen: v3 §3, v4 4.3, v4.1 3.1 (iv) / 3.8 / 3.9, v4.2 3.4, v4.2.2 §2 R(head)).
 *
 * NIE czyta rejestru, policy, product_attributes, products, cache — wszystko utrwalone na E.
 * Nigdy wołana bez E (PENDING ⇒ NO_EVALUATION, I19): brak E = wyjątek.
 *
 * Kolumny I7 (T-N14 porównuje DOKŁADNIE ten zbiór; poza I7: revision, projection_*, created/updated):
 *   identity_fingerprint, rules_version, registry_hash, availability_state,
 *   manufacturer_type, manufacturer_id, identity_class, verification_status,
 *   accepted_code, accepted_source_type, accepted_policy_path, accepted_evidence_id,
 *   accepted_decision_id, accepted_at, component_codes_json, confidence, reason_code,
 *   suggested_action, retry_after_signal, last_evaluation_id, last_evaluated_at,
 *   freshness_checked_at
 *
 * NOTE G1-2 (precedencja reason/suggested_action): "z gałęzi wyżej, inaczej E.*" (v4 4.3):
 *   gałąź Dc -> reason/action z tabeli klas v4.1 3.9 (CODE_MISSING/SET_CODE,
 *   OWN_ROLE_UNPROVED/CONFIRM_OWN_ROLE) albo NULL; gałąź R -> OPERATOR_REOPEN/DEFER_RETRY;
 *   gałąź P -> OPERATOR_DECISION_INVALIDATED/RECONFIRM_OR_REPLACE; pozostałe -> E.*.
 *   confidence i retry_after_signal w gałęziach Dc/R/P = NULL (wartość E dotyczy oceny,
 *   nie stanu narzuconego decyzją).
 * NOTE G1-7 (review): Dr ∧ ¬Dc w gałęzi E -> reason/suggested_action z tabeli klas v4.1 3.9
 *   (CODE_MISSING / SET_CODE) NADPISUJĄ E.*; gałęzie R/P zachowują własny powód.
 * NOTE G1-8 (review): E.resolved_manufacturer_type / resolved_identity_class NULL (osiągalne dla
 *   WITHDRAWN: 0 requestów, brak brand resolution) przy braku Dr -> wyjątek; co WITHDRAWN zapisuje
 *   w resolved_* (np. 'UNKNOWN' albo kopia H0) = luka designu do rozstrzygnięcia przed S6 (REQUIRED).
 * NOTE G1-3 (v3 §3 "przy REJECT: suggested_action liczone z C PROPOSED: 0 ->
 *   REQUEST_SUPPLIER_DATA|DEFER_RETRY"): design nie rozstrzyga, która z dwóch wartości;
 *   G1 przepisuje E.suggested_action bez przeliczania — do doprecyzowania (REQUIRED, nie zgadujemy).
 */
final class IdentityRecomputeHead
{
    public const I7_COLUMNS = [
        'identity_fingerprint', 'rules_version', 'registry_hash', 'availability_state',
        'manufacturer_type', 'manufacturer_id', 'identity_class', 'verification_status',
        'accepted_code', 'accepted_source_type', 'accepted_policy_path', 'accepted_evidence_id',
        'accepted_decision_id', 'accepted_at', 'component_codes_json', 'confidence', 'reason_code',
        'suggested_action', 'retry_after_signal', 'last_evaluation_id', 'last_evaluated_at',
        'freshness_checked_at',
    ];

    /**
     * @param array<string, mixed>|null           $evaluation  E = ostatnia ocena DONE (max id)
     * @param array<int, array<string, mixed>>    $candidates  C = kandydaci E
     * @param array<int, array<string, mixed>>    $decisions   wszystkie decyzje identity (ORDER BY id)
     * @param array<int, array<string, mixed>>    $evidenceOfE evidence E (do freshness_checked_at)
     * @return array<string, mixed> kolumny I7
     */
    public static function compute(?array $evaluation, array $candidates, array $decisions, array $evidenceOfE): array
    {
        if ($evaluation === null) {
            throw new IdentityInvariantException('recompute_head: brak E (głowa PENDING nie podlega recompute, I19)');
        }
        if (($evaluation['run_state'] ?? null) !== 'DONE') {
            throw new IdentityInvariantException('recompute_head: E musi mieć run_state=DONE (FAILED nigdy nie jest E)');
        }
        $E = $evaluation;
        $eId = (int) $E['id'];

        $Dc = IdentityPredicates::codeActive($decisions);
        $Dr = IdentityPredicates::roleActive($decisions);
        $P = IdentityPredicates::pendingReview($decisions);
        $R = IdentityPredicates::reopenPending($decisions, $eId) !== null;

        $snapshot = self::snapshot($E);
        if (!array_key_exists('availability', $snapshot)) {
            throw new IdentityInvariantException('recompute_head: E.input_snapshot_json bez klucza availability (v4.1 3.1 (i))');
        }

        // --- verification_status + reason/suggested/confidence/retry (gałęzie Dc -> R -> P -> E) ---
        $reason = null;
        $suggested = null;
        $confidence = null;
        $retry = null;
        $isNoMpn = $Dc !== null && $Dc['action'] === 'MARK_NO_MPN';
        $isOwn = $Dc !== null && (int) ($Dc['is_own_code'] ?? 0) === 1;

        if ($Dc !== null) {
            $branch = 'Dc';
            $status = $isNoMpn ? 'NO_MPN' : 'ACCEPTED';
        } elseif ($R) {
            $branch = 'R';
            $status = 'REVIEW';
            $reason = 'OPERATOR_REOPEN';
            $suggested = 'DEFER_RETRY';
        } elseif ($P) {
            $branch = 'P';
            $status = 'REVIEW';
            $reason = 'OPERATOR_DECISION_INVALIDATED';
            $suggested = 'RECONFIRM_OR_REPLACE';
        } else {
            $branch = 'E';
            $result = (string) $E['result_status'];
            if ($result === 'ACCEPTED_BY_POLICY') {
                $status = 'ACCEPTED';
            } elseif ($result === 'WITHDRAWN') {
                $status = 'REJECTED';
            } elseif (in_array($result, ['AUTO_CANDIDATE', 'REVIEW', 'UNKNOWN'], true)) {
                $status = $result;
            } else {
                throw new IdentityInvariantException("recompute_head: nieznany E.result_status '{$result}'");
            }
            $reason = $E['reason_code'] ?? null;
            $suggested = $E['suggested_action'] ?? null;
            $confidence = $E['confidence'] ?? null;
            $retry = $E['retry_after_signal'] ?? null;
        }

        // --- manufacturer_* / identity_class (tabela v4.1 3.9, totalna) ---
        if ($Dr !== null) {
            $manufacturerType = 'OWN_PROVED';
            $manufacturerId = self::intOrNull($Dr['manufacturer_id'] ?? null);
            if ($Dc !== null) {
                $identityClass = $isNoMpn ? 'NO_MPN' : ($isOwn ? 'SUPPLIER_OWN_PRODUCT_CODE' : 'EXTERNAL_MANUFACTURER_MPN');
            } else {
                $identityClass = 'UNKNOWN';
            }
        } else {
            // resolved_* są NULL-owalne na E (plan §3.3 A4), ale głowa ma NOT NULL: NULL = luka pisarza E (np. WITHDRAWN) -> fail-closed, nie ''
            if (($E['resolved_manufacturer_type'] ?? null) === null || ($E['resolved_identity_class'] ?? null) === null) {
                throw new IdentityInvariantException('recompute_head: E.resolved_manufacturer_type / resolved_identity_class NULL bez Dr — głowa wymaga NOT NULL (NOTE G1-8)');
            }
            $manufacturerType = (string) $E['resolved_manufacturer_type'];
            $manufacturerId = self::intOrNull($E['resolved_manufacturer_id'] ?? null);
            if ($Dc !== null) {
                if ($isNoMpn) {
                    $identityClass = 'NO_MPN';
                } elseif ($isOwn) {
                    $identityClass = 'UNKNOWN';
                    $reason = 'OWN_ROLE_UNPROVED';
                    $suggested = 'CONFIRM_OWN_ROLE';
                } else {
                    $identityClass = 'EXTERNAL_MANUFACTURER_MPN';
                }
            } else {
                $identityClass = (string) $E['resolved_identity_class'];
            }
        }
        if ($Dr !== null && $Dc === null && $branch === 'E') {
            // v4.1 3.9: Dr ∧ ¬Dc -> "UNKNOWN (reason CODE_MISSING, action SET_CODE)"; tabela klas nadpisuje E.* (NOTE G1-7),
            // gałęzie R/P zachowują własny powód (OPERATOR_REOPEN / OPERATOR_DECISION_INVALIDATED)
            $reason = 'CODE_MISSING';
            $suggested = 'SET_CODE';
        }

        // --- accepted_* (v4 4.3 + v4.1 3.9 jawnie) ---
        $acceptedCode = null;
        $acceptedSourceType = null;
        $acceptedPolicyPath = null;
        $acceptedEvidenceId = null;
        $acceptedDecisionId = null;
        $acceptedAt = null;
        $freshnessCheckedAt = null;

        if ($Dc !== null) {
            if (!isset($Dc['decided_at'])) {
                throw new IdentityInvariantException('recompute_head: Dc bez decided_at (kolumna NOT NULL)');
            }
            $acceptedCode = $Dc['value'] ?? null;
            $acceptedSourceType = 'operator';
            $acceptedEvidenceId = self::intOrNull($Dc['evidence_id'] ?? null);
            $acceptedDecisionId = (int) $Dc['id'];
            $acceptedAt = $Dc['decided_at'];
        } elseif ($status === 'ACCEPTED') {
            $selectedCandidateId = self::intOrNull($E['selected_candidate_id'] ?? null);
            $selectedEvidenceId = self::intOrNull($E['selected_evidence_id'] ?? null);
            if ($selectedCandidateId === null || $selectedEvidenceId === null) {
                throw new IdentityInvariantException('recompute_head: ACCEPTED_BY_POLICY bez selected_candidate_id/selected_evidence_id (I21)');
            }
            $selected = self::rowById($candidates, $selectedCandidateId);
            if ($selected === null) {
                throw new IdentityInvariantException('recompute_head: E.selected_candidate_id nie należy do C');
            }
            $selectedEvidence = self::rowById($evidenceOfE, $selectedEvidenceId);
            if ($selectedEvidence === null) {
                throw new IdentityInvariantException('recompute_head: E.selected_evidence_id nie należy do evidence E');
            }
            $acceptedCode = (string) $selected['candidate_code'];
            $acceptedSourceType = 'auto';
            $acceptedPolicyPath = $E['policy_path'] ?? null;
            $acceptedEvidenceId = $selectedEvidenceId;
            $acceptedDecisionId = null;
            $acceptedAt = $E['finished_at'];
            $freshnessCheckedAt = $selectedEvidence['checked_at'] ?? null;
        }

        // I1: accepted_code IS NOT NULL ⇔ verification_status = 'ACCEPTED'
        if (($acceptedCode !== null) !== ($status === 'ACCEPTED')) {
            throw new IdentityInvariantException('recompute_head: I1 naruszony (accepted_code vs ACCEPTED)');
        }

        return [
            'identity_fingerprint' => (string) $E['identity_fingerprint'],
            'rules_version' => (string) $E['rules_version'],
            'registry_hash' => (string) $E['registry_hash'],
            'availability_state' => (string) $snapshot['availability'],
            'manufacturer_type' => $manufacturerType,
            'manufacturer_id' => $manufacturerId,
            'identity_class' => $identityClass,
            'verification_status' => $status,
            'accepted_code' => $acceptedCode,
            'accepted_source_type' => $acceptedSourceType,
            'accepted_policy_path' => $acceptedPolicyPath,
            'accepted_evidence_id' => $acceptedEvidenceId,
            'accepted_decision_id' => $acceptedDecisionId,
            'accepted_at' => $acceptedAt,
            'component_codes_json' => $E['component_codes_json'] ?? null,
            'confidence' => $confidence,
            'reason_code' => $reason,
            'suggested_action' => $suggested,
            'retry_after_signal' => $retry,
            'last_evaluation_id' => $eId,
            'last_evaluated_at' => $E['finished_at'],
            'freshness_checked_at' => $freshnessCheckedAt,
        ];
    }

    /**
     * Rozjazd I7 między zapisaną głową a recompute (T-N14 / kontrola nocna): lista kolumn różnych.
     * @param array<string, mixed> $storedHead
     * @param array<string, mixed> $recomputed
     * @return string[]
     */
    public static function diffI7(array $storedHead, array $recomputed): array
    {
        $diff = [];
        foreach (self::I7_COLUMNS as $column) {
            $a = self::normalizeForCompare($storedHead[$column] ?? null);
            $b = self::normalizeForCompare($recomputed[$column] ?? null);
            if ($a !== $b) {
                $diff[] = $column;
            }
        }

        return $diff;
    }

    private static function normalizeForCompare(mixed $v): mixed
    {
        // kolumny JSON: baza oddaje string, recompute tablicę — porównanie po zdekodowanej, kanonicznej formie
        if (is_string($v) && $v !== '' && ($v[0] === '[' || $v[0] === '{')) {
            $decoded = json_decode($v, true);
            if (is_array($decoded)) {
                $v = $decoded;
            }
        }
        if (is_array($v)) {
            return json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
        if (is_int($v) || is_float($v)) {
            return (string) $v;
        }

        return $v;
    }

    /** @return array<string, mixed> */
    private static function snapshot(array $E): array
    {
        $raw = $E['input_snapshot_json'] ?? null;
        if (is_array($raw)) {
            return $raw;
        }
        if (is_string($raw)) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        throw new IdentityInvariantException('recompute_head: E.input_snapshot_json nie jest poprawnym JSON-em obiektu');
    }

    /** @param array<int, array<string, mixed>> $rows */
    private static function rowById(array $rows, int $id): ?array
    {
        foreach ($rows as $row) {
            if ((int) $row['id'] === $id) {
                return $row;
            }
        }

        return null;
    }

    private static function intOrNull(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }
}
