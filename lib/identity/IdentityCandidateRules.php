<?php
declare(strict_types=1);

require_once __DIR__ . '/IdentityNormalizer.php';

/**
 * Reguły kandydata — czyste funkcje precyzji (frozen design v1 §7.3 twarde
 * odrzucenia, I5 tokenowo v3 §6.3, v2 §7.4 description cap, v2 §7.5 tautologia
 * PDF). ZERO DB, ZERO sieci, ZERO rejestru — klasyfikacja po candidate_key
 * i po zbiorze kandydatów oceny.
 *
 * Zakres G1-b (świadomie WĘŻSZY niż całe §7.3):
 *   - twarde odrzucenia liczone WYŁĄCZNIE z candidate_key (bez rejestru marek,
 *     bez adaptera dostawcy): CONTAINS_QTY (I5), DEFAULT_PLACEHOLDER, EAN,
 *     TIMESTAMP_SUFFIX, NORM_DESIGNATION (normy DIN/ISO/EN/IEC), SIZE_ONLY
 *     (rozmiary metryczne z przykładów frozen).
 *   - description cap (§7.4) i tautologia PDF (§7.5) jako CZYSTA klasyfikacja
 *     „czy kandydat może być AUTO", bez uruchamiania AutoAcceptPolicy.
 *
 * POZA G1-b (DEFERRED, wymaga rejestru/adaptera/ekstraktora — NIE zgadujemy):
 *   - DISTRIBUTOR_PREFIX_SUFFIX, SUPPLIER_SKU, kody importera „bez definicji
 *     marki" (§7.3): rozstrzygane dopiero w Matcher / brand resolution (S3 dalej).
 *   - kody kabli harmonizowanych (`H1Z2Z2-K`, `H0xV-K`): design podaje przykłady,
 *     nie zamrożoną gramatykę — bez frozen reguły NIE implementujemy (fail-closed
 *     przez brak reguły, nie przez zgadnięty wzorzec).
 *   - MATCH_* (§7.3 macierz dopasowania) = osobny Matcher.
 */
final class IdentityCandidateRules
{
    /** rejection_reason (plan v1 §3.3): podzbiór DECYDOWALNY bez rejestru w G1-b. */
    public const REJ_CONTAINS_QTY = 'CONTAINS_QTY';
    public const REJ_DEFAULT_PLACEHOLDER = 'DEFAULT_PLACEHOLDER';
    public const REJ_EAN = 'EAN';
    public const REJ_TIMESTAMP_SUFFIX = 'TIMESTAMP_SUFFIX';
    public const REJ_NORM_DESIGNATION = 'NORM_DESIGNATION';
    public const REJ_SIZE_ONLY = 'SIZE_ONLY';
    public const REJ_DESCRIPTION_ONLY_CAP = 'DESCRIPTION_ONLY_CAP';

    /** Źródła traktowane jak „mocna nazwa" produktu (§7.4/§7.5 korelacja). */
    public const STRONG_NAME_SOURCES = ['local_name', 'local_sku', 'name_token'];

    /**
     * I5 tokenowo (v3 §6.3): wzorce ilości jako OSOBNE tokeny na candidate_key
     * (NFKC+upper; separator '-' NIE jest granicą tokenu ilości — kody
     * producentów używają '-'). Granica = początek/koniec albo [spacja , ; ( ) /].
     */
    private const QTY_PATTERNS = [
        '/(^|[\s,;()\/])x\d{1,4}($|[\s,;()\/])/iu',
        '/(^|[\s,;()\/])\d{1,4}x($|[\s,;()\/])/iu',
        '/\b\d{1,4}\s?szt\b/iu',
        '/\bpack\b/iu',
    ];

    /**
     * Twarde odrzucenie kandydata liczone z samego candidate_key (§7.3, podzbiór
     * G1-b). Zwraca rejection_reason albo null (kandydat przechodzi dalej).
     * Wejście = candidate_key JUŻ znormalizowany (IdentityNormalizer::candidateKey).
     * Kolejność ma znaczenie tylko dla ETYKIETY (każdy trafiony wzorzec = odrzucenie);
     * kandydat z ilością dostaje CONTAINS_QTY (spójnie z T-N4).
     */
    public static function hardRejection(string $candidateKey): ?string
    {
        if ($candidateKey === 'SOLARLI-DEFAULT') {
            return self::REJ_DEFAULT_PLACEHOLDER;
        }
        if (self::containsQuantityToken($candidateKey)) {
            return self::REJ_CONTAINS_QTY;
        }
        // goły EAN: 8 / 13 / 14 cyfr, nic więcej
        if (preg_match('/^(\d{8}|\d{13}|\d{14})$/', $candidateKey) === 1) {
            return self::REJ_EAN;
        }
        // sku z sufiksem timestampu _\d{14}
        if (preg_match('/_\d{14}$/', $candidateKey) === 1) {
            return self::REJ_TIMESTAMP_SUFFIX;
        }
        // norma: DIN|ISO|EN|IEC + numer (frozen §7.3)
        if (preg_match('/^(DIN|ISO|EN|IEC)\s?\d+/u', $candidateKey) === 1) {
            return self::REJ_NORM_DESIGNATION;
        }
        // same rozmiary metryczne (przykłady frozen: M8, M10x25)
        if (preg_match('/^M\d{1,2}(X\d{1,3})?$/', $candidateKey) === 1) {
            return self::REJ_SIZE_ONLY;
        }

        return null;
    }

    /**
     * I5 tokenowo (v3 §6.3): czy candidate_key zawiera token ilości.
     * Wejście = candidate_key znormalizowany. Używane przez hardRejection
     * i przez acceptedCodeValid (jedna reguła, dwa miejsca).
     */
    public static function containsQuantityToken(string $candidateKey): bool
    {
        foreach (self::QTY_PATTERNS as $pattern) {
            $m = preg_match($pattern, $candidateKey);
            if ($m === false) {
                throw new \RuntimeException('IdentityCandidateRules: preg_match nie powiodło się (' . preg_last_error_msg() . ') — niepoprawne UTF-8?');
            }
            if ($m === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * I5 / P5 (v1 §7.3): walidator accepted_code przed zapisem — kod NIE może
     * nieść tokenu ilości. Wejście = surowa wartość kodu (normalizowana tutaj,
     * TĄ SAMĄ funkcją co pipeline). true = kod dozwolony.
     */
    public static function acceptedCodeValid(string $code): bool
    {
        return !self::containsQuantityToken(IdentityNormalizer::candidateKey($code));
    }

    /**
     * §7.4 description cap (v2, D8): kandydat wyłącznie z opisu nie może być AUTO,
     * chyba że ten sam candidate_key występuje też jako kandydat z mocnej nazwy
     * (local_name / local_sku / name_token). Zwraca REJ_DESCRIPTION_ONLY_CAP,
     * gdy zablokowany, albo null. Nie ma wpływu na kandydatów z innych źródeł.
     *
     * @param array<string, mixed>              $candidate     wiersz kandydata (candidate_source, candidate_key)
     * @param array<int, array<string, mixed>>  $candidatesOfE kandydaci tej samej oceny E
     */
    public static function descriptionCap(array $candidate, array $candidatesOfE): ?string
    {
        if (($candidate['candidate_source'] ?? null) !== 'description') {
            return null;
        }
        if (self::hasStrongNameKey($candidatesOfE, (string) $candidate['candidate_key'])) {
            return null;
        }

        return self::REJ_DESCRIPTION_ONLY_CAP;
    }

    /**
     * §7.5 tautologia PDF (v2): kandydat `attachment_pdf` NIE może być AUTO
     * wyłącznie przez MATCH_EXACT z tym samym dokumentem. Warunek AUTO:
     * variant_match_basis z pól produktu (power_w/capacity/cross_section) ALBO
     * ten sam candidate_key z mocnej nazwy (local_name / name_token).
     * Zwraca true, gdy kandydat MUSI zostać ograniczony do REVIEW (capped),
     * false, gdy tautologia nie dotyczy albo warunek AUTO spełniony.
     *
     * @param array<string, mixed>              $candidate     wiersz kandydata (candidate_source, candidate_key, variant_match_basis?)
     * @param array<int, array<string, mixed>>  $candidatesOfE kandydaci tej samej oceny E
     */
    public static function pdfTautologyCapped(array $candidate, array $candidatesOfE): bool
    {
        if (($candidate['candidate_source'] ?? null) !== 'attachment_pdf') {
            return false;
        }
        $basis = $candidate['variant_match_basis'] ?? null;
        if ($basis !== null && $basis !== '') {
            return false;
        }

        return !self::hasStrongNameKey($candidatesOfE, (string) $candidate['candidate_key'], ['local_name', 'name_token']);
    }

    /**
     * EXISTS kandydat o tym samym candidate_key z „mocnej nazwy". Domyślnie
     * cały zbiór STRONG_NAME_SOURCES (§7.4); dla §7.5 zawężony do
     * local_name / name_token.
     *
     * @param array<int, array<string, mixed>> $candidatesOfE
     * @param array<int, string>|null          $sources
     */
    private static function hasStrongNameKey(array $candidatesOfE, string $candidateKey, ?array $sources = null): bool
    {
        $sources ??= self::STRONG_NAME_SOURCES;
        foreach ($candidatesOfE as $c) {
            if (($c['candidate_key'] ?? null) === $candidateKey
                && in_array($c['candidate_source'] ?? null, $sources, true)
            ) {
                return true;
            }
        }

        return false;
    }
}
