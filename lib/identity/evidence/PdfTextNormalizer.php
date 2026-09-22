<?php
declare(strict_types=1);

require_once __DIR__ . '/../IdentityNormalizer.php';

/**
 * Normalizacja SUROWEGO tekstu wyekstrahowanego z PDF do jednej, deterministycznej
 * postaci przeszukiwalnej — WYŁĄCZNIE przygotowanie pola do dopasowania kodu przez
 * PdfCodeMatcher. Zero DB / sieci / zegara / losowości: ten sam input -> ten sam output.
 *
 * Ta klasa NIE rozstrzyga dopasowania i NIE osłabia IdentityCandidateRules. Robi tylko
 * to, co konieczne, by ten sam kod producenta zapisany w PDF (gdzie ekstrakcja tekstu
 * łamie go na wiersze, wstawia miękkie myślniki, rozjeżdża białe znaki) miał tę samą
 * postać znakową co candidate_key (IdentityNormalizer::candidateKey):
 *
 *   1. NFKC (ta sama transliteracja co reszta warstwy; fail-closed bez ext/intl),
 *   2. usunięcie SOFT HYPHEN U+00AD (niewidzialny znacznik przenoszenia — artefakt,
 *      nie treść; jego pozostawienie rozbijałoby token),
 *   3. warianty myślnika (U+2010 U+2011 U+2013 U+2014 U+2212) -> '-' (jak candidateKey),
 *   4. upper-case (mb_strtoupper UTF-8; candidate_key też jest upper),
 *   5. zwinięcie KAŻDEGO ciągu białych znaków / separatorów Unicode do JEDNEJ spacji
 *      (IdentityNormalizer::collapseWhitespace) — dzięki temu przerwa wiersza między
 *      dwoma znakami kodu to co najwyżej pojedyncza spacja, którą matcher tolerować
 *      będzie znak-po-znaku. Bez zwinięcia matcher musiałby dopuszczać dowolnie długie
 *      przerwy = powierzchnia fałszywych trafień.
 *
 * ŚWIADOMIE NIE robi: usuwania spacji wokół separatorów (to zadanie matchera przez
 * regex znak-po-znaku), scalania tokenów, transliteracji poza NFKC, zgadywania.
 */
final class PdfTextNormalizer
{
    private const SOFT_HYPHEN = "\u{00AD}";

    /** Warianty myślnika — spójne z IdentityNormalizer::DASH_VARIANTS (frozen v1 §7.1). */
    private const DASH_VARIANTS = ["\u{2010}", "\u{2011}", "\u{2013}", "\u{2014}", "\u{2212}"];

    /**
     * Surowy tekst PDF -> pojedyncza znormalizowana linia (upper, jeden odstęp między
     * tokenami, bez soft hyphen, myślniki ujednolicone). Wejście musi być poprawnym UTF-8.
     */
    public static function normalizeForSearch(string $rawText): string
    {
        $s = IdentityNormalizer::nfkc($rawText);
        $s = str_replace(self::SOFT_HYPHEN, '', $s);
        $s = str_replace(self::DASH_VARIANTS, '-', $s);
        $s = mb_strtoupper($s, 'UTF-8');

        return IdentityNormalizer::collapseWhitespace($s);
    }
}
