<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityPredicates.php';
require_once __DIR__ . '/IdentityStateReader.php';

/**
 * Triage = predykaty liczone ze stanu (frozen: v4 3.2 + v4.1 3.1 bramka 0 / 3(g) / 5(ii)(iii)
 * + v4.2 3.1 (NOT P AND NOT R) + v4.2.2 3(c) R(head) z konsumpcją). Żaden sygnał jednorazowy.
 * Predykat pozostaje TRUE, dopóki DONE publikacja nie zaktualizuje kolumn głowy.
 *
 * Wynik: ['triage' => NEW|CHANGED|REVERIFY|IDENTITY_MISSING|UNCHANGED, 'trigger_ref' => string,
 *         'withdrawn' => bool]   (withdrawn = ocena bez researchu, result_status WITHDRAWN, v4.1 3.1 (ii))
 *
 * Kolejność (B1): 0 bramka dostępności -> 1 NEW -> 2 CHANGED -> 3 REVERIFY (a)(b)(c)(d)(e)(g)
 * -> 4 skrót (Dc ACTIVE i nic z 1-3 -> UNCHANGED) -> 5 IDENTITY_MISSING (i)(iii) -> 6 UNCHANGED.
 *
 * NOTE G1-9: krok 5 z v4 3.2 ma trzy klauzule; (ii) verify_requested USUNIĘTA w v4.1 3.3; trzecia
 * ("retry_after_signal pasuje do stanu adaptera — i tak wchodzi w fingerprint => CHANGED") nie ma
 * własnego predykatu: każdy taki sygnał (attachment_added, producer_set, supplier_feed_received)
 * zmienia identity_fingerprint i jest konsumowany krokiem 2. Zostają (i) registry i (iii) availability.
 */
final class IdentityTriage
{
    public const NEW = 'NEW';
    public const CHANGED = 'CHANGED';
    public const REVERIFY = 'REVERIFY';
    public const IDENTITY_MISSING = 'IDENTITY_MISSING';
    public const UNCHANGED = 'UNCHANGED';

    /**
     * @param array<string, mixed>|null $head          wiersz product_identity albo null (brak głowy)
     * @param array<string, mixed>      $adapter       ['fingerprint' => string, 'availability' => string]
     * @param array<string, mixed>      $code          ['rules_version' => string, 'registry_hash' => string,
     *                                                  'enabled_paths' => string[], 'now' => DateTimeImmutable,
     *                                                  'freshness_days' => ?int (null = próg wyłączony, N1)]
     * @return array{triage: string, trigger_ref: string, withdrawn: bool}
     */
    public static function decide(?array $head, array $adapter, array $code, IdentityStateReader $reader): array
    {
        $fingerprint = (string) $adapter['fingerprint'];
        $availability = (string) $adapter['availability'];
        $isNew = $head === null || ($head['last_evaluation_id'] ?? null) === null;

        $decisions = $head === null ? [] : $reader->decisionsFor((int) $head['id']);
        $lastEvaluationId = $head === null ? null : self::intOrNull($head['last_evaluation_id'] ?? null);

        // 0 — bramka dostępności (v4.1 3.1 (iii), v4.2 3.1 (i))
        if ($availability !== 'present') {
            if ($isNew) {
                return self::result(self::NEW, '', true);
            }
            $status = (string) $head['verification_status'];
            if (in_array($status, ['AUTO_CANDIDATE', 'REVIEW', 'UNKNOWN'], true)
                && ($head['availability_state'] ?? null) === 'present'
                && !IdentityPredicates::pendingReview($decisions)
                && IdentityPredicates::reopenPending($decisions, $lastEvaluationId) === null
            ) {
                return self::result(self::IDENTITY_MISSING, 'signal:availability:absent', true);
            }

            return self::result(self::UNCHANGED, '', false);
        }

        // 1 — NEW (v3 §9: brak głowy OR last_evaluation_id IS NULL)
        if ($isNew) {
            return self::result(self::NEW, '', false);
        }

        // 2 — CHANGED
        if ($fingerprint !== (string) $head['identity_fingerprint']) {
            return self::result(self::CHANGED, '', false);
        }

        // 3 — REVERIFY
        $status = (string) $head['verification_status'];
        $isAcceptedAuto = $status === 'ACCEPTED' && ($head['accepted_source_type'] ?? null) === 'auto';

        // (a) rules
        if ((string) $code['rules_version'] !== (string) $head['rules_version']) {
            return self::result(self::REVERIFY, 'rules', false);
        }
        // (b) freshness — WYŁĄCZNIE ACCEPTED-auto (kontrakt 9a); próg T = parametr (N1)
        $freshnessDays = $code['freshness_days'] ?? null;
        if ($isAcceptedAuto && $freshnessDays !== null && ($head['freshness_checked_at'] ?? null) !== null) {
            /** @var \DateTimeImmutable $now */
            $now = $code['now'];
            $threshold = $now->sub(new \DateInterval('P' . (int) $freshnessDays . 'D'));
            $checked = new \DateTimeImmutable((string) $head['freshness_checked_at'], $now->getTimezone());
            if ($checked < $threshold) {
                return self::result(self::REVERIFY, 'freshness:' . $now->format('Y-m-d'), false);
            }
        }
        // (c) R(head) — jedna definicja (v4.2.2), trigger 'decision:<MAX(d.id)>' (NOTE-5)
        $reopen = IdentityPredicates::reopenPending($decisions, $lastEvaluationId);
        if ($reopen !== null) {
            return self::result(self::REVERIFY, 'decision:' . (int) $reopen['id'], false);
        }
        // (d) SHARED_DOC (v4.1 3.5)
        $sharedHash = IdentityPredicates::sharedDocHash($head, $reader);
        if ($sharedHash !== null) {
            return self::result(self::REVERIFY, 'document_shared:' . substr($sharedHash, 0, 16), false);
        }
        // (e) auto path disabled
        if ($isAcceptedAuto && !in_array((string) ($head['accepted_policy_path'] ?? ''), (array) ($code['enabled_paths'] ?? []), true)) {
            return self::result(self::REVERIFY, 'auto_path_disabled:' . (string) ($head['accepted_policy_path'] ?? ''), false);
        }
        // (g) registry dla ACCEPTED-auto (v4.1 3.13)
        $registryHash = (string) $code['registry_hash'];
        if ($isAcceptedAuto && $registryHash !== (string) $head['registry_hash']) {
            return self::result(self::REVERIFY, 'registry:' . substr($registryHash, 0, 16), false);
        }

        // 4 — skrót: decyzja CODE ACTIVE i nic z 1-3
        if (IdentityPredicates::codeActive($decisions) !== null) {
            return self::result(self::UNCHANGED, '', false);
        }

        // 5 — IDENTITY_MISSING
        if (in_array($status, ['REVIEW', 'UNKNOWN', 'AUTO_CANDIDATE'], true) && $registryHash !== (string) $head['registry_hash']) {
            return self::result(self::IDENTITY_MISSING, 'signal:registry_changed:' . substr($registryHash, 0, 16), false);
        }
        if ($status === 'REJECTED') {
            // availability === 'present' tutaj z konstrukcji (bramka 0 obsłużyła <> 'present')
            return self::result(self::IDENTITY_MISSING, 'signal:availability:present', false);
        }

        // 6 — UNCHANGED
        return self::result(self::UNCHANGED, '', false);
    }

    /** @return array{triage: string, trigger_ref: string, withdrawn: bool} */
    private static function result(string $triage, string $triggerRef, bool $withdrawn): array
    {
        return ['triage' => $triage, 'trigger_ref' => $triggerRef, 'withdrawn' => $withdrawn];
    }

    private static function intOrNull(mixed $v): ?int
    {
        return $v === null ? null : (int) $v;
    }
}
