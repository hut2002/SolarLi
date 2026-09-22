<?php
declare(strict_types=1);

/**
 * Sklejanie komórek tabel PDF złamanych na DWIE linie (pdfnorm-v2) — PURE, bez DB / sieci / zegara.
 *
 * Problem (dry-run producentów 2026-09-23, datasheety Deye): kolumna „Model" ma kod złamany w komórce,
 * np. `SUN-12K-SG05` / `LP3-EU-SM2`. Zwykły pdftotext czyta tabelę wierszami, więc pełny kod
 * `SUN-12K-SG05LP3-EU-SM2` nie występuje w tekście nigdzie. Tryb `pdftotext -layout` zachowuje kolumny:
 *
 *   Model   SUN-3K-SG05 SUN-4K-SG05 ... SUN-12K-SG05
 *           LP3-EU-SM2  LP3-EU-SM2  ... LP3-EU-SM2
 *
 * Reguła (konserwatywna, fail-closed = brak sklejenia):
 *   - linia B (następna niepusta po A) składa się WYŁĄCZNIE z fragmentów kontynuacji kodu (CONTINUATION:
 *     jak FRAGMENT, ale może zaczynać się od '-', np. `-EU-BM4`), >= 1 token;
 *   - ostatnie count(B) tokenów linii A (ogon) to też fragmenty kodu; pierwsza kolumna wyrównana (±2 znaki),
 *     token A przed ogonem kończy się przed B; parowanie po kolei (1:1);
 *   - wynik = A_i . B_i (konkatenacja bez separatora — złamanie jest wewnątrz komórki), tylko gdy zawiera
 *     literę i cyfrę. Nic nie jest usuwane z tekstu: sklejenia są DOPISYWANE jako dodatkowe linie.
 * Sklejenie nie tworzy dowodu samo z siebie: matcher dalej wymaga PEŁNEGO klucza kandydata z nazwy produktu,
 * granic, kontekstu i reguły rodziny.
 */
final class PdfTableCellJoiner
{
    /** Fragment kodu: zaczyna się alfanumerykiem, dalej alfanumeryki i . / ( ) + - _ */
    private const FRAGMENT = '/^[A-Za-z0-9][A-Za-z0-9.\/()+_-]*\z/';

    /**
     * Fragment KONTYNUACJI (linia B): zaczyna się LITERĄ albo '-' + literą (`LP3-EU-SM2`, `-EU-BM4`), zawiera CYFRĘ
     * i MYŚLNIK. Wiersze specyfikacji pod „Model" (`25`, `IP65`, `L-N-PE`, zakresy `150-850V`, `-25-60C`) nie są
     * kontynuacją — review R1 2026-09-23: `SUN-5K-SG04LP3-EU` + `25` dawało fałszywy „kod", a reguła rodziny
     * odrzucała wtedy prawdziwy kod z wiersza Model.
     */
    private const CONTINUATION = '/^(?=[^-]*-|-)(?=.*[0-9])-?[A-Za-z][A-Za-z0-9.\/()+_-]*\z/';

    /** Tolerancja wyrównania pierwszej kolumny (znaki). */
    private const ALIGN = 2;

    /** Limit sklejeń na dokument (twardy sufit wyjścia). */
    public const MAX_JOINED = 2000;

    /**
     * @return array<int, string> unikalne sklejenia w kolejności wystąpienia
     */
    public static function joinedTokens(string $layoutText): array
    {
        $lines = preg_split('/\R/u', $layoutText);
        if ($lines === false) {
            return [];
        }
        $out = [];
        $prev = null;
        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }
            $cur = self::tokens($line);
            if ($prev !== null) {
                foreach (self::pair($prev, $cur) as $j) {
                    $out[$j] = true;
                    if (count($out) >= self::MAX_JOINED) {
                        return array_keys($out);
                    }
                }
            }
            $prev = $cur;
        }

        return array_keys($out);
    }

    /**
     * Tokeny linii z pozycjami kolumn (w znakach, nie bajtach).
     *
     * @return array<int, array{t: string, s: int, e: int}>
     */
    private static function tokens(string $line): array
    {
        $res = [];
        if (preg_match_all('/\S+/u', $line, $m, PREG_OFFSET_CAPTURE) === false) {
            return [];
        }
        // Offsety znakowe liczone PRZYROSTOWO (od końca poprzedniego tokenu), nie substr od 0 dla każdego tokenu —
        // wrogi PDF z jedną wielomegabajtową linią nie może dać O(n²) (review security NB-7).
        $prevByte = 0;
        $prevChar = 0;
        foreach ($m[0] as [$tok, $byteOff]) {
            $s = $prevChar + mb_strlen(substr($line, $prevByte, (int) $byteOff - $prevByte), 'UTF-8');
            $len = mb_strlen($tok, 'UTF-8');
            $res[] = ['t' => $tok, 's' => $s, 'e' => $s + $len - 1];
            $prevByte = (int) $byteOff + strlen($tok);
            $prevChar = $s + $len;
        }

        return $res;
    }

    /**
     * @param array<int, array{t: string, s: int, e: int}> $a
     * @param array<int, array{t: string, s: int, e: int}> $b
     * @return array<int, string>
     */
    private static function pair(array $a, array $b): array
    {
        if ($b === [] || $a === []) {
            return [];
        }
        foreach ($b as $tb) {
            if (preg_match(self::CONTINUATION, $tb['t']) !== 1) {
                return []; // linia B musi być WYŁĄCZNIE fragmentami kodu
            }
        }
        // Ogon linii A = ostatnie count(B) tokenów, wszystkie fragmentami kodu. pdftotext -layout „ściska"
        // krótsze komórki linii B (dryf kolumn), więc parujemy PO KOLEI, a strukturę pilnują: wyrównanie
        // pierwszej kolumny (±ALIGN), B mieści się pod ogonem A, token A przed ogonem kończy się przed B.
        $n = count($b);
        if (count($a) < $n) {
            return [];
        }
        $tail = array_slice($a, count($a) - $n);
        foreach ($tail as $ta) {
            if (preg_match(self::FRAGMENT, $ta['t']) !== 1) {
                return [];
            }
        }
        // Bez warunku prawej krawędzi: -layout przesuwa krótsze komórki raz w lewo (Deye SM2), raz w prawo
        // (Deye BM4: ostatnia kontynuacja 134-140 pod nagłówkiem 117-131) — liczy się liczność i pierwsza kolumna.
        if (abs($b[0]['s'] - $tail[0]['s']) > self::ALIGN) {
            return [];
        }
        $before = count($a) - $n - 1;
        if ($before >= 0 && $a[$before]['e'] >= $b[0]['s']) {
            return [];
        }
        $joined = [];
        foreach ($b as $i => $tb) {
            $j = $tail[$i]['t'] . $tb['t'];
            // Tylko sklejenia w kształcie kodu: litera + cyfra i BEZ małych liter. Kody modeli w datasheetach są
            // wersalikami; sklejenia z prozą (`6Support`, `…/LAN(optional)`) nie są dopisywane, bo trafiałyby
            // w okno kontekstu sąsiednich kodów (dry-run 2026-09-23: „optional" -> fałszywe REFUSE akcesorium).
            if (preg_match('/\p{Lu}|\p{N}/u', $j) === 1 && preg_match('/[A-Z]/', $j) === 1 && preg_match('/\p{N}/u', $j) === 1
                && preg_match('/\p{Ll}/u', $j) !== 1) {
                $joined[] = $j;
            }
        }

        return $joined;
    }
}
