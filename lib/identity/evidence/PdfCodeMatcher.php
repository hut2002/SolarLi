<?php
declare(strict_types=1);

require_once __DIR__ . '/PdfTextNormalizer.php';
require_once __DIR__ . '/../IdentityNormalizer.php';
require_once __DIR__ . '/../IdentityCandidateRules.php';

/**
 * Deterministyczne, FAIL-CLOSED dopasowanie kodu producenta (kandydata) do tekstu
 * dokumentu (PDF). Czysta funkcja: zero DB / sieci / zegara / losowości.
 *
 * KONTRAKT (świadomie WĄSKI — pełna macierz §7.3 MATCH_FAMILY/BASE_ONLY/SUFFIX_DIFF
 * NIE jest zamrożona w canonical docs, więc jej NIE zgadujemy; patrz GAP w raporcie):
 * matcher rozstrzyga wyłącznie trzy wyniki —
 *   MATCH_EXACT : PEŁNY candidate_key występuje w dokumencie jako OGRANICZONY (bounded)
 *                 ciąg — dokładny kod i dokładny wariant, po bezpiecznej normalizacji
 *                 łamań wiersza / miękkich myślników / rozjazdu białych znaków,
 *                 ORAZ co najmniej jedno wystąpienie NIE jest w kontekście
 *                 akcesorium / kompatybilności.
 *   NO_MATCH    : pełny kod nie występuje jako ograniczony ciąg (albo tylko jako
 *                 fragment dłuższego kodu — inny wariant).
 *   REFUSE      : kandydat jest twardo odrzucony przez IdentityCandidateRules
 *                 (CONTAINS_QTY / EAN / TIMESTAMP / norma / rozmiar / placeholder),
 *                 jest zbyt słaby, albo WYŁĄCZNIE w kontekście akcesorium/kompatybilności.
 *
 * „exact code + exact variant + provenance": matcher daje wyłącznie exact code + exact
 * variant. Provenance (URL, hash, oficjalność, tier) dokłada PdfEvidenceBuilder, a
 * akceptacja pozostaje decyzją bramkowaną (SqlIdentityDecisionWriter) — matcher NIGDY
 * nie akceptuje i NIGDY nie osłabia reguł kandydata.
 *
 * ANTY-TAUTOLOGIA: „kod pojawia się gdzieś w PDF => zaakceptowany" jest tu niemożliwe —
 * (a) wymagamy PEŁNEGO, ograniczonego wariantu (nie prefiksu/rodziny),
 * (b) kontekst akcesorium/kompatybilności degraduje do REFUSE,
 * (c) §7.5 (IdentityCandidateRules::pdfTautologyCapped) i tak zamyka AUTO dla kandydata
 *     attachment_pdf bez variant_match_basis z pól produktu — to warstwa oceny, nie matcher.
 *
 * CZEGO MATCHER NIE DOWODZI (jawnie, review R1/N1): że kandydat jest KODEM PRODUCENTA, ani że
 * dokument DOTYCZY tego produktu. Token nazwy w rodzaju IP65 / 6MM2 / GEN2 (4 znaki alfanumeryczne) przechodzi
 * isMatchableKey i da MATCH_EXACT w dowolnym dokumencie, który go zawiera — jakość kandydata
 * należy do ekstraktora / IdentityCandidateRules, wiązanie dokumentu z produktem do źródła
 * (PdfEvidenceSource). Markery akcesorium to heurystyka o oknie CONTEXT_WINDOW: długa lista
 * kompatybilności może wynieść kod poza okno (=> MATCH_EXACT), a słowa „wymagania" /
 * „przeznaczony" w zwykłym datasheecie dają REFUSE (kierunek fail-closed). Dlatego wynik
 * matchera NIGDY nie jest sam w sobie „eligible" ani „exact variant" — patrz PdfEvidenceBuilder
 * (variant_match_basis = NULL) i IdentityBatchRunner (brak outcome ELIGIBLE_*).
 */
final class PdfCodeMatcher
{
    public const MATCH_EXACT = 'MATCH_EXACT';
    public const NO_MATCH = 'NO_MATCH';
    public const REFUSE = 'REFUSE';

    public const REFUSE_HARD_REJECTED = 'HARD_REJECTED';
    public const REFUSE_WEAK_CANDIDATE = 'WEAK_CANDIDATE';
    public const REFUSE_ACCESSORY_CONTEXT_ONLY = 'ACCESSORY_CONTEXT_ONLY';
    public const REFUSE_FAMILY_DESIGNATOR = 'FAMILY_DESIGNATOR';

    /** Okno kontekstu (znaki znormalizowanego tekstu) wokół wystąpienia. */
    private const CONTEXT_WINDOW = 120;

    /** Maks. długość extracted_string (kolumna varchar(255)). */
    private const EXTRACTED_MAX = 255;

    /** Minimalna liczba znaków alfanumerycznych klucza dopasowywalnego (isMatchableKey). */
    public const MIN_ALNUM = 4;

    /** Klucz będący samym wymiarem: liczby rozdzielone X / × / * (2-4 człony), opcjonalnie jednostka długości. */
    private const DIMENSION = '/^\d+([.,]\d+)?(\s?[X×*]\s?\d+([.,]\d+)?){1,3}\s?(MM|CM|M)?\z/u';

    /**
     * Markery kontekstu „akcesorium / kompatybilność / wymaganie" (PL + EN, na tekście UPPER).
     * Obecność WYŁĄCZNIE takiego kontekstu wokół WSZYSTKICH wystąpień => REFUSE (nie nasz produkt).
     */
    private const ACCESSORY_MARKERS = [
        'KOMPATYBIL', 'COMPATIBLE', 'COMPATIBILIT', 'AKCESORI', 'ACCESSOR', 'OPCJONALN', 'OPTIONAL',
        'WYMAGA', 'REQUIRES', 'REQUIRED WITH', 'ZGODNY Z', 'ZGODNE Z', 'ZGODNA Z', 'PASUJE DO',
        'DEDYKOWAN', 'PRZEZNACZON', 'WSPÓŁPRACUJE', 'WSPOLPRACUJE', 'DO MODELI', 'FOR USE WITH',
    ];

    /**
     * @param string               $rawText   surowy tekst wyekstrahowany z PDF (UTF-8)
     * @param array<string, mixed>  $candidate wiersz kandydata (candidate_code, candidate_key, rejection_reason?)
     * @return array{match_kind: string, found: bool, refused_reason: ?string, occurrences: int,
     *               extracted_string: ?string, contexts: array<int, string>}
     */
    public static function match(string $rawText, array $candidate): array
    {
        return self::matchNormalized(PdfTextNormalizer::normalizeForSearch($rawText), $candidate);
    }

    /**
     * Jak match(), ale na tekście JUŻ znormalizowanym przez PdfTextNormalizer::normalizeForSearch
     * (batch normalizuje dokument raz i sprawdza wielu kandydatów).
     *
     * @param array<string, mixed> $candidate
     * @return array{match_kind: string, found: bool, refused_reason: ?string, occurrences: int,
     *               extracted_string: ?string, contexts: array<int, string>}
     */
    public static function matchNormalized(string $normText, array $candidate): array
    {
        $key = (string) ($candidate['candidate_key'] ?? '');

        // (1) Twarde odrzucenie kandydata = REFUSE. Nigdy nie osłabiamy IdentityCandidateRules:
        //     kandydat z rejection_reason (albo hardRejection z klucza) NIE może stać się evidence FOR.
        $rejection = $candidate['rejection_reason'] ?? IdentityCandidateRules::hardRejection($key);
        if ($rejection !== null) {
            return self::result(self::REFUSE, false, self::REFUSE_HARD_REJECTED, 0, null, []);
        }

        // (2) Kandydat zbyt słaby do bezpiecznego dopasowania tekstowego: wymagamy >= MIN_ALNUM (4) znaków
        //     alfanumerycznych, >= 1 litery i >= 1 cyfry (domenowy kształt MPN). Chroni przed trywialnymi
        //     trafieniami fragmentów ('EU', 'SM2', 'T-1', 'MC4'). Fail-closed: brak pewności => REFUSE.
        if (!self::isMatchableKey($key)) {
            return self::result(self::REFUSE, false, self::REFUSE_WEAK_CANDIDATE, 0, null, []);
        }

        // (3) Wyszukanie PEŁNEGO klucza jako ograniczonego ciągu, tolerując łamania wiersza
        //     (pojedyncza spacja między dowolnymi dwoma znakami klucza).
        $pattern = self::boundedPattern($key);
        $n = preg_match_all($pattern, $normText, $m, PREG_OFFSET_CAPTURE);
        if ($n === false) {
            throw new \RuntimeException('PdfCodeMatcher: preg_match_all nie powiodło się (' . preg_last_error_msg() . ')');
        }
        if ($n === 0) {
            return self::result(self::NO_MATCH, false, null, 0, null, []);
        }

        // (3b) OZNACZENIE RODZINY: ten sam klucz występuje w dokumencie TAKŻE jako część dłuższego kodu
        //      (np. `NEG9RC.27` w `TSM-440NEG9RC.27`, `LUNA2000` w `LUNA2000-5-E0`) => klucz nazywa serię,
        //      nie jeden wariant; samodzielne wystąpienie (tytuł serii) nie dowodzi kodu producenta.
        //      Dry-run producentów 2026-09-23. Fail-closed: REFUSE, nie MATCH_EXACT.
        //      „Dłuższy kod" = klucz sklejony BEZPOŚREDNIO z alfanumerykiem albo '-' (kontynuacja kodu). '/', '_'
        //      i '.' to separatory list / nazw plików / URL-i (`GW10K-ET-20/GW12K-ET-20`, `…/GW12K-ET-20_EN.PDF`)
        //      — nie czynią klucza serią (review R2 2026-09-23).
        $core = self::corePattern($key);
        $embedded = preg_match_all('/(?:(?<=[\p{L}\p{N}\-])' . $core . '|' . $core . '(?=[\p{L}\p{N}\-]))/u', $normText);
        if ($embedded === false) {
            throw new \RuntimeException('PdfCodeMatcher: preg_match_all nie powiodło się (' . preg_last_error_msg() . ')');
        }
        if ($embedded > 0) {
            return self::result(self::REFUSE, false, self::REFUSE_FAMILY_DESIGNATOR, $n, null, []);
        }

        // (4) Kontekst każdego wystąpienia. EXACT wymaga >= 1 wystąpienia POZA kontekstem akcesorium.
        $contexts = [];
        $cleanOccurrence = false;
        $firstExtracted = null;
        foreach ($m[0] as $hit) {
            $matchedStr = (string) $hit[0];
            $byteOffset = (int) $hit[1];
            if ($firstExtracted === null) {
                $firstExtracted = self::cap($matchedStr);
            }
            $ctx = self::contextWindow($normText, $byteOffset, strlen($matchedStr));
            $contexts[] = $ctx;
            if (!self::isAccessoryContext($ctx)) {
                $cleanOccurrence = true;
            }
        }

        if (!$cleanOccurrence) {
            return self::result(self::REFUSE, false, self::REFUSE_ACCESSORY_CONTEXT_ONLY, $n, $firstExtracted, $contexts);
        }

        return self::result(self::MATCH_EXACT, true, null, $n, $firstExtracted, $contexts);
    }

    /**
     * Czy klucz nadaje się do dopasowania tekstowego: >= MIN_ALNUM znaków alfanumerycznych (separatory
     * - / . _ = + spacja się NIE liczą), >= 1 litera i >= 1 cyfra.
     * Próg z realnego dry-run 2026-09-22 (322024): klucz `T-1` (2 alfanumeryczne) dał MATCH_EXACT w karcie
     * KOMPONENTU zestawu („Zineric Wind T-1 Turbina Wiatrowa") = fałszywy kandydat; w całej kategorii (591)
     * wszyscy kandydaci o <= 3 znakach alfanumerycznych to szum (L=4, E2+, MC4, S15, 4X3, H-70, T10, A2.1 ...).
     * Kierunek fail-safe: słaby klucz -> REFUSE WEAK_CANDIDATE -> brak FOUND -> REVIEW, nigdy utrata poprawności.
     * Klucze 4-znakowe (IP65, 6MM2, ale też SE-F5, EVO2) NIE są objęte — dry-run tego nie potwierdził (A7).
     */
    public static function isMatchableKey(string $key): bool
    {
        if (preg_match_all('/[\p{L}\p{N}]/u', $key) < self::MIN_ALNUM) {
            return false;
        }
        // Wymiar `A×B(×C)[jednostka]` to parametr, nie kod (dry-run producentów 2026-09-23: `2382×1134×30MM`
        // z nazwy panelu Jinko dał MATCH_EXACT w tabeli wymiarów oficjalnego datasheetu = fałszywy kandydat).
        if (preg_match(self::DIMENSION, $key) === 1) {
            return false;
        }
        if (preg_match('/\p{L}/u', $key) !== 1) {
            return false;
        }

        return preg_match('/\p{N}/u', $key) === 1;
    }

    /**
     * Regex dopasowujący PEŁNY klucz jako ograniczony (bounded) ciąg, z opcjonalną pojedynczą
     * spacją między KAŻDYMi dwoma znakami (łamanie wiersza / spacja wokół separatora po
     * zwinięciu białych znaków). Granice wykluczają alfanumeryki i znaki kontynuacji kodu
     * (- / . _), by NIE dopasować prefiksu dłuższego kodu (inny wariant) = fail-closed.
     */
    /** Klucz znak-po-znaku z opcjonalną pojedynczą spacją między znakami (bez granic). */
    private static function corePattern(string $key): string
    {
        $chars = preg_split('//u', $key, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) {
            throw new \RuntimeException('PdfCodeMatcher: preg_split klucza nie powiodło się');
        }
        $parts = [];
        foreach ($chars as $ch) {
            $parts[] = preg_quote($ch, '/');
        }

        return implode('[ ]?', $parts);
    }

    private static function boundedPattern(string $key): string
    {
        $core = self::corePattern($key);

        // Granice: brak alfanumeryka ani kontynuacji kodu [- / _] tuż przed i tuż za dopasowaniem,
        // by NIE dopasować prefiksu dłuższego kodu (inny wariant) = fail-closed. Kropka NIE jest tu
        // znakiem granicy-wykluczonym: kody w tej domenie używają '-' jako separatora, a '.' po kodzie
        // to interpunkcja zdania (np. "...SM2.") — jej wykluczenie gubiłoby realne trafienia w prozie.
        //
        // SYMETRIA TOLERANCJI ŁAMANIA WIERSZA (review R4): skoro wewnątrz klucza dopuszczamy jedną spację
        // (łamanie wiersza), to samo łamanie może rozdzielić klucz od RESZTY dłuższego kodu na granicy:
        //   "PRO-\nSUN-12K-..."  ->  "PRO- SUN-12K-..."   (prefiks dłuższego kodu)
        //   "...-SM2\n-G2"       ->  "...-SM2 -G2"        (sufiks = inny wariant)
        // Dlatego wykluczamy też: [alnum][- / _][spacja] tuż przed oraz [spacja][- / _][alnum] tuż za.
        // Punktor listy "- SUN-12K-..." (spacja/początek PRZED myślnikiem) i proza "SM2 - opis"
        // (spacja PO myślniku) NIE są wykluczone — wzorzec wymaga alnum bezpośrednio przy separatorze.
        return '/(?<![\p{L}\p{N}\-\/_])(?<![\p{L}\p{N}]\.)(?<![\p{L}\p{N}][\-\/_] )'
            . $core
            . '(?![\p{L}\p{N}\-\/_])(?!\.[\p{L}\p{N}])(?! [\-\/_][\p{L}\p{N}])/u';
    }

    private static function contextWindow(string $normText, int $byteOffset, int $matchByteLen): string
    {
        // Okno liczone NIEZALEŻNIE po obu stronach wystąpienia: obcięcie lewej strony przy początku
        // tekstu NIE może wydłużać prawej (wcześniej start=max(0, off-W) z len=match+2W dawało przy
        // off<W okno prawe do ~2W => REFUSE dla markera daleko za kodem na początku dokumentu).
        $start = max(0, $byteOffset - self::CONTEXT_WINDOW);
        $end = min(strlen($normText), $byteOffset + $matchByteLen + self::CONTEXT_WINDOW);
        $len = $end - $start;
        // Okno liczone w BAJTACH znormalizowanego tekstu (offsety z PREG_OFFSET_CAPTURE są bajtowe).
        // Krawędzie mogą przeciąć znak wielobajtowy; kontekst służy WYŁĄCZNIE heurystyce markerów
        // (ASCII + 'WSPÓŁPRACUJE') i nie jest utrwalany — ucięty skrajny znak nie zmienia wyniku
        // poza tym, że marker przecięty na krawędzi nie zostanie rozpoznany (kierunek: mniej REFUSE,
        // nie więcej MATCH; wciąż heurystyka, nie dowód wiązania dokumentu z produktem).
        $slice = substr($normText, $start, $len);

        return $slice === false ? '' : $slice;
    }

    private static function isAccessoryContext(string $context): bool
    {
        foreach (self::ACCESSORY_MARKERS as $marker) {
            if (mb_strpos($context, $marker, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    private static function cap(string $s): string
    {
        return mb_strlen($s, 'UTF-8') > self::EXTRACTED_MAX ? mb_substr($s, 0, self::EXTRACTED_MAX, 'UTF-8') : $s;
    }

    /**
     * @param array<int, string> $contexts
     * @return array{match_kind: string, found: bool, refused_reason: ?string, occurrences: int,
     *               extracted_string: ?string, contexts: array<int, string>}
     */
    private static function result(string $kind, bool $found, ?string $refused, int $occ, ?string $extracted, array $contexts): array
    {
        return [
            'match_kind' => $kind,
            'found' => $found,
            'refused_reason' => $refused,
            'occurrences' => $occ,
            'extracted_string' => $extracted,
            'contexts' => $contexts,
        ];
    }
}
