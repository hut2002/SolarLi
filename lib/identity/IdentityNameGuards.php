<?php
declare(strict_types=1);

/**
 * Strażnicy nazwy produktu dla fallbacku MPN — PURE, bez DB / sieci. Nie odrzucają kandydatów w schemacie
 * (rejection_reason to enum bazy), tylko mówią orkiestratorowi dry-run, czego NIE wolno uznać za dowód.
 *
 *   isKit            produkt-zestaw („zestaw", „kit", „set", „komplet"): kody w nazwie należą do KOMPONENTÓW,
 *                    nie do zestawu (dry-run 2026-09-22: `T-1` = turbina w „Zestaw Deye 10HP, ..."). Czy zestaw
 *                    ma własny MPN, czy NO_MPN, to decyzja biznesowa -> BUSINESS_DECISION_REQUIRED.
 *   partialSpacedCodes  klucze name_token poprzedzone w nazwie tokenem 1-3 wielkich liter (końcówka kodu ze spacją);
 *                    poza skrótami rodzaju prądu/napięcia (AC, DC, HV, LV, PV); oraz klucze, po których w nazwie stoi
 *                    modyfikator wariantu (`SE-F5 Pro-C`: kod ucięty z prawej).
 *   compatReferenced klucze kandydatów name_token stojące w nazwie PO znaczniku kompatybilności („do", „dla",
 *                    „for", „pasuje do", „kompatybilny", „współpracuje") — opisują urządzenie docelowe, nie ten
 *                    produkt (np. „przewody do połączenia falownika KAC50 z akumulatorem BCM100").
 *
 * Strażnicy wpływają na to, co może zostać FOUND, więc przed pierwszym ZAPISEM automatycznego evidence należą do
 * zakresu wersji reguł (propozycja: człon pdfnorm-v2 — decyzja operatora, docs/06 pozycja 1).
 */
final class IdentityNameGuards
{
    /**
     * Słowo zestawu jako samodzielne słowo (nie część kodu `SET-10K` / `Solar-Kit`, nie „Zestawienie"; review R4).
     * „komplet" tylko jako rzeczownik — przymiotnik „kompletna klema" to pojedynczy element (closure run 2026-09-23).
     */
    private const KIT = '/(?<![\p{L}\p{N}-])(zestaw|zestawy|zestawu|zestawem|zestawie|zestawów|kit|set|komplet|kompletu|kompletem|komplety)(?![\p{L}\p{N}-])/iu';

    /** Skróty 1-3 liter, które NIE są prefiksem kodu (rodzaj prądu / napięcia / technologii) — review R4. */
    private const NON_CODE_PREFIX = ['AC', 'DC', 'HV', 'LV', 'PV'];

    /**
     * Modyfikator wariantu po spacji, który jest częścią kodu (`Pro`, `Pro-C`, `Plus`, `Max`...). `G2`/`V2` celowo NIE.
     * Globalny, nie per producent: słowo serii po pełnym kodzie (`GW10K-ET Plus`, `... max 15kW`) też czyni kod PARTIAL —
     * kierunek fail-closed (REVIEW zamiast FOUND); LIVE 322024 (2026-09-23): poza SE-F5 / SE-G5.1 dotyczy tylko zestawów
     * GoodWe (poza dry-run) i MUST `PH11-3648 PRO` (review kodu NB3).
     */
    private const VARIANT_SUFFIX = '(pro|plus|max|lite|ultra|mini)(-[a-z0-9]{1,3})?';

    private const COMPAT = '/(?<![\p{L}\p{N}])(do|dla|for|pasuj\p{L}*|kompatybil\p{L}*|compatible|współprac\p{L}*|wspolprac\p{L}*)(?![\p{L}\p{N}])/iu';

    /**
     * Klucze kandydatów name_token, które w nazwie stoją ZARAZ po samodzielnym tokenie 1-3 wielkich liter ASCII
     * (np. `LX D5.0-10`, `SUN 2000-40KTL-M3`): tokenizer tnie nazwę po spacji, więc kandydat może być KOŃCÓWKĄ
     * kodu ze spacją, a nie pełnym kodem (dry-run producentów 2026-09-23: `D5.0-10` zamiast `LX D5.0-10`).
     *
     * @param array<int, array<string, mixed>> $candidates
     * @return array<int, string>
     */
    public static function partialSpacedCodes(string $productName, array $candidates): array
    {
        $out = [];
        foreach ($candidates as $c) {
            if (($c['candidate_source'] ?? null) !== 'name_token') {
                continue;
            }
            $raw = (string) ($c['raw_value'] ?? '');
            if ($raw === '') {
                continue;
            }
            $q = preg_quote($raw, '/');
            if (preg_match('/(?<![\p{L}\p{N}])([A-Z]{1,3})\s+' . $q . '(?![\p{L}\p{N}])/u', $productName, $m) === 1
                && !in_array($m[1], self::NON_CODE_PREFIX, true)) {
                $out[(string) $c['candidate_key']] = true;
            }
            // Symetrycznie z prawej: modyfikator wariantu po spacji (`SE-F5 Pro-C`, `SE-G5.1 PRO-B`) = kod ucięty
            // (closure run 2026-09-23: `SE-F5` / `SE-G5.1` to INNE warianty niż `… Pro-C` / `… Pro-B`).
            if (preg_match('/(?<![\p{L}\p{N}])' . $q . '\s+' . self::VARIANT_SUFFIX . '(?![\p{L}\p{N}])/iu', $productName) === 1) {
                $out[(string) $c['candidate_key']] = true;
            }
        }

        return array_keys($out);
    }

    public static function isKit(string $productName): bool
    {
        return preg_match(self::KIT, $productName) === 1;
    }

    /**
     * @param array<int, array<string, mixed>> $candidates wynik IdentityCandidateExtractor::extract
     * @return array<int, string> candidate_key kandydatów name_token występujących po znaczniku kompatybilności
     */
    public static function compatReferenced(string $productName, array $candidates): array
    {
        if (preg_match(self::COMPAT, $productName, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }
        $after = substr($productName, $m[0][1] + strlen($m[0][0]));
        $out = [];
        foreach ($candidates as $c) {
            if (($c['candidate_source'] ?? null) !== 'name_token') {
                continue;
            }
            $raw = (string) ($c['raw_value'] ?? '');
            if ($raw !== '' && mb_stripos($after, $raw, 0, 'UTF-8') !== false) {
                $out[(string) $c['candidate_key']] = true;
            }
        }

        return array_keys($out);
    }
}
