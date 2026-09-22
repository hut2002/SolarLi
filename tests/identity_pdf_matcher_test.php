<?php
declare(strict_types=1);
/**
 * Testy PdfCodeMatcher + PdfTextNormalizer — deterministyczne, FAIL-CLOSED dopasowanie
 * kodu producenta do tekstu PDF.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_pdf_matcher_test.php
 *                (NFKC/candidateKey wymagają ext/intl)
 *
 * ZERO DB / config / sieci / plików — teksty inline. Pokrycie briefu MPN CATALOG (matching):
 *   1 exact single variant, 2 split-across-lines, 3 multi-variant (pełny wariant = legit),
 *   4 accessory/compat only -> REFUSE, 5 prefix dłuższego kodu -> NO_MATCH (granica),
 *   6 tylko baza/rodzina -> NO_MATCH, 7 hard-rejected (EAN/qty) -> REFUSE, 8 słaby -> REFUSE,
 *   9 warianty myślnika + spacje, 10 soft hyphen, 11 brak -> NO_MATCH, 12 GoodWe PL,
 *   13 accessory + czyste wystąpienie -> EXACT, 14 determinizm.
 * Adversarial/regression (review 2026-09-22): R4a-i symetria granic przy łamaniu wiersza
 *   (prefiks/sufiks dłuższego kodu rozdzielony spacją = NO_MATCH; punktor i proza = MATCH),
 *   A1-A10 substring, rodzeństwo prefiksów, NFKC fullwidth, tabele, NBSP, hard rejection bez pola,
 *   udokumentowane granice (token generyczny, lista kompatybilności poza oknem), invalid UTF-8,
 *   klucz ze spacją wewnętrzną.
 */

require_once __DIR__ . '/../lib/identity/IdentityNormalizer.php';
require_once __DIR__ . '/../lib/identity/evidence/PdfCodeMatcher.php';

$zaliczone = 0;
$bledy = [];

function sprawdz(string $nazwa, bool $warunek, string $szczegol = ''): void
{
    global $zaliczone, $bledy;
    if ($warunek) {
        $zaliczone++;
        echo "  PASS  {$nazwa}\n";
    } else {
        $bledy[] = $nazwa . ($szczegol !== '' ? " — {$szczegol}" : '');
        echo "  FAIL  {$nazwa}" . ($szczegol !== '' ? " — {$szczegol}" : '') . "\n";
    }
}

if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_pdf_matcher_test.php\n";
    exit(2);
}

/** Kandydat z candidate_key policzonym TĄ SAMĄ funkcją co pipeline. */
function cand(string $raw, ?string $rejection = null): array
{
    return [
        'candidate_source' => 'local_sku',
        'candidate_code' => IdentityNormalizer::displayForm($raw),
        'candidate_key' => IdentityNormalizer::candidateKey($raw),
        'rejection_reason' => $rejection,
    ];
}

$DEYE = 'SUN-12K-SG05LP3-EU-SM2';
$GOODWE = 'GW12K-ET-20';

// --- 1. exact single variant ---
$r = PdfCodeMatcher::match("Model: {$DEYE}\nRated power 12 kW", cand($DEYE));
sprawdz('1 exact single variant -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT && $r['found'], $r['match_kind']);

// --- 2. kod złamany na dwie linie (SG05\nLP3) ---
$split = "Model list:\nSUN-5K-SG05LP3-EU-SM2\nSUN-12K-SG05\nLP3-EU-SM2\nSUN-10K-SG05LP3-EU-SM2";
$r = PdfCodeMatcher::match($split, cand($DEYE));
sprawdz('2 split across lines -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- 3. wiele wariantów, pełny wariant obecny = legit exact ---
$multi = "SUN-3K-SG05LP3-EU-SM2 SUN-5K-SG05LP3-EU-SM2 SUN-6K-SG05LP3-EU-SM2 SUN-8K-SG05LP3-EU-SM2 "
    . "SUN-10K-SG05LP3-EU-SM2 SUN-12K-SG05LP3-EU-SM2 SUN-16K-SG05LP3-EU-SM2";
$r = PdfCodeMatcher::match($multi, cand($DEYE));
sprawdz('3 multi-variant, exact present -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT && $r['occurrences'] === 1, $r['match_kind'] . '/' . $r['occurrences']);

// --- 4. tylko kontekst akcesorium/kompatybilności ---
$acc = "Backup Box BKB-01. Kompatybilny z falownikiem {$DEYE}, wymagany osobno jako akcesorium.";
$r = PdfCodeMatcher::match($acc, cand($DEYE));
sprawdz('4 accessory context only -> REFUSE', $r['match_kind'] === PdfCodeMatcher::REFUSE && $r['refused_reason'] === PdfCodeMatcher::REFUSE_ACCESSORY_CONTEXT_ONLY, $r['match_kind'] . '/' . (string) $r['refused_reason']);

// --- 5. prefiks dłuższego kodu (inny wariant) -> NO_MATCH ---
$longer = "Model {$DEYE}-G2 nowej generacji";
$r = PdfCodeMatcher::match($longer, cand($DEYE));
sprawdz('5 prefix of longer code -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- 6. tylko baza/rodzina, brak pełnego wariantu -> NO_MATCH ---
$baseOnly = "Seria SUN-12K dostępna w wielu wersjach.";
$r = PdfCodeMatcher::match($baseOnly, cand($DEYE));
sprawdz('6 base/family only -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- 7. hard-rejected: EAN i token ilości -> REFUSE niezależnie od tekstu ---
$rEan = PdfCodeMatcher::match('5901234123457 znajduje się w treści', cand('5901234123457'));
sprawdz('7a EAN candidate -> REFUSE HARD_REJECTED', $rEan['match_kind'] === PdfCodeMatcher::REFUSE && $rEan['refused_reason'] === PdfCodeMatcher::REFUSE_HARD_REJECTED, $rEan['match_kind']);
$rQty = PdfCodeMatcher::match('Zestaw PANEL-450 x10 w kartonie', cand('PANEL-450 x10'));
sprawdz('7b qty token candidate -> REFUSE HARD_REJECTED', $rQty['match_kind'] === PdfCodeMatcher::REFUSE && $rQty['refused_reason'] === PdfCodeMatcher::REFUSE_HARD_REJECTED, $rQty['match_kind']);

// --- 8. słaby kandydat (brak cyfry / za krótki) -> REFUSE ---
$rWeak = PdfCodeMatcher::match('EU EU EU', cand('EU'));
sprawdz('8 weak candidate -> REFUSE WEAK_CANDIDATE', $rWeak['match_kind'] === PdfCodeMatcher::REFUSE && $rWeak['refused_reason'] === PdfCodeMatcher::REFUSE_WEAK_CANDIDATE, $rWeak['match_kind']);

// --- 9. warianty myślnika + spacje wokół separatorów ---
$dash = "Model SUN\u{2013}12K\u{2013}SG05LP3\u{2013}EU\u{2013}SM2 (EU)";
$r = PdfCodeMatcher::match($dash, cand($DEYE));
sprawdz('9 dash variants + spacing -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- 10. soft hyphen w środku kodu ---
$soft = "Model SUN-12K-SG05\u{00AD}LP3-EU-SM2 hybrid";
$r = PdfCodeMatcher::match($soft, cand($DEYE));
sprawdz('10 soft hyphen inside -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- 11. brak kodu -> NO_MATCH ---
$r = PdfCodeMatcher::match('Zupełnie inny dokument o panelach PV.', cand($DEYE));
sprawdz('11 absent -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- 12. GoodWe PL ---
$goodwePdf = "GoodWe Seria ET G2\nModel: {$GOODWE}\nMoc 12 kW, AFCI";
$r = PdfCodeMatcher::match($goodwePdf, cand($GOODWE));
sprawdz('12 GoodWe exact PL -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- 13. accessory keyword ale też czyste wystąpienie (oddalone > okno) ---
$pad = str_repeat('specyfikacja techniczna falownika hybrydowego trojfazowego. ', 6);
$mixed = "Model: {$DEYE}. {$pad} Kompatybilny z {$DEYE} backup box.";
$r = PdfCodeMatcher::match($mixed, cand($DEYE));
sprawdz('13 accessory + clean occurrence -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind'] . '/' . $r['occurrences']);

// --- 5b. kropka-kontynuacja (SM2.5) NIE może dopasować SM2 ---
$rDot = PdfCodeMatcher::match("Model {$DEYE}.5X wariant", cand($DEYE));
sprawdz('5b dot-continuation -> NO_MATCH', $rDot['match_kind'] === PdfCodeMatcher::NO_MATCH, $rDot['match_kind']);

// --- 5c. kropka zdania po kodzie -> nadal MATCH_EXACT ---
$rDot2 = PdfCodeMatcher::match("To jest model {$DEYE}. Falownik hybrydowy.", cand($DEYE));
sprawdz('5c sentence period -> MATCH_EXACT', $rDot2['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $rDot2['match_kind']);

// --- 14. determinizm ---
$a = PdfCodeMatcher::match($multi, cand($DEYE));
$b = PdfCodeMatcher::match($multi, cand($DEYE));
sprawdz('14 determinism', $a === $b);

// =====================================================================================
// ADVERSARIAL / REGRESSION (review 2026-09-22, R4 + udokumentowane granice matchera)
// =====================================================================================

// --- R4a. sufiks innego wariantu złamany PRZED myślnikiem: "SM2\n-G2" -> NO_MATCH ---
$r = PdfCodeMatcher::match("Model {$DEYE}\n-G2 nowej generacji", cand($DEYE));
sprawdz('R4a suffix variant, break before hyphen -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- R4b. sufiks złamany PO myślniku: "SM2-\nG2" -> NO_MATCH (było i jest) ---
$r = PdfCodeMatcher::match("Model {$DEYE}-\nG2", cand($DEYE));
sprawdz('R4b suffix variant, break after hyphen -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- R4c. prefiks dłuższego kodu złamany po myślniku: "PRO-\nSUN-12K..." -> NO_MATCH ---
$r = PdfCodeMatcher::match("Model PRO-\n{$DEYE} hybrid", cand($DEYE));
sprawdz('R4c prefix of longer code split at hyphen -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- R4d. prefiks z ukośnikiem / podkreśleniem złamany -> NO_MATCH ---
$r = PdfCodeMatcher::match("Kod X1/\n{$DEYE}", cand($DEYE));
sprawdz('R4d prefix split at slash -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);
$r = PdfCodeMatcher::match("Kod {$DEYE}\n_V2", cand($DEYE));
sprawdz('R4e suffix split at underscore -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- R4f. punktor listy "- SUN-12K-..." (spacja PRZED myślnikiem) -> nadal MATCH_EXACT ---
$bullets = "Modele:\n- SUN-10K-SG05LP3-EU-SM2\n- {$DEYE}\n- SUN-16K-SG05LP3-EU-SM2";
$r = PdfCodeMatcher::match($bullets, cand($DEYE));
sprawdz('R4f bullet list "- CODE" -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT && $r['occurrences'] === 1, $r['match_kind'] . '/' . $r['occurrences']);

// --- R4g. proza z myślnikiem po kodzie "CODE - opis" (spacja PO myślniku) -> MATCH_EXACT ---
$r = PdfCodeMatcher::match("Falownik {$DEYE} - trójfazowy hybrydowy", cand($DEYE));
sprawdz('R4g prose "CODE - text" -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- R4h. kod na samym początku / końcu tekstu -> MATCH_EXACT (granice tekstu) ---
$r = PdfCodeMatcher::match($DEYE, cand($DEYE));
sprawdz('R4h code alone -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- R4i. kod złamany wewnątrz ORAZ sufiks-wariant obok -> dokładnie 1 wystąpienie ---
$r = PdfCodeMatcher::match("SUN-12K-SG05\nLP3-EU-SM2 oraz {$DEYE}\n-G2", cand($DEYE));
// Reguła rodziny liczy tylko klucz sklejony BEZPOŚREDNIO z alfanumerykiem/'-'; sufiks po spacji (`… -G2`) nie jest
// dłuższym kodem (granica bounded i tak go wyklucza) => pierwotne oczekiwanie R4i obowiązuje.
sprawdz('R4i split inside counts, split suffix variant does not', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT && $r['occurrences'] === 1,
    $r['match_kind'] . '/' . $r['occurrences']);
$r = PdfCodeMatcher::match("SUN-12K-SG05\nLP3-EU-SM2 oraz {$DEYE}.", cand($DEYE));
sprawdz('R4j kod złamany wewnątrz + drugi raz w prozie -> MATCH_EXACT, 2 wystąpienia', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT
    && $r['occurrences'] === 2, $r['match_kind'] . '/' . $r['occurrences']);

// --- A1. substring w środku dłuższego alfanumerycznego tokenu -> NO_MATCH ---
$r = PdfCodeMatcher::match("XX{$DEYE}YY", cand($DEYE));
sprawdz('A1 substring of alnum token -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- A2. kilka modeli o wspólnym prefiksie, brak pełnego -> NO_MATCH ---
$r = PdfCodeMatcher::match("SUN-12K-SG05LP3-EU SUN-12K-SG05LP3-EU-SM2-G2 SUN-12K-SG04LP3-EU-SM2", cand($DEYE));
sprawdz('A2 similar-prefix siblings without exact -> NO_MATCH', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- A3. NFKC: pełnej szerokości / indeks górny w dokumencie -> ta sama postać co candidate_key ---
$r = PdfCodeMatcher::match("Model ＳＵＮ－１２Ｋ－ＳＧ０５ＬＰ３－ＥＵ－ＳＭ２", cand($DEYE));
sprawdz('A3 fullwidth in PDF (NFKC) -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- A4. tabela: kolumny rozdzielone tabulatorami / wieloma spacjami, kod w komórce -> MATCH_EXACT ---
$table = "Model\t\tMoc\t\tFazy\n{$DEYE}\t\t12 kW\t\t3\nSUN-10K-SG05LP3-EU-SM2\t\t10 kW\t\t3";
$r = PdfCodeMatcher::match($table, cand($DEYE));
sprawdz('A4 tab-separated table cell -> MATCH_EXACT occ=1', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT && $r['occurrences'] === 1, $r['match_kind'] . '/' . $r['occurrences']);

// --- A5. NBSP / cienka spacja wewnątrz kodu (separatory Unicode) -> MATCH_EXACT ---
$r = PdfCodeMatcher::match("Model SUN-12K-SG05LP3\u{00A0}-EU-SM2 i SUN-12K-SG05LP3-\u{2009}EU-SM2", cand($DEYE));
sprawdz('A5 NBSP/thin space around separator -> MATCH_EXACT occ=2', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT && $r['occurrences'] === 2, $r['match_kind'] . '/' . $r['occurrences']);

// --- A6. hard rejection nie do ominięcia przez brak pola rejection_reason w wierszu ---
$noField = ['candidate_source' => 'local_sku', 'candidate_key' => 'SOLARLI-DEFAULT'];
$r = PdfCodeMatcher::match('SOLARLI-DEFAULT', $noField);
sprawdz('A6a placeholder key without rejection_reason field -> REFUSE HARD', $r['match_kind'] === PdfCodeMatcher::REFUSE && $r['refused_reason'] === PdfCodeMatcher::REFUSE_HARD_REJECTED, $r['match_kind']);
$ts = ['candidate_source' => 'local_sku', 'candidate_key' => 'ABC-1_20260922120000'];
$r = PdfCodeMatcher::match('ABC-1_20260922120000', $ts);
sprawdz('A6b timestamp-suffix key -> REFUSE HARD', $r['match_kind'] === PdfCodeMatcher::REFUSE && $r['refused_reason'] === PdfCodeMatcher::REFUSE_HARD_REJECTED, $r['match_kind']);
$r = PdfCodeMatcher::match("{$DEYE} tekst", cand($DEYE, 'CONTAINS_QTY'));
sprawdz('A6c explicit rejection_reason wins even if text matches -> REFUSE HARD', $r['match_kind'] === PdfCodeMatcher::REFUSE, $r['match_kind']);

// --- A7. UDOKUMENTOWANA GRANICA (R1): token generyczny nazwy daje MATCH_EXACT — matcher NIE ocenia,
//         czy kandydat jest MPN; to musi zostać widoczne dla operatora (found_keys w batchu),
//         a nie ukryte. Test pilnuje, że zachowanie jest jawne i stabilne, nie że jest pożądane. ---
$r = PdfCodeMatcher::match('Przekrój żyły 6 mm², izolacja XLPE', cand('6mm²'));
sprawdz('A7a generic token 6MM2 (NFKC of mm²) -> MATCH_EXACT (documented limit)', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
$r = PdfCodeMatcher::match('Stopień ochrony IP65', cand('IP65'));
sprawdz('A7b generic token IP65 -> MATCH_EXACT (documented limit)', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);

// --- A8. lista kompatybilności dłuższa niż okno kontekstu -> MATCH_EXACT (udokumentowana granica N1) ---
$compat = "Kompatybilne falowniki:\n" . implode("\n", array_map(fn($k) => "SUN-{$k}K-SG04LP3-EU", [3, 5, 6, 8, 10]))
    . "\n" . implode("\n", array_map(fn($k) => "SUN-{$k}K-SG05LP3-EU-SM2", [3, 5, 6, 8, 10, 12, 16]));
$r = PdfCodeMatcher::match($compat, cand($DEYE));
sprawdz('A8 compat list beyond window -> MATCH_EXACT (documented heuristic limit)', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
$r = PdfCodeMatcher::match("Kompatybilne falowniki: {$DEYE}, SUN-10K-SG05LP3-EU-SM2", cand($DEYE));
sprawdz('A8b compat list within window -> REFUSE', $r['match_kind'] === PdfCodeMatcher::REFUSE, $r['match_kind']);

// --- A8c. okno kontekstu symetryczne: kod na POCZĄTKU dokumentu, marker ~190 B dalej -> MATCH_EXACT
//          (regresja: obcięcie lewej strony okna przy start=0 wydłużało prawą do ~240 B => REFUSE) ---
$early = "Model {$DEYE}. " . str_repeat('Specyfikacja techniczna falownika hybrydowego. ', 4) . 'Kompatybilny z baterią SE-G5.1.';
$r = PdfCodeMatcher::match($early, cand($DEYE));
sprawdz('A8c code at text start, marker beyond window -> MATCH_EXACT (window symmetric)', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
$earlyIn = "Model {$DEYE}. " . str_repeat('Specyfikacja. ', 3) . 'Kompatybilny z baterią.';
$r = PdfCodeMatcher::match($earlyIn, cand($DEYE));
sprawdz('A8d code at text start, marker within window -> REFUSE', $r['match_kind'] === PdfCodeMatcher::REFUSE, $r['match_kind']);

// --- A9. niepoprawne UTF-8 w tekście -> wyjątek (fail-closed), nie cichy NO_MATCH ---
$threw = false;
try { PdfCodeMatcher::match("Model \xC3\x28 {$DEYE}", cand($DEYE)); } catch (\RuntimeException $e) { $threw = true; }
sprawdz('A9 invalid UTF-8 -> RuntimeException (fail-closed)', $threw);

// --- A10. klucz ze spacją wewnętrzną (R-D: 'LUNA2000 5 E0') dopasowuje tylko z tą spacją ---
$luna = cand('LUNA2000 5 E0');
$r = PdfCodeMatcher::match('Bateria LUNA2000 5 E0 modul', $luna);
sprawdz('A10a internal-space key present -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
$r = PdfCodeMatcher::match('Bateria LUNA2000-5-E0 modul', $luna);
sprawdz('A10b internal-space key vs hyphenated doc -> NO_MATCH (different key)', $r['match_kind'] === PdfCodeMatcher::NO_MATCH, $r['match_kind']);

// --- A11. C2 (dry-run LIVE 2026-09-22, produkt 3349 „Zestaw Deye 10HP, Zineric F1 10,24kwh, Zineric Wind T-1"):
//          `T-1` dał MATCH_EXACT w karcie KOMPONENTU zestawu. Klucz < 4 znaków alfanumerycznych = słaby. ---
$r = PdfCodeMatcher::match('Zineric Wind T-1 Turbina Wiatrowa', cand('T-1'));
sprawdz('A11a LIVE T-1 (2 alnum) -> REFUSE WEAK_CANDIDATE', $r['match_kind'] === PdfCodeMatcher::REFUSE
    && $r['refused_reason'] === PdfCodeMatcher::REFUSE_WEAK_CANDIDATE, $r['match_kind']);
foreach (['MC4' => 'Złącze MC4 w zestawie', 'T10' => 'Klucz T10', 'S15' => 'Seria S15', '4X3' => 'Przekrój 4x3', 'A2.1' => 'Rev A2.1'] as $k => $txt) {
    $r = PdfCodeMatcher::match($txt, cand($k));
    sprawdz("A11b {$k} (3 alnum) -> REFUSE WEAK_CANDIDATE", $r['match_kind'] === PdfCodeMatcher::REFUSE
        && $r['refused_reason'] === PdfCodeMatcher::REFUSE_WEAK_CANDIDATE, $r['match_kind']);
}
$r = PdfCodeMatcher::match('Optymalizator SE-F5 do paneli', cand('SE-F5'));
sprawdz('A11c 4 alnum (SE-F5) nadal dopasowywalny -> MATCH_EXACT (próg nie obejmuje 4)', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
$r = PdfCodeMatcher::match("Falownik GoodWe GW12K-ET-20 karta", cand('GW12K-ET-20'));
sprawdz('A11d realny kod (GW12K-ET-20) bez zmian -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
sprawdz('A11e separatory się nie liczą: „T--1..." i „T 1" słabe', !PdfCodeMatcher::isMatchableKey('T--1') && !PdfCodeMatcher::isMatchableKey('T 1')
    && PdfCodeMatcher::isMatchableKey('T-10A'));

// --- A13. WYMIAR (dry-run producentów 2026-09-23, produkt 84 Jinko): `2382×1134×30MM` nie jest kodem ---
$r = PdfCodeMatcher::match('Dimensions 2382×1134×30 mm Weight 32 kg', cand('2382×1134×30mm'));
sprawdz('A13a LIVE wymiar 2382×1134×30MM -> REFUSE WEAK_CANDIDATE', $r['match_kind'] === PdfCodeMatcher::REFUSE
    && $r['refused_reason'] === PdfCodeMatcher::REFUSE_WEAK_CANDIDATE, $r['match_kind']);
foreach (['1762x1134x30', '40X40X4', '1908x1134x30mm', '53x53x2,5', '110x60x2'] as $dim) {
    sprawdz("A13b wymiar {$dim} niedopasowywalny", !PdfCodeMatcher::isMatchableKey(IdentityNormalizer::candidateKey($dim)));
}
foreach (['GW10KN-ET', 'LX D5.0-10', 'SUN-12K-SG05LP3-EU-SM2', 'X3-MIC-15K-G2', 'NEG9RC.27'] as $code) {
    sprawdz("A13c kod {$code} nadal dopasowywalny", PdfCodeMatcher::isMatchableKey(IdentityNormalizer::candidateKey($code)));
}

// --- A12. REGUŁA RODZINY (dry-run producentów 2026-09-23): klucz obecny też jako część dłuższego kodu = seria ---
$r = PdfCodeMatcher::match('Vertex S+ NEG9RC.27 TSM-440NEG9RC.27 TSM-445NEG9RC.27', cand('NEG9RC.27'));
sprawdz('A12a Trina: seria NEG9RC.27 obok TSM-440NEG9RC.27 -> REFUSE FAMILY_DESIGNATOR', $r['match_kind'] === PdfCodeMatcher::REFUSE
    && $r['refused_reason'] === PdfCodeMatcher::REFUSE_FAMILY_DESIGNATOR, $r['match_kind']);
$r = PdfCodeMatcher::match('LUNA2000 Series: LUNA2000-5-E0, LUNA2000-7-E1', cand('LUNA2000'));
sprawdz('A12b Huawei: LUNA2000 obok LUNA2000-5-E0 -> REFUSE FAMILY_DESIGNATOR', $r['match_kind'] === PdfCodeMatcher::REFUSE
    && $r['refused_reason'] === PdfCodeMatcher::REFUSE_FAMILY_DESIGNATOR, $r['match_kind']);
$r = PdfCodeMatcher::match('Model GW10K-ET-20 GW12K-ET-20 GW15K-ET-20', cand('GW12K-ET-20'));
sprawdz('A12c GoodWe: pełny kod wariantu w tabeli bez dłuższych wariantów -> MATCH_EXACT', $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind']);
$r = PdfCodeMatcher::match('Moduly EP110 i EP11 w tabeli', cand('EP11'));
sprawdz('A12d EP11 obok EP110 (inny kod zawiera klucz) -> REFUSE FAMILY_DESIGNATOR', $r['match_kind'] === PdfCodeMatcher::REFUSE, $r['match_kind']);
// review R2: separatory list / nazw plików / URL-i nie czynią klucza serią
foreach ([
    'lista z /' => 'Models: GW10K-ET-20/GW12K-ET-20/GW15K-ET-20. Model GW12K-ET-20',
    'nazwa pliku w URL' => 'www.goodwe.com/downloads/GW12K-ET-20_EN.pdf Model GW12K-ET-20',
    'sufiks kropka' => 'Datasheet GW12K-ET-20.pdf; Model GW12K-ET-20',
] as $opis => $txt) {
    $r = PdfCodeMatcher::match($txt, cand('GW12K-ET-20'));
    sprawdz("A12e {$opis}: kod w treści -> MATCH_EXACT (nie seria)", $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT, $r['match_kind'] . '/' . ($r['refused_reason'] ?? '-'));
}
// review R1: wiersz specyfikacji pod „Model" nie tworzy sklejeń, więc prawdziwy kod z wiersza Model nie jest odrzucany
require_once __DIR__ . '/../lib/identity/evidence/PdfTableCellJoiner.php';
$layout = "Model                 SUN-5K-SG04LP3-EU   SUN-6K-SG04LP3-EU\nWeight(kg)            25                  27\n";
$joined = PdfTableCellJoiner::joinedTokens("Model                 SUN-5K-SG04LP3-EU   SUN-6K-SG04LP3-EU\n                      25                  27\n");
$r = PdfCodeMatcher::match($layout . "\n" . implode("\n", $joined), cand('SUN-5K-SG04LP3-EU'));
sprawdz('A12f wiersz liczbowy pod Model: 0 sklejeń i kod z wiersza Model -> MATCH_EXACT', $joined === [] && $r['match_kind'] === PdfCodeMatcher::MATCH_EXACT,
    json_encode($joined) . ' ' . $r['match_kind']);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
exit(count($bledy) > 0 ? 1 : 0);
