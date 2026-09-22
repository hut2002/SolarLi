<?php
declare(strict_types=1);
/**
 * Testy PdfEvidenceAcquirer + IdentityBatchRunner — kompozycja pozyskiwania evidence i
 * orkiestracji batcha (DRY-RUN, izolacja, determinizm, idempotencja). Kandydaci z PRAWDZIWEGO
 * IdentityCandidateExtractor; I/O za fake PdfEvidenceSource (zero sieci).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_batch_runner_test.php
 * Pokrycie briefu: 1/3 exact single/multi, 5 brak PDF -> fallback/REVIEW, 13 batch rerun idempotent,
 *   14 izolacja jednego błędu, outcomes REVIEW/UNKNOWN pierwszoklasowe, GoodWe 5320 + Deye 3478 fixtures.
 * Review 2026-09-22: R1 (found_keys ujawnia token generyczny), R2 (>1 różnych kluczy FOUND -> REVIEW,
 *   brak outcome ELIGIBLE_*), R3 (brak AGAINST/NO_MATCH; pusty dokument -> UNAVAILABLE attempt,
 *   dokument bez trafień -> NOT_FOUND attempt bez candidate_ref), dedup dokumentów po hashu,
 *   extraction_method ze źródła, izolacja wyjątku w source i invalid UTF-8, N6.
 */

require_once __DIR__ . '/../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../lib/identity/evidence/PdfEvidenceAcquirer.php';
require_once __DIR__ . '/../lib/identity/evidence/IdentityBatchRunner.php';

$zaliczone = 0;
$bledy = [];
function sprawdz(string $n, bool $w, string $s = ''): void
{
    global $zaliczone, $bledy;
    if ($w) { $zaliczone++; echo "  PASS  {$n}\n"; }
    else { $bledy[] = $n; echo "  FAIL  {$n}" . ($s !== '' ? " — {$s}" : '') . "\n"; }
}

if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl\n";
    exit(2);
}

/** identity_fields o pełnym kształcie FIELDS (10 kluczy). */
function fields(string $name, string $sku): array
{
    return [
        'name' => $name, 'short_description' => '', 'description' => '', 'producer_label' => '',
        'sku' => $sku, 'ean' => '', 'category_ref' => 130, 'attachments' => [],
        'product_page_url' => '', 'supplier_own_code' => '',
    ];
}

/** Fake source: mapa product_id -> lista dokumentów (z tekstem + provenance). */
final class FakePdfSource implements PdfEvidenceSource
{
    /** @param array<int, array<int, array<string,mixed>>> $byProduct */
    public function __construct(private array $byProduct) {}
    public function documentsFor(array $product): array
    {
        return $this->byProduct[(int) ($product['id'] ?? 0)] ?? [];
    }
}

$DEYE = 'SUN-12K-SG05LP3-EU-SM2';
$GOODWE = 'GW12K-ET-20';

// Dokumenty per produkt.
$docs = [
    3478 => [[
        'source_type' => 'manufacturer_datasheet', 'source_url' => 'https://deye.test/ds.pdf',
        'document_hash' => str_repeat('3', 64), 'is_official_source' => 1,
        'text' => "Deye Datasheet\nModel list:\nSUN-8K-SG05LP3-EU-SM2\nSUN-12K-SG05\nLP3-EU-SM2\nSUN-16K-SG05LP3-EU-SM2\nRated 12kW",
    ]],
    5320 => [[
        'source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/goodwe.pdf',
        'document_hash' => str_repeat('5', 64), 'is_official_source' => 0,
        'text' => "GoodWe Seria ET G2\nModel: {$GOODWE}\nMoc 12 kW AFCI",
    ]],
    100 => [], // ma kandydata, ale brak PDF
    200 => [], // brak kandydata w ogóle
];
$source = new FakePdfSource($docs);

// Provider kandydatów: prawdziwy extractor; produkt 300 rzuca (izolacja).
$fieldsByProduct = [
    3478 => fields("Deye {$DEYE} falownik hybrydowy", $DEYE),
    5320 => fields("GoodWe {$GOODWE} inwerter", $GOODWE),
    100 => fields('Optymalizator mocy ABC-123', 'ABC-123'),
    200 => fields('Zestaw montażowy uniwersalny', ''),
    300 => fields('Cokolwiek X1', 'X1-Y2'),
];
$candidatesOf = function (array $product) use ($fieldsByProduct): array {
    $id = (int) $product['id'];
    if ($id === 300) {
        throw new \RuntimeException('symulowany błąd ekstrakcji');
    }
    return IdentityCandidateExtractor::extract($fieldsByProduct[$id]);
};

$CLK = '2026-09-22 03:00:00';

// --- Acquirer bezpośrednio: Deye exact -> FOUND/FOR dla local_sku i name_token (ten sam klucz) ---
$deyeCands = IdentityCandidateExtractor::extract($fieldsByProduct[3478]);
$deyeEv = PdfEvidenceAcquirer::acquire(['id' => 3478, 'shoper_product_id' => 6509], $deyeCands, $source, $CLK);
$foundFor = array_values(array_filter($deyeEv, fn($e) => $e['result'] === 'FOUND' && $e['polarity'] === 'FOR'));
sprawdz('acquirer Deye: >=1 FOUND/FOR', count($foundFor) >= 1, 'liczba=' . count($foundFor));
sprawdz('acquirer Deye: MATCH_EXACT tier A', ($foundFor[0]['match_kind'] ?? '') === 'MATCH_EXACT' && ($foundFor[0]['tier'] ?? '') === 'A');
sprawdz('acquirer Deye: candidate_ref key', ($foundFor[0]['candidate_ref']['candidate_key'] ?? '') === $DEYE);
sprawdz('acquirer Deye: no AGAINST anywhere (R3)', array_filter($deyeEv, fn($e) => ($e['polarity'] ?? null) === 'AGAINST') === []);
sprawdz('acquirer Deye: no NO_MATCH rows (R3)', array_filter($deyeEv, fn($e) => ($e['match_kind'] ?? null) === 'NO_MATCH') === []);
sprawdz('acquirer Deye: variant_match_basis NULL on all rows (R5)', array_filter($deyeEv, fn($e) => ($e['variant_match_basis'] ?? null) !== null) === []);
sprawdz('acquirer Deye: no document attempt row when a candidate was FOUND', array_filter($deyeEv, fn($e) => $e['candidate_ref'] === null) === []);

// --- Acquirer: dokument z tekstem, ale bez żadnego kandydata -> JEDEN wiersz NOT_FOUND bez candidate_ref ---
final class OneDocSource implements PdfEvidenceSource
{
    public function __construct(private array $docs) {}
    public function documentsFor(array $product): array { return $this->docs; }
}
$otherDoc = ['source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/other.pdf',
    'document_hash' => str_repeat('7', 64), 'is_official_source' => 0, 'text' => 'Instrukcja montażu uchwytów dachowych. Model UD-100.'];
$evNF = PdfEvidenceAcquirer::acquire(['id' => 3478], $deyeCands, new OneDocSource([$otherDoc]), $CLK);
sprawdz('acquirer no-match doc: exactly 1 row', count($evNF) === 1, 'liczba=' . count($evNF));
sprawdz('acquirer no-match doc: NOT_FOUND attempt without candidate_ref', ($evNF[0]['result'] ?? '') === 'NOT_FOUND' && $evNF[0]['candidate_ref'] === null && $evNF[0]['match_kind'] === null && $evNF[0]['polarity'] === null && $evNF[0]['tier'] === null);
sprawdz('acquirer no-match doc: provenance carried', $evNF[0]['document_hash'] === str_repeat('7', 64) && $evNF[0]['source_url'] === 'https://shop.test/p/file/other.pdf' && $evNF[0]['checked_at'] === $CLK);

// --- Acquirer: dokument BEZ tekstu (skan) -> UNAVAILABLE bez candidate_ref, nigdy AGAINST dla prawdziwego kodu ---
$emptyDoc = ['source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/scan.pdf',
    'document_hash' => str_repeat('8', 64), 'is_official_source' => 0, 'text' => " \n\t "];
$evUA = PdfEvidenceAcquirer::acquire(['id' => 3478], $deyeCands, new OneDocSource([$emptyDoc]), $CLK);
sprawdz('acquirer empty doc: exactly 1 row UNAVAILABLE', count($evUA) === 1 && $evUA[0]['result'] === 'UNAVAILABLE' && $evUA[0]['candidate_ref'] === null, json_encode($evUA));

// --- Acquirer: ten sam dokument dwa razy (ten sam hash) -> policzony raz (dedup_key publishera) ---
$dupDoc = $docs[3478][0];
$evDup = PdfEvidenceAcquirer::acquire(['id' => 3478], $deyeCands, new OneDocSource([$dupDoc, $dupDoc]), $CLK);
sprawdz('acquirer duplicate doc (same hash): rows == single-doc rows', count($evDup) === count($deyeEv), count($evDup) . ' vs ' . count($deyeEv));

// --- Acquirer: extraction_method z dokumentu, domyślny gdy brak ---
$evM = PdfEvidenceAcquirer::acquire(['id' => 3478], $deyeCands, new OneDocSource([$dupDoc + ['extraction_method' => 'html-text']]), $CLK);
sprawdz('acquirer: extraction_method from doc', ($evM[0]['extraction_method'] ?? '') === 'html-text');
sprawdz('acquirer: extraction_method default', ($deyeEv[0]['extraction_method'] ?? '') === PdfEvidenceBuilder::DEFAULT_EXTRACTION_METHOD);

// --- Acquirer: REFUSE (kontekst akcesorium) -> wiersz REFUSE z candidate_ref, bez wiersza attempt ---
$accDoc = ['source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/bkb.pdf',
    'document_hash' => str_repeat('9', 64), 'is_official_source' => 0, 'text' => "Backup Box. Kompatybilny z falownikiem {$DEYE}."];
$evR = PdfEvidenceAcquirer::acquire(['id' => 3478], $deyeCands, new OneDocSource([$accDoc]), $CLK);
sprawdz('acquirer accessory doc: only REFUSE rows with candidate_ref', count($evR) >= 1 && array_filter($evR, fn($e) => $e['match_kind'] !== 'REFUSE' || $e['candidate_ref'] === null) === []);

// --- Batch ---
$products = [
    ['id' => 5320, 'shoper_product_id' => 6867],
    ['id' => 200, 'shoper_product_id' => 2],
    ['id' => 3478, 'shoper_product_id' => 6509],
    ['id' => 100, 'shoper_product_id' => 1],
    ['id' => 300, 'shoper_product_id' => 3],
];
$out = IdentityBatchRunner::run($products, $source, $candidatesOf, $CLK);
$byId = [];
foreach ($out['results'] as $r) { $byId[$r['product_id']] = $r; }

sprawdz('batch 3478 -> PDF_EXACT_FOUND', $byId[3478]['outcome'] === IdentityBatchRunner::OUTCOME_PDF_EXACT_FOUND, $byId[3478]['outcome']);
sprawdz('batch 3478 found_keys lists source:key for both sources', $byId[3478]['found_keys'] === ["local_sku:{$DEYE}", "name_token:{$DEYE}"] && $byId[3478]['distinct_found_keys'] === 1, json_encode($byId[3478]['found_keys']));
sprawdz('batch 5320 -> PDF_EXACT_FOUND', $byId[5320]['outcome'] === IdentityBatchRunner::OUTCOME_PDF_EXACT_FOUND, $byId[5320]['outcome']);
sprawdz('batch 100 (candidate, no PDF) -> REVIEW', $byId[100]['outcome'] === IdentityBatchRunner::OUTCOME_REVIEW && $byId[100]['found_keys'] === [], $byId[100]['outcome']);
sprawdz('batch 200 (no candidate) -> UNKNOWN', $byId[200]['outcome'] === IdentityBatchRunner::OUTCOME_UNKNOWN, $byId[200]['outcome']);
sprawdz('batch 300 (throws) -> ERROR isolated', $byId[300]['outcome'] === IdentityBatchRunner::OUTCOME_ERROR && $byId[300]['error'] !== null);
sprawdz('batch error does not leak message text', strpos((string) $byId[300]['error'], 'symulowany') === false);
sprawdz('batch: no outcome named ELIGIBLE/ACCEPT/NO_MPN exists (R2)', !defined('IdentityBatchRunner::OUTCOME_ELIGIBLE_ACCEPT') && array_filter(array_keys($out['summary']), fn($k) => str_contains($k, 'ACCEPT') || str_contains($k, 'NO_MPN')) === []);

// summary
sprawdz('summary total=5', $out['summary']['total'] === 5, json_encode($out['summary']));
sprawdz('summary PDF_EXACT_FOUND=2', $out['summary'][IdentityBatchRunner::OUTCOME_PDF_EXACT_FOUND] === 2);
sprawdz('summary REVIEW=1', $out['summary'][IdentityBatchRunner::OUTCOME_REVIEW] === 1);
sprawdz('summary UNKNOWN=1', $out['summary'][IdentityBatchRunner::OUTCOME_UNKNOWN] === 1);
sprawdz('summary ERROR=1', $out['summary'][IdentityBatchRunner::OUTCOME_ERROR] === 1);

// determinizm: posortowane po product_id rosnąco
$ids = array_map(fn($r) => $r['product_id'], $out['results']);
$sorted = $ids; sort($sorted);
sprawdz('batch results sorted by product_id', $ids === $sorted, json_encode($ids));

// idempotencja: ten sam input -> ten sam output (ścisłe porównanie, także kolejność wejścia odwrócona)
$out2 = IdentityBatchRunner::run($products, $source, $candidatesOf, $CLK);
sprawdz('batch idempotent rerun (strict)', $out === $out2);
$out3 = IdentityBatchRunner::run(array_reverse($products), $source, $candidatesOf, $CLK);
sprawdz('batch input order independent (strict)', $out === $out3);

// =====================================================================================
// ADVERSARIAL (review 2026-09-22): R1 widoczność tokenu generycznego, R2 niejednoznaczność,
// R3 pusty dokument, izolacja błędu w source, N6 proposed z hardRejection
// =====================================================================================

// R1: produkt, którego JEDYNY trafiony klucz to token generyczny nazwy (6MM2) — wynik jest FAKTEM
//     tekstowym PDF_EXACT_FOUND, ale found_keys pokazuje operatorowi 'name_token:6MM2' (nie local_sku),
//     więc nic nie jest ukryte; brak jakiejkolwiek etykiety „eligible"/„accept".
$cable = fields('Kabel solarny 6mm² czarny 100m', 'KAB-6-CZ');
$cableSrc = new OneDocSource([[
    'source_type' => 'manufacturer_datasheet', 'source_url' => 'https://cable.test/ds.pdf',
    'document_hash' => str_repeat('c', 64), 'is_official_source' => 1,
    'text' => 'Kabel H1Z2Z2-K 1x6 mm², przekrój 6 mm², 1500 V DC',
]]);
$outC = IdentityBatchRunner::run([['id' => 7, 'shoper_product_id' => 70]], $cableSrc, fn($p) => IdentityCandidateExtractor::extract($cable), $CLK);
$rc = $outC['results'][0];
// 2026-09-23 (reguła rodziny w matcherze): `6MM2` występuje też wewnątrz `1X6 MM2` => REFUSE FAMILY_DESIGNATOR,
// więc generyczny token nie daje już FOUND; produkt z PROPOSED kandydatami bez dowodu = REVIEW.
sprawdz('R1 generic-token-only hit: 6MM2 embedded in 1X6 MM2 -> no FOUND', $rc['found_keys'] === [], json_encode($rc['found_keys']));
sprawdz('R1 generic-token-only hit: outcome REVIEW, not PDF_EXACT_FOUND', $rc['outcome'] === IdentityBatchRunner::OUTCOME_REVIEW && $rc['proposed_count'] === 2);

// R2: zestaw z DWOMA różnymi prawdziwymi kodami, oba w PDF -> REVIEW (niejednoznaczne), found_keys = oba
$bundle = fields("Zestaw: falownik {$DEYE} + bateria SE-G5.1 Pro", $DEYE);
$bundleSrc = new OneDocSource([[
    'source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/bundle.pdf',
    'document_hash' => str_repeat('d', 64), 'is_official_source' => 0,
    'text' => "Zestaw hybrydowy: {$DEYE} oraz SE-G5.1 Pro 5.12kWh",
]]);
$outB = IdentityBatchRunner::run([['id' => 8, 'shoper_product_id' => 80]], $bundleSrc, fn($p) => IdentityCandidateExtractor::extract($bundle), $CLK);
$rb = $outB['results'][0];
sprawdz('R2 two distinct keys found -> REVIEW (ambiguous), not PDF_EXACT_FOUND', $rb['outcome'] === IdentityBatchRunner::OUTCOME_REVIEW, $rb['outcome']);
sprawdz('R2 ambiguous: distinct_found_keys=2, found_keys lists all', $rb['distinct_found_keys'] === 2 && count($rb['found_keys']) === 3 && in_array('name_token:SE-G5.1', $rb['found_keys'], true), json_encode($rb['found_keys']));

// R2b: ten sam klucz z dwóch źródeł + drugi klucz tylko REFUSE -> nadal 1 distinct FOUND -> PDF_EXACT_FOUND, evidence_refused>0
$mixSrc = new OneDocSource([[
    'source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/mix.pdf',
    'document_hash' => str_repeat('e', 64), 'is_official_source' => 0,
    // filler > CONTEXT_WINDOW (120 B), by marker „Kompatybilny" NIE objął wystąpienia kodu falownika
    'text' => "Model {$DEYE}. " . str_repeat('Specyfikacja techniczna falownika hybrydowego. ', 4) . "Kompatybilny z baterią SE-G5.1 (akcesorium).",
]]);
$outM = IdentityBatchRunner::run([['id' => 9, 'shoper_product_id' => 90]], $mixSrc, fn($p) => IdentityCandidateExtractor::extract($bundle), $CLK);
$rm = $outM['results'][0];
sprawdz('R2b one FOUND key + one REFUSE key -> PDF_EXACT_FOUND with evidence_refused', $rm['outcome'] === IdentityBatchRunner::OUTCOME_PDF_EXACT_FOUND && $rm['distinct_found_keys'] === 1 && $rm['evidence_refused'] >= 1, json_encode($rm));

// R3: tylko pusty dokument (skan) -> REVIEW, document_attempts=1, evidence_found=0
$scanSrc = new OneDocSource([['source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/scan.pdf', 'document_hash' => str_repeat('f', 64), 'is_official_source' => 0, 'text' => '']]);
$outS = IdentityBatchRunner::run([['id' => 3478, 'shoper_product_id' => 6509]], $scanSrc, $candidatesOf, $CLK);
$rs = $outS['results'][0];
sprawdz('R3 scan-only doc -> REVIEW with 1 document attempt, 0 found', $rs['outcome'] === IdentityBatchRunner::OUTCOME_REVIEW && $rs['document_attempts'] === 1 && $rs['evidence_found'] === 0 && $rs['evidence_total'] === 1, json_encode($rs));

// izolacja: wyjątek w SOURCE (nie w candidatesOf) -> ERROR tylko dla tego produktu
final class ThrowingSource implements PdfEvidenceSource
{
    public function __construct(private PdfEvidenceSource $inner, private int $badId) {}
    public function documentsFor(array $product): array
    {
        if ((int) $product['id'] === $this->badId) { throw new \LogicException('źródło padło'); }
        return $this->inner->documentsFor($product);
    }
}
$outT = IdentityBatchRunner::run([['id' => 3478, 'shoper_product_id' => 6509], ['id' => 5320, 'shoper_product_id' => 6867]], new ThrowingSource($source, 5320), $candidatesOf, $CLK);
$byT = []; foreach ($outT['results'] as $r) { $byT[$r['product_id']] = $r; }
sprawdz('isolation: source exception -> ERROR for that product only', $byT[5320]['outcome'] === IdentityBatchRunner::OUTCOME_ERROR && $byT[3478]['outcome'] === IdentityBatchRunner::OUTCOME_PDF_EXACT_FOUND);
sprawdz('isolation: source error message not leaked', strpos((string) $byT[5320]['error'], 'padło') === false && str_starts_with((string) $byT[5320]['error'], 'LogicException @ '));

// izolacja: niepoprawne UTF-8 w tekście dokumentu -> ERROR per produkt (fail-closed), nie fałszywy wynik
$badUtf = new OneDocSource([['source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/bad.pdf', 'document_hash' => str_repeat('a', 64), 'is_official_source' => 0, 'text' => "Model {$DEYE} \xC3\x28"]]);
$outU = IdentityBatchRunner::run([['id' => 3478, 'shoper_product_id' => 6509]], $badUtf, $candidatesOf, $CLK);
sprawdz('isolation: invalid UTF-8 doc -> ERROR (fail-closed)', $outU['results'][0]['outcome'] === IdentityBatchRunner::OUTCOME_ERROR);

// N6: kandydat bez pola rejection_reason, ale klucz twardo odrzucany (EAN) -> NIE liczy się jako PROPOSED -> UNKNOWN
$eanOnly = fn($p) => [['candidate_source' => 'local_sku', 'candidate_code' => '5901234123457', 'candidate_key' => '5901234123457']];
$outE = IdentityBatchRunner::run([['id' => 11, 'shoper_product_id' => 110]], new OneDocSource([['source_type' => 'supplier_attachment', 'source_url' => 'https://shop.test/p/file/e.pdf', 'document_hash' => str_repeat('b', 64), 'is_official_source' => 0, 'text' => 'EAN 5901234123457']]), $eanOnly, $CLK);
sprawdz('N6 hard-rejected key without rejection_reason field -> not PROPOSED -> UNKNOWN', $outE['results'][0]['outcome'] === IdentityBatchRunner::OUTCOME_UNKNOWN && $outE['results'][0]['proposed_count'] === 0, json_encode($outE['results'][0]));

// batch nigdy nie emituje polarity AGAINST ani NO_MATCH (R3) — sprawdzone na całym evidence wszystkich produktów wyżej
$allEv = [];
foreach ([3478, 5320, 100, 200] as $pid) {
    $allEv = array_merge($allEv, PdfEvidenceAcquirer::acquire(['id' => $pid], $candidatesOf(['id' => $pid]), $source, $CLK));
}
sprawdz('no AGAINST / NO_MATCH rows across fixture batch', array_filter($allEv, fn($e) => ($e['polarity'] ?? null) === 'AGAINST' || ($e['match_kind'] ?? null) === 'NO_MATCH') === []);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
exit(count($bledy) > 0 ? 1 : 0);
