<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityNormalizer.php';
require_once __DIR__ . '/IdentityPredicates.php';

/**
 * Bramki decyzji operatora — czyste funkcje odmowy (frozen design: kolejność
 * odmów v4.2.2 §3 (ii), warunek REJECT_CANDIDATE v4.1 §3.10, bramka roli
 * SET_CODE v4.2 §4, bramka WITHDRAWN v4.2 §3.3 (ii), NO_EVALUATION v4.1 §3.12).
 *
 * To NIE jest transakcja decyzji (S6) ani pisarz DB: funkcja tylko rozstrzyga,
 * czy żądanie operatora byłoby ODRZUCONE i z jakim kodem DECISION_REFUSED:<code>,
 * albo null (przechodzi). Odmowa = brak wiersza, bez zmiany revision (v4.1 §5 (6));
 * egzekwuje to warstwa zapisu, nie ta klasa.
 *
 * ZERO DB / sieci / rejestru — wejściem są wiersze czytane przez
 * IdentityStateReader (head, ostatnia ocena DONE, kandydaci E, decyzje).
 *
 * Rozstrzygnięcia clarification (G1-3) wbudowane tutaj jako czysta reguła;
 * pełna transakcja REJECT / pisarz WITHDRAWN pozostają w S6 (DEFERRED).
 */
final class IdentityDecisionRules
{
    /** Kody DECISION_REFUSED (kolejność odmów v4.2.2 §3 (ii)). */
    public const REFUSE_STALE_DECISION = 'STALE_DECISION';
    public const REFUSE_NO_EVALUATION = 'NO_EVALUATION';
    public const REFUSE_WITHDRAWN = 'WITHDRAWN';
    public const REFUSE_CANDIDATE_NOT_CURRENT = 'CANDIDATE_NOT_CURRENT';
    public const REFUSE_COMPONENT_ROLE = 'COMPONENT_ROLE';
    public const REFUSE_CANDIDATE_NOT_PROPOSED = 'CANDIDATE_NOT_PROPOSED';
    public const REFUSE_CANDIDATE_ACCEPTED = 'CANDIDATE_ACCEPTED';

    /** suggested_action po REJECT bez pozostałych kandydatów (G1-3, clarify §2). */
    public const SUGGESTED_REQUEST_SUPPLIER_DATA = 'REQUEST_SUPPLIER_DATA';

    /**
     * Jedyny kształt evidence ZA kandydatem (allowlista, fail-closed). docs/00 (~823, zatwierdzone
     * przez operatora 2026-09-22): „exact code + exact product/variant match = wystarczające evidence
     * dla MPN; sam fakt wystąpienia dowolnego numeru nie wystarcza”. Odpowiada to jedynemu dowodowi
     * akceptującemu, jaki produkuje PdfEvidenceBuilder: result=FOUND, match_kind=MATCH_EXACT, polarity=FOR.
     * Każdy inny match_kind (MATCH_FAMILY/BASE_ONLY/SUFFIX_DIFF/NO_MATCH/REFUSE) oraz każda przyszła
     * wartość enuma jest DOMYŚLNIE odrzucana dla ACCEPT (allowlista, nie denylista).
     */
    private const EVIDENCE_MATCH_ACCEPTING = 'MATCH_EXACT';

    /** Jedyny result akceptujący dla ACCEPT (allowlista, fail-closed): brak/inny result → odrzucenie. */
    private const EVIDENCE_RESULT_ACCEPTING = 'FOUND';

    /** Jedyna polarity akceptująca dla ACCEPT (allowlista, fail-closed): NULL/AGAINST/inna → odrzucenie. */
    private const EVIDENCE_POLARITY_ACCEPTING = 'FOR';

    /**
     * C1 — wiązanie evidence decyzji (ACCEPT_CANDIDATE / REJECT_CANDIDATE) z kandydatem, EGZEKWOWANE
     * W PHP przed jakimkolwiek zapisem. Zwraca komunikat naruszenia (warstwa zapisu → fail-closed,
     * zero zapisów) albo null (przechodzi). Deterministyczne, NIE polega na wyjątku FK z bazy.
     *
     * Gdy evidence_id podane (opcjonalne — brak = nic do związania, ck_dec_evidence_pair):
     *   1. evidence_id ∈ evidence oceny E  → ta sama ocena/kontekst (E), a przez nią ta sama identity;
     *   2. evidence.candidate_id NOT NULL;
     *   3. evidence.candidate_id == candidate_id decyzji.
     * Punkty 2-3 DUBLUJĄ (defense-in-depth) żywy FK fk_dec_evidence_candidate (evidence_id, candidate_id)
     * → evidence(id, candidate_id) + ck_dec_evidence_pair; punkt 1 (zawężenie do bieżącej E) NIE jest
     * egzekwowany przez FK (fk_dec_evidence wiąże tylko po identity_id, nie po evaluation_id) — to
     * właściwe dodanie. Sens: bez tego stare evidence poprzedniej oceny tej samej identity przeszłoby FK.
     *
     * Dla ACCEPT dodatkowo (4): evidence musi być pełnym dowodem ZA kandydatem — PEŁNA allowlista
     *   poprawnego kształtu (fail-closed): result = FOUND, match_kind = MATCH_EXACT, polarity = FOR
     *   (patrz EVIDENCE_RESULT_ACCEPTING / EVIDENCE_MATCH_ACCEPTING / EVIDENCE_POLARITY_ACCEPTING).
     *   KAŻDA inna kombinacja (inny/brak result, inny/NULL match_kind, polarity NULL/AGAINST/inna) jest
     *   DOMYŚLNIE odrzucana. REJECT dopuszcza dowód przeciw (odrzucamy kandydata WŁAŚNIE na jego
     *   podstawie), więc bramka (4) go nie dotyczy.
     * FK nie egzekwuje (4) — to jedyna bramka semantyczna, wyłącznie w PHP.
     *
     * @param array<int, array<string, mixed>> $evidenceOfE evidence oceny E (SqlIdentityState::evidenceOf)
     */
    public static function evidenceBindingViolation(string $action, int $candidateId, ?int $evidenceId, array $evidenceOfE): ?string
    {
        if ($evidenceId === null) {
            return null;
        }
        $row = null;
        foreach ($evidenceOfE as $e) {
            if ((int) ($e['id'] ?? 0) === $evidenceId) {
                $row = $e;
                break;
            }
        }
        if ($row === null) {
            return "evidence_id={$evidenceId} nie należy do evidence oceny E (nieistniejące albo z innej identity/oceny)";
        }
        if (($row['candidate_id'] ?? null) === null) {
            return "evidence_id={$evidenceId} bez candidate_id — dowód bez kandydata nie wiąże {$action}";
        }
        if ((int) $row['candidate_id'] !== $candidateId) {
            return "evidence_id={$evidenceId}.candidate_id=" . (int) $row['candidate_id'] . " != decyzja.candidate_id={$candidateId}";
        }
        if ($action === 'ACCEPT_CANDIDATE'
            && (($row['result'] ?? null) !== self::EVIDENCE_RESULT_ACCEPTING
                || ($row['match_kind'] ?? null) !== self::EVIDENCE_MATCH_ACCEPTING
                || ($row['polarity'] ?? null) !== self::EVIDENCE_POLARITY_ACCEPTING)) {
            return "evidence_id={$evidenceId} nie jest pełnym dopasowaniem akceptującym (wymagane result=FOUND, match_kind=MATCH_EXACT, polarity=FOR) — niedopuszczalne dla ACCEPT_CANDIDATE";
        }

        return null;
    }

    /**
     * ACCEPT_CANDIDATE — pełna kolejność odmów v4.2.2 §3 (ii):
     * STALE_DECISION -> NO_EVALUATION -> WITHDRAWN -> CANDIDATE_NOT_CURRENT
     * -> COMPONENT_ROLE -> CANDIDATE_NOT_PROPOSED | CANDIDATE_ACCEPTED.
     * Zwraca kod odmowy albo null (żądanie przeszłoby).
     *
     * @param array<string, mixed>              $req           {candidate_id, decided_on_*?}
     * @param array<string, mixed>              $head          głowa (revision, identity_fingerprint, rules_version, verification_status, accepted_source_type, last_evaluation_id)
     * @param array<string, mixed>|null         $E             ostatnia ocena DONE (result_status, selected_candidate_id) albo null
     * @param array<int, array<string, mixed>>  $candidatesOfE kandydaci oceny E
     */
    public static function refuseAccept(array $req, array $head, ?array $E, array $candidatesOfE): ?string
    {
        $pre = self::preconditionRefusal($req, $head, $E);
        if ($pre !== null) {
            return $pre;
        }
        $c = self::candidateInE($candidatesOfE, (int) $req['candidate_id']);
        if ($c === null) {
            return self::REFUSE_CANDIDATE_NOT_CURRENT;
        }
        if (IdentityPredicates::roleComponent($candidatesOfE, (string) $c['candidate_key'])) {
            return self::REFUSE_COMPONENT_ROLE;
        }
        if (self::acceptStatusAllowed($c, $E, $head)) {
            return null;
        }

        return ($c['status'] ?? null) === 'SELECTED' ? self::REFUSE_CANDIDATE_ACCEPTED : self::REFUSE_CANDIDATE_NOT_PROPOSED;
    }

    /**
     * REJECT_CANDIDATE — warunek zapisu v4.1 §3.10: kandydat ∈ E AND status='PROPOSED'
     * AND c.id ≠ Dc.candidate_id AND c.id ≠ E.selected_candidate_id-przy-ACCEPTED-auto;
     * inaczej CANDIDATE_NOT_CURRENT | CANDIDATE_ACCEPTED | CANDIDATE_NOT_PROPOSED.
     *
     * @param array<string, mixed>              $req           {candidate_id, decided_on_*?}
     * @param array<string, mixed>              $head
     * @param array<string, mixed>|null         $E
     * @param array<int, array<string, mixed>>  $candidatesOfE
     * @param array<int, array<string, mixed>>  $decisions     decisionsFor(identity)
     */
    public static function refuseReject(array $req, array $head, ?array $E, array $candidatesOfE, array $decisions): ?string
    {
        $pre = self::preconditionRefusal($req, $head, $E);
        if ($pre !== null) {
            return $pre;
        }
        $c = self::candidateInE($candidatesOfE, (int) $req['candidate_id']);
        if ($c === null) {
            return self::REFUSE_CANDIDATE_NOT_CURRENT;
        }
        $Dc = IdentityPredicates::codeActive($decisions);
        if ($Dc !== null && ($Dc['candidate_id'] ?? null) !== null && (int) $Dc['candidate_id'] === (int) $c['id']) {
            return self::REFUSE_CANDIDATE_ACCEPTED;
        }
        if (self::isSelectedUnderAuto($c, $E, $head)) {
            return self::REFUSE_CANDIDATE_ACCEPTED;
        }
        if (($c['status'] ?? null) !== 'PROPOSED') {
            return self::REFUSE_CANDIDATE_NOT_PROPOSED;
        }

        return null;
    }

    /**
     * SET_CODE — bramka roli v4.2 §4: candidate_key(value) NIE może być kluczem
     * kandydata COMPONENT w E (SYSTEM MPN ≠ COMPONENT MPN); porównanie po kluczu,
     * nie po surowym stringu. Poprzedza ją wspólna bramka (STALE/NO_EVALUATION/WITHDRAWN).
     * Kod spoza kandydatów E (albo o roli SYSTEM/BASE) przechodzi.
     *
     * @param array<string, mixed>              $req           {value, decided_on_*?}
     * @param array<string, mixed>              $head
     * @param array<string, mixed>|null         $E
     * @param array<int, array<string, mixed>>  $candidatesOfE
     */
    public static function refuseSetCode(array $req, array $head, ?array $E, array $candidatesOfE): ?string
    {
        $pre = self::preconditionRefusal($req, $head, $E);
        if ($pre !== null) {
            return $pre;
        }
        $key = IdentityNormalizer::candidateKey((string) $req['value']);
        if (IdentityPredicates::roleComponent($candidatesOfE, $key)) {
            return self::REFUSE_COMPONENT_ROLE;
        }

        return null;
    }

    /**
     * MARK_NO_MPN — brak bramki specyficznej dla akcji; obowiązuje wyłącznie wspólny
     * prefiks odmów (STALE_DECISION -> NO_EVALUATION -> WITHDRAWN, v4.2.2 §3 (ii) /
     * v4.2 §3.1 (ii)). Zwraca kod odmowy albo null.
     *
     * @param array<string, mixed>       $req  {decided_on_*?}
     * @param array<string, mixed>       $head
     * @param array<string, mixed>|null  $E
     */
    public static function refuseMarkNoMpn(array $req, array $head, ?array $E): ?string
    {
        return self::preconditionRefusal($req, $head, $E);
    }

    /**
     * REOPEN — jak MARK_NO_MPN: wyłącznie wspólny prefiks odmów (v4.2 §3.1 (ii):
     * REOPEN na głowie z E WITHDRAWN -> WITHDRAWN; PENDING -> NO_EVALUATION).
     *
     * @param array<string, mixed>       $req  {decided_on_*?}
     * @param array<string, mixed>       $head
     * @param array<string, mixed>|null  $E
     */
    public static function refuseReopen(array $req, array $head, ?array $E): ?string
    {
        return self::preconditionRefusal($req, $head, $E);
    }

    /**
     * CONFIRM_OWN_ROLE — wyłącznie wspólny prefiks odmów (wymiar ROLE nie ma bramki
     * kandydata/komponentu). Wymóg manufacturer_id NOT NULL to walidacja kształtu
     * wejścia (ck_dec_role_manufacturer), egzekwowana w warstwie zapisu, nie odmowa.
     *
     * @param array<string, mixed>       $req  {decided_on_*?}
     * @param array<string, mixed>       $head
     * @param array<string, mixed>|null  $E
     */
    public static function refuseConfirmOwnRole(array $req, array $head, ?array $E): ?string
    {
        return self::preconditionRefusal($req, $head, $E);
    }

    /**
     * G1-3 (clarify §2): suggested_action po REJECT_CANDIDATE, gdy w E nie zostaje
     * żaden kandydat PROPOSED, a głowa nie ma Dc (CODE ACTIVE) ani R (REOPEN pending)
     * -> REQUEST_SUPPLIER_DATA. Przy ≥1 PROPOSED (ACCEPT_CANDIDATE) albo Dc/R -> null
     * (ten helper nie liczy pozostałych ścieżek). Reguła należy do transakcji S6.
     *
     * @param array<int, array<string, mixed>>  $candidatesOfEAfterReject kandydaci E po odrzuceniu
     * @param array<int, array<string, mixed>>  $decisions
     */
    public static function rejectSuggestedAction(array $candidatesOfEAfterReject, array $decisions, ?int $lastEvaluationId): ?string
    {
        if (IdentityPredicates::codeActive($decisions) !== null) {
            return null;
        }
        if (IdentityPredicates::reopenPending($decisions, $lastEvaluationId) !== null) {
            return null;
        }
        foreach ($candidatesOfEAfterReject as $c) {
            if (($c['status'] ?? null) === 'PROPOSED') {
                return null;
            }
        }

        return self::SUGGESTED_REQUEST_SUPPLIER_DATA;
    }

    /**
     * Wspólna bramka poprzedzająca KAŻDĄ akcję operatora (v4.2.2 §3 (ii) prefiks):
     * STALE_DECISION -> NO_EVALUATION -> WITHDRAWN.
     *
     * @param array<string, mixed>       $req
     * @param array<string, mixed>       $head
     * @param array<string, mixed>|null  $E
     */
    private static function preconditionRefusal(array $req, array $head, ?array $E): ?string
    {
        if (self::isStale($req, $head)) {
            return self::REFUSE_STALE_DECISION;
        }
        if (($head['last_evaluation_id'] ?? null) === null) {
            return self::REFUSE_NO_EVALUATION;
        }
        if ($E !== null && ($E['result_status'] ?? null) === 'WITHDRAWN') {
            return self::REFUSE_WITHDRAWN;
        }

        return null;
    }

    /**
     * STALE_DECISION (v1 §6.3, v4.1 §5): decided_on_{revision,fingerprint,rules}
     * MUSZĄ równać się głowie. Pola nieobecne w żądaniu są pomijane (S6 dostarcza
     * komplet; testy skupione na innych bramkach mogą je pominąć).
     *
     * @param array<string, mixed> $req
     * @param array<string, mixed> $head
     */
    private static function isStale(array $req, array $head): bool
    {
        $pairs = [
            ['decided_on_revision', 'revision'],
            ['decided_on_fingerprint', 'identity_fingerprint'],
            ['decided_on_rules', 'rules_version'],
        ];
        foreach ($pairs as [$reqKey, $headKey]) {
            if (array_key_exists($reqKey, $req) && ($req[$reqKey] ?? null) !== ($head[$headKey] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * ACCEPT dozwolony po statusie: PROPOSED, albo SELECTED-potwierdzenie
     * (c = E.selected_candidate_id AND głowa ACCEPTED-auto — operator potwierdza
     * pick automatu, v4.2 §3.3).
     *
     * @param array<string, mixed>       $c
     * @param array<string, mixed>|null  $E
     * @param array<string, mixed>       $head
     */
    private static function acceptStatusAllowed(array $c, ?array $E, array $head): bool
    {
        if (($c['status'] ?? null) === 'PROPOSED') {
            return true;
        }

        return self::isSelectedUnderAuto($c, $E, $head);
    }

    /**
     * c jest kandydatem SELECTED wskazanym przez E.selected_candidate_id przy
     * głowie ACCEPTED-auto (jedyny SELECTED „pod automatem", v4.2.1 §2 (iv)).
     *
     * @param array<string, mixed>       $c
     * @param array<string, mixed>|null  $E
     * @param array<string, mixed>       $head
     */
    private static function isSelectedUnderAuto(array $c, ?array $E, array $head): bool
    {
        return ($c['status'] ?? null) === 'SELECTED'
            && self::isAcceptedAuto($head)
            && $E !== null
            && ($E['selected_candidate_id'] ?? null) !== null
            && (int) $E['selected_candidate_id'] === (int) $c['id'];
    }

    /** @param array<string, mixed> $head */
    private static function isAcceptedAuto(array $head): bool
    {
        return ($head['verification_status'] ?? null) === 'ACCEPTED'
            && ($head['accepted_source_type'] ?? null) === 'auto';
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
}
