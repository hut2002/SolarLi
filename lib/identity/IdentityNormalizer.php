<?php
declare(strict_types=1);

/**
 * Normalizacja kandydata: dwie formy, jedna semantyka (frozen design v1 §7.1,
 * doprecyzowanie v4.2.1 R-D).
 *
 *   display_form  : oryginał po trim + zwinięciu białych znaków; ZACHOWUJE prefiks
 *                   (TSM-, JKM, SUN-, SE), sufiks w nawiasie ((T), (N)), kropki, ukośniki.
 *   candidate_key : NFKC; upper-case; warianty myślnika (‐ ‑ – — −) -> '-';
 *                   usunięcie spacji WOKÓŁ separatorów '-', '/', '.';
 *                   NIE usuwa spacji wewnątrz (spacja = granica tokenu);
 *                   nawiasy zachowane; brak transliteracji poza NFKC.
 *
 * Skutki (R-D): key('luna2000 - 5 - e0') == key('LUNA2000–5–E0') == 'LUNA2000-5-E0';
 * key('LUNA2000 5 E0') == 'LUNA2000 5 E0' (INNY klucz). Klasa równoważności tokenów
 * (435 vs 435W) jest POZA candidate_key (N-12, NON-BLOCKING) i NIE jest tu implementowana.
 *
 * Ta sama funkcja liczy candidates.candidate_key dla pipeline'u i candidate_key(value)
 * dla bramki roli decyzji (v4.2 §4) — jedna definicja.
 */
final class IdentityNormalizer
{
    /** Warianty myślnika z v1 §7.1: U+2010 ‐, U+2011 ‑, U+2013 –, U+2014 —, U+2212 −. */
    private const DASH_VARIANTS = ["\u{2010}", "\u{2011}", "\u{2013}", "\u{2014}", "\u{2212}"];

    public static function displayForm(string $raw): string
    {
        return self::collapseWhitespace($raw);
    }

    public static function candidateKey(string $raw): string
    {
        $s = self::nfkc($raw);
        $s = self::collapseWhitespace($s);
        $s = mb_strtoupper($s, 'UTF-8');
        $s = str_replace(self::DASH_VARIANTS, '-', $s);
        // spacje WOKÓŁ separatorów '-', '/', '.' znikają; spacja wewnętrzna (bez separatora) zostaje
        $s = self::pregReplace('/[\p{Z}\s]*([-\/.])[\p{Z}\s]*/u', '$1', $s);

        return self::collapseWhitespace($s);
    }

    /** preg_replace z odmową zamiast cichego '' przy błędzie PCRE / niepoprawnym UTF-8. */
    private static function pregReplace(string $pattern, string $replacement, string $subject): string
    {
        $out = preg_replace($pattern, $replacement, $subject);
        if ($out === null) {
            throw new \RuntimeException('IdentityNormalizer: preg_replace nie powiodło się (' . preg_last_error_msg() . ') — niepoprawne UTF-8?');
        }

        return $out;
    }

    /** NFKC (jedyna dozwolona transliteracja). Wymaga ext/intl — bez niej fail-closed. */
    public static function nfkc(string $s): string
    {
        if (!class_exists(\Normalizer::class)) {
            throw new \RuntimeException('IdentityNormalizer: brak ext/intl (Normalizer) — NFKC niemożliwe, odmowa (fail-closed)');
        }
        $out = \Normalizer::normalize($s, \Normalizer::FORM_KC);
        if ($out === false) {
            throw new \RuntimeException('IdentityNormalizer: NFKC nie powiodło się (niepoprawne UTF-8?)');
        }

        return $out;
    }

    /** trim + zwinięcie każdego ciągu białych znaków / separatorów Unicode do jednej spacji. */
    public static function collapseWhitespace(string $s): string
    {
        $s = self::pregReplace('/[\p{Z}\s]+/u', ' ', $s);

        return trim($s);
    }
}
