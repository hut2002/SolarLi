<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityInvariantException.php';

/**
 * JEDYNE miejsce mapowania klasy kolejki operatora (wynik klasyfikacji profilu) na ISTNIEJĄCE pola oceny
 * (product_identity_evaluations.reason_code / suggested_action, varchar(40)) — bez nowego enumu, tabeli
 * ani statusu. Klasy są GENERYCZNE (nie znają dostawcy, kategorii ani branży); regułę, która produkt
 * trafia do której klasy, dostarcza profil (IdentityProfile::classify).
 *
 * Mapowanie (ustalone decyzją operatora, run B+C):
 *   VERIFIED_MANUFACTURER_MPN   -> ACCEPT_CANDIDATE     (evidence FOUND/FOR/MATCH_EXACT; decyzję podejmuje operator —
 *                                                        ZERO AutoAccept; result_status zostaje REVIEW)
 *   OPERATOR_SET_CODE           -> SET_OWN_CODE         (decyzja SET_CODE z is_own_code=1; automat NIE generuje kodu)
 *   NO_MPN_CANDIDATE            -> CONFIRM_NO_MPN       (decyzja MARK_NO_MPN; automat NIE ustawia NO_MPN)
 *   BUSINESS_DECISION_REQUIRED  -> DECIDE_BUNDLE        (po decyzji biznesowej: SET_CODE albo MARK_NO_MPN)
 *   REVIEW                      -> REVIEW_MPN | VERIFY_MANUFACTURER
 *   UNKNOWN                     -> REVIEW_MPN
 * reason_code = klasa (<= 40 znaków) — kolejka grupuje po reason_code.
 */
final class IdentityQueueClass
{
    public const VERIFIED = 'VERIFIED_MANUFACTURER_MPN';
    public const OPERATOR_SET_CODE = 'OPERATOR_SET_CODE';
    public const NO_MPN_CANDIDATE = 'NO_MPN_CANDIDATE';
    public const BUSINESS = 'BUSINESS_DECISION_REQUIRED';
    public const REVIEW = 'REVIEW';
    public const UNKNOWN = 'UNKNOWN';
    public const CLASSES = [self::VERIFIED, self::OPERATOR_SET_CODE, self::NO_MPN_CANDIDATE, self::BUSINESS, self::REVIEW, self::UNKNOWN];

    public const ACCEPT_CANDIDATE = 'ACCEPT_CANDIDATE';
    public const REQUEST_SUPPLIER_DATA = 'REQUEST_SUPPLIER_DATA';
    public const SET_OWN_CODE = 'SET_OWN_CODE';
    public const CONFIRM_NO_MPN = 'CONFIRM_NO_MPN';
    public const DECIDE_BUNDLE = 'DECIDE_BUNDLE';
    public const REVIEW_MPN = 'REVIEW_MPN';
    public const VERIFY_MANUFACTURER = 'VERIFY_MANUFACTURER';

    /** Dozwolone evaluation.suggested_action publikowane przez pipeline (zamknięta lista; publisher waliduje). */
    public const SUGGESTED_ACTIONS = [self::ACCEPT_CANDIDATE, self::REQUEST_SUPPLIER_DATA, self::SET_OWN_CODE, self::CONFIRM_NO_MPN,
        self::DECIDE_BUNDLE, self::REVIEW_MPN, self::VERIFY_MANUFACTURER];

    /** Klasa -> dozwolone sugerowane akcje (pierwsza = domyślna, gdy profil nie podał akcji). */
    private const ALLOWED = [
        self::VERIFIED => [self::ACCEPT_CANDIDATE],
        self::OPERATOR_SET_CODE => [self::SET_OWN_CODE],
        self::NO_MPN_CANDIDATE => [self::CONFIRM_NO_MPN],
        self::BUSINESS => [self::DECIDE_BUNDLE],
        self::REVIEW => [self::REVIEW_MPN, self::VERIFY_MANUFACTURER],
        self::UNKNOWN => [self::REVIEW_MPN],
    ];

    /**
     * Decyzje operatora (akcje SqlIdentityDecisionWriter), którymi zamyka się pozycję z daną sugestią.
     * Bundle nie ma własnej akcji DB: SET_CODE albo MARK_NO_MPN. Pełna lista akcji: IdentityDecisionPlan::ACTIONS.
     */
    public const DECISIONS_FOR = [
        self::ACCEPT_CANDIDATE => ['ACCEPT_CANDIDATE'],
        self::SET_OWN_CODE => ['SET_CODE'],
        self::CONFIRM_NO_MPN => ['MARK_NO_MPN'],
        self::DECIDE_BUNDLE => ['SET_CODE', 'MARK_NO_MPN'],
        self::REVIEW_MPN => ['ACCEPT_CANDIDATE', 'SET_CODE', 'MARK_NO_MPN', 'REJECT_CANDIDATE'],
        self::VERIFY_MANUFACTURER => ['ACCEPT_CANDIDATE', 'SET_CODE', 'MARK_NO_MPN', 'REJECT_CANDIDATE'],
        self::REQUEST_SUPPLIER_DATA => ['SET_CODE', 'MARK_NO_MPN', 'REOPEN'],
    ];

    /**
     * Klasa + akcja profilu -> pola oceny. Niespójność (nieznana klasa, akcja spoza dozwolonych dla klasy) = błąd
     * profilu (fail-closed), nie ciche przemapowanie.
     *
     * @return array{reason_code: string, suggested_action: string}
     */
    public static function toEvaluation(string $class, ?string $action): array
    {
        if (!isset(self::ALLOWED[$class])) {
            throw new IdentityInvariantException("IdentityQueueClass: nieznana klasa '{$class}'");
        }
        $allowed = self::ALLOWED[$class];
        $suggested = $action ?? $allowed[0];
        if (!in_array($suggested, $allowed, true)) {
            throw new IdentityInvariantException("IdentityQueueClass: akcja '{$suggested}' niedozwolona dla klasy '{$class}'");
        }

        return ['reason_code' => $class, 'suggested_action' => $suggested];
    }
}
