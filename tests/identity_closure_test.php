<?php
declare(strict_types=1);
/**
 * Testy klasyfikacji ZAMKNIĘCIA kategorii: IdentityClosureClassifier (6 klas, akcje operatora) i CLI
 * scripts/manual/identity_closure_queue.php (tokeny specyfikacji, SKU dostawcy, słownik marek, suma = liczba produktów).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_closure_test.php
 * ZERO sieci / bazy / config. Nazwy produktów to realne przykłady z kategorii 322024 (2026-09-23).
 */

define('IDENTITY_CLOSURE_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_closure_queue.php';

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

$in = static fn(string $name, ?string $label = null, string $mfrClass = 'NO_MANUFACTURER', ?string $key = null, array $codes = [],
    ?string $verified = null, bool $brand = false): array => ['name' => $name, 'label' => $label, 'mfr_class' => $mfrClass,
    'manufacturer_key' => $key, 'verified_code' => $verified, 'candidate_codes' => $codes, 'brand_hit' => $brand, 'distributor_label' => identity_closure_is_distributor($label),
    'supplier_line' => identity_closure_supplier_line($name)];
$cls = static fn(array $p): string => IdentityClosureClassifier::classify($p)['class'] . '/' . (IdentityClosureClassifier::classify($p)['action'] ?? '-');

echo "== IdentityClosureClassifier\n";
foreach ([
    'K1 kod potwierdzony -> VERIFIED (bez akcji)' => [$in('Deye SUN-12K-SG05LP3-EU-SM2', 'Deye', 'BATCH', 'deye', ['SUN-12K-SG05LP3-EU-SM2'], 'SUN-12K-SG05LP3-EU-SM2'), 'VERIFIED_MANUFACTURER_MPN/-'],
    'K2 zestaw -> BUSINESS_DECISION_REQUIRED / DECIDE_BUNDLE' => [$in('GoodWe zestaw: falownik GW10KN-ET + 2 x LX D5.0-10', 'GoodWe', 'BUSINESS_DECISION_REQUIRED', null, ['GW10KN-ET']), 'BUSINESS_DECISION_REQUIRED/DECIDE_BUNDLE'],
    'K3 osprzęt linii EMS bez kodu -> OPERATOR_SET_CODE' => [$in('EMS Klema końcowa H=30mm, L=50mm, srebrna'), 'OPERATOR_SET_CODE/SET_OWN_CODE'],
    'K4 osprzęt z etykietą dystrybutora -> OPERATOR_SET_CODE' => [$in('Mostek trapezowy niski H-20mm L-675mm', 'Sklep Jelonek-dystrybutor'), 'OPERATOR_SET_CODE/SET_OWN_CODE'],
    'K5 osprzęt DB Invest -> OPERATOR_SET_CODE' => [$in('Ekierka 15st poziom H', 'DB Invest Energy', 'NOT_IN_REGISTRY'), 'OPERATOR_SET_CODE/SET_OWN_CODE'],
    'K6 osprzęt linii z kodem katalogowym -> REVIEW / REVIEW_MPN' => [$in('AERO Wspornik przedni alpejski A2.1 S10/S+', null, 'NO_MANUFACTURER', null, ['S10/S+']), 'REVIEW/REVIEW_MPN'],
    'K7 osprzęt bez marki i kodu -> NO_MPN_CANDIDATE / CONFIRM_NO_MPN' => [$in('Klema montażowa skrajna dla T=30mm, L=60mm ząbkowana'), 'NO_MPN_CANDIDATE/CONFIRM_NO_MPN'],
    'K8 osprzęt bez marki z kodem -> REVIEW / VERIFY_MANUFACTURER' => [$in('Złącze rozgałęzione MC4 XG-PV-T2 kpl', null, 'NO_MANUFACTURER', null, ['XG-PV-T2']), 'REVIEW/VERIFY_MANUFACTURER'],
    'K9 kabel marki (etykieta producenta) -> REVIEW / REVIEW_MPN, nie linia dostawcy' => [$in('Kabel przewód solarny 4mm² czarny Helukabel', 'HELUKABEL', 'NOT_IN_REGISTRY'), 'REVIEW/REVIEW_MPN'],
    'K10 kabel marki u dystrybutora (marka w nazwie) -> REVIEW' => [$in('Kabel przewód solarny 6mm² czarny HELUKABEL', 'Sklep Jelonek-dystrybutor', 'NO_MANUFACTURER', null, [], null, true), 'REVIEW/REVIEW_MPN'],
    'K11 producent zweryfikowany, kod niepotwierdzony -> REVIEW_MPN' => [$in('Jinko JKM500N-60HL4-V 500W', 'Jinko', 'BATCH', 'jinko', ['JKM500N-60HL4-V']), 'REVIEW/REVIEW_MPN'],
    'K12 producent spoza rejestru z kodem -> VERIFY_MANUFACTURER' => [$in('FoxESS T15-G3, 2MPPT, Wifi, falownik', 'FoxESS', 'NOT_IN_REGISTRY', null, ['T15-G3']), 'REVIEW/VERIFY_MANUFACTURER'],
    'K13 panel marki bez kodu -> REVIEW_MPN' => [$in('Panel Astronergy 410W czarna rama', 'Astronergy', 'NOT_IN_REGISTRY'), 'REVIEW/REVIEW_MPN'],
    'K14 urządzenie marki spoza słownika -> VERIFY_MANUFACTURER' => [$in('Panel Hanover Solar 445W bifacial srebrna rama'), 'REVIEW/VERIFY_MANUFACTURER'],
    'K15 brak marki, kodu i typu -> UNKNOWN' => [$in('Coś bez opisu'), 'UNKNOWN/REVIEW_MPN'],
    'K16 akcesorium producenta zweryfikowanego (podstawa GoodWe) -> REVIEW, nie osprzęt dystrybutora' => [$in('GoodWe podstawa montażowa do Lynx Home D', 'GoodWe', 'BATCH', 'goodwe'), 'REVIEW/REVIEW_MPN'],
    // priorytety reguł, których nie przypinały K1-K16 (review testów NB1-NB3)
    'K20 zestaw osprzętu dystrybutora -> BUSINESS przed OPERATOR_SET_CODE' => [$in('Zestaw konstrukcja gruntowa 10 paneli', 'Sklep Jelonek-dystrybutor', 'BUSINESS_DECISION_REQUIRED'), 'BUSINESS_DECISION_REQUIRED/DECIDE_BUNDLE'],
    'K21 urządzenie u dystrybutora (nie osprzęt) -> REVIEW, nie OPERATOR_SET_CODE' => [$in('Panel 445W bifacial srebrna rama', 'Sklep Jelonek-dystrybutor'), 'REVIEW/VERIFY_MANUFACTURER'],
    'K22 pusty verified_code -> nie VERIFIED' => [$in('Deye SUN-12K-SG05LP3-EU-SM2', 'Deye', 'BATCH', 'deye', ['SUN-12K-SG05LP3-EU-SM2'], ''), 'REVIEW/REVIEW_MPN'],
    'K23 linia dostawcy z etykietą marki -> nie OPERATOR_SET_CODE' => [$in('EMS Profil montażowy 45', 'Hyundai Solar', 'NOT_IN_REGISTRY'), 'REVIEW/REVIEW_MPN'],
] as $opis => [$p, $exp]) {
    sprawdz($opis, $cls($p) === $exp, $cls($p));
}
sprawdz('K24 brak oficjalnego dokumentu -> reason nie twierdzi, że kod sprawdzono (review kodu NB4)', str_contains(IdentityClosureClassifier::classify(
    $in('Trina TSM-NEG9R.28 455W', 'Trina Solar', 'NO_OFFICIAL_DOCUMENT', 'trina', ['TSM-NEG9R.28']))['reason'], 'brak oficjalnego dokumentu'));
sprawdz('K17 każda klasa z listy CLASSES', count(IdentityClosureClassifier::CLASSES) === 6);
sprawdz('K18 prefiks linii (CLI) rozpoznany także w `[KG-DPH 4X3 "L"]` i `NOWY - EMS`, nie w środku nazwy', identity_closure_supplier_line('[KG-DPH 4X3 "L"] KG Stół')
    && identity_closure_supplier_line('NOWY - EMS Profil') && !identity_closure_supplier_line('Klema EMS'));
sprawdz('K19 lib nie zna prefiksów linii dostawcy (review architektury)', !method_exists(IdentityClosureClassifier::class, 'hasSupplierLinePrefix')
    && !str_contains((string) file_get_contents(__DIR__ . '/../lib/identity/adapter/IdentityClosureClassifier.php'), 'CARPORT'));

echo "== grupy A-F produktów bez producenta\n";
foreach ([
    'N1 etykieta marki -> brak grupy (null)' => [$in('Panel Jinko 500W', 'Jinko', 'BATCH', 'jinko'), null],
    'N2 zestaw bez producenta -> E_KIT' => [$in('Zestaw fotowoltaiczny 10 kWp na grunt', 'Sklep Jelonek-dystrybutor', 'BUSINESS_DECISION_REQUIRED'), 'E_KIT'],
    'N3 marka w nazwie bez etykiety -> A_BRAND_NO_METADATA' => [$in('Złącze Stäubli MC4-EVO 1500V', null, 'NO_MANUFACTURER', null, [], null, true), 'A_BRAND_NO_METADATA'],
    'N4 urządzenie bez marki w słowniku -> A_BRAND_NO_METADATA' => [$in('Panel Hanover Solar 445W bifacial'), 'A_BRAND_NO_METADATA'],
    'N5 linia dostawcy -> C_OWN_DISTRIBUTOR' => [$in('EMS Klema końcowa H=40mm, L=50mm'), 'C_OWN_DISTRIBUTOR'],
    'N6 etykieta dystrybutora -> C_OWN_DISTRIBUTOR' => [$in('Ekierka 15st poziom H', 'DB Invest Energy', 'NOT_IN_REGISTRY'), 'C_OWN_DISTRIBUTOR'],
    'N7 generyczne złącze -> B_GENERIC_ACCESSORY' => [$in('Złącze MC4 potrójny rozdzielacz Y3'), 'B_GENERIC_ACCESSORY'],
    'N8 element montażowy -> D_COMMODITY' => [$in('Profil 40x40 L=3600 mm na śrubę sześciokątną'), 'D_COMMODITY'],
    'N9 reszta -> F_UNCLEAR' => [$in('Coś bez opisu'), 'F_UNCLEAR'],
    'N10 urządzenie + słowo osprzętu (podstawa do akumulatora) bez marki -> nie A' => [$in('Podstawa montażowa do akumulatora'), 'D_COMMODITY'],
] as $opis => [$p, $exp]) {
    $g = IdentityClosureClassifier::noProducerGroup($p);
    sprawdz($opis, $g === $exp, var_export($g, true));
}

echo "== zestawy (isKit) po closure\n";
sprawdz('Z1 „EMS Kompletna klema" to NIE zestaw (przymiotnik)', !IdentityNameGuards::isKit('EMS Kompletna klema środkowa H=35/40, L=50mm'));
sprawdz('Z2 „Komplet konstrukcji" / „komplet męskie+żeńskie" to zestaw (rzeczownik)', IdentityNameGuards::isKit('Komplet konstrukcji dwupodporowej')
    && IdentityNameGuards::isKit('Złącze MC4 konektor komplet męskie+żeńskie 1500V'));

echo "== CLI: tokeny specyfikacji, SKU, marki\n";
foreach (['L=50MM', 'H-40MM', 'H=12/5MM', '6MM2', '2MPPT', '15STOPNI', '3-FAZOWY', '40X40X3-', 'L59X59X3', 'C140X70X3', '40CMX40CM', 'IP65',
    'LIFEPO4', 'LIFEP04', 'H1Z2Z2', 'H1Z2Z2-K', 'H07V-K', 'L-2200', 'H-100MM', 'T=30MM'] as $t) {
    sprawdz("T1 specyfikacja: {$t}", preg_match(IDENTITY_CLOSURE_SPEC_TOKEN, $t) === 1);
}
foreach (['GW12K-ET-20', 'T15-G3', 'H3-10.0-E', 'HIT-H445LE-FB', 'S10/S+', 'TP11', 'LUNA2000-5-E0', 'XG-PV-T2', 'T-1', 'B-4', 'H5G', 'H3PRO'] as $t) {
    sprawdz("T2 kod, nie specyfikacja: {$t}", preg_match(IDENTITY_CLOSURE_SPEC_TOKEN, $t) !== 1);
}
$c = static fn(string $src, string $k, ?string $rej = null): array => ['candidate_source' => $src, 'candidate_key' => $k, 'candidate_code' => $k,
    'raw_value' => $k, 'rejection_reason' => $rej];
$cands = [$c('local_sku', 'CSHV2+'), $c('name_token', 'L=50MM'), $c('name_token', 'S10/S+'), $c('name_token', 'X-1', 'SIZE_ONLY')];
sprawdz('T3 SKU dostawcy nie jest kodem klasy (podawany osobno)', identity_closure_codes('AERO Wspornik S10/S+ L=50mm', $cands) === ['S10/S+']
    && identity_closure_supplier_sku($cands) === 'CSHV2+');
$bw = identity_closure_brand_words(['1' => 'Sklep Jelonek-dystrybutor', '2' => 'DB Invest Energy', '3' => 'Hyundai Solar', '4' => 'Ja Solar', '5' => 'Trina Solar']);
sprawdz('T4 słownik marek: bez dystrybutorów, fraza + pierwszy wyraz, bez ogólnego „solar"', !in_array('sklep jelonek-dystrybutor', $bw, true)
    && !in_array('db invest energy', $bw, true) && in_array('hyundai', $bw, true) && in_array('ja solar', $bw, true) && !in_array('solar', $bw, true)
    && in_array('kstar', $bw, true), json_encode($bw));
sprawdz('T4b LIVE closure: kabel marki ELPAR u dystrybutora = marka (jak HELUKABEL), nie osprzęt dystrybutora',
    identity_closure_brand_hit('Kabel przewód solarny 6mm² czarny ELPAR', $bw));
sprawdz('T5 dopasowanie marki jako słowa', identity_closure_brand_hit('Panel Ja Solar 500W', $bw) && !identity_closure_brand_hit('Panel Jasolar500', ['ja solar']));

echo "== CLI: przebieg na danych w pamięci (suma = liczba produktów kategorii)\n";
$sig = static fn(string $t): array => ['type' => $t, 'ref' => 'x', 'checked_at' => '2026-09-23'];
$reg = ManufacturerRegistry::fromArray(['schema' => 'manufacturer_sources/v1', 'non_manufacturer_labels' => ['Sklep Jelonek-dystrybutor'], 'manufacturers' => [
    ['key' => 'goodwe', 'canonical_name' => 'GoodWe', 'supplier_producer_labels' => ['GoodWe'], 'brand_tokens' => ['GOODWE'],
        'official_domains' => [['domain' => 'goodwe.com', 'hosts' => ['en.goodwe.com'], 'signals' => [$sig('wikidata_p856'), $sig('printed_in_datasheet')]]],
        'documents' => [['url' => 'https://en.goodwe.com/et.pdf', 'found_via' => 'w']]],
]]);
$prod = static fn(int $id, int $pid, string $name, string $cat = '322024'): array => ['id' => $id, 'shoper_product_id' => 1000 + $id,
    'availability_status' => 'available', 'allegro_category_id' => $cat,
    'raw_json' => json_encode(['producer_id' => $pid, 'code' => 'SKU-' . $id, 'translations' => ['pl_PL' => ['name' => $name]]])];
$products = [
    $prod(1, 7, 'GoodWe GW12K-ET-20 G2, AFCI, falownik hybrydowy'),
    $prod(2, 7, 'GoodWe zestaw: falownik GW10KN-ET + bateria'),
    $prod(3, 0, 'EMS Klema końcowa H=40mm, L=50mm'),
    $prod(4, 9, 'Mostek trapezowy niski H-20mm L-675mm'),
    $prod(5, 0, 'Klema montażowa skrajna dla T=30mm'),
    $prod(6, 11, 'FoxESS T15-G3, 2MPPT, Wifi, falownik'),
    $prod(7, 7, 'GoodWe GW12K-ET-20 inna kategoria', '46107'),
];
$res = identity_closure_run('322024', $products, ['7' => 'GoodWe', '9' => 'Sklep Jelonek-dystrybutor', '11' => 'FoxESS'], $reg,
    [['product_id' => 1, 'code' => 'GW12K-ET-20', 'candidate_key' => 'GW12K-ET-20', 'source_url' => 'https://en.goodwe.com/et.pdf', 'document_hash' => str_repeat('a', 64),
        'tier' => 'A', 'is_official_source' => 1],
     // wiersze NIEWIARYGODNE (review architektury): nieoficjalne źródło, tier B, brak kodu -> NIE dają VERIFIED
     ['product_id' => 6, 'code' => 'T15-G3', 'candidate_key' => 'T15-G3', 'source_url' => 'https://x.example/t.pdf', 'document_hash' => str_repeat('b', 64), 'tier' => 'A', 'is_official_source' => 0],
     ['product_id' => 6, 'code' => 'T15-G3', 'candidate_key' => 'T15-G3', 'source_url' => 'https://x.example/t.pdf', 'document_hash' => str_repeat('b', 64), 'tier' => 'B', 'is_official_source' => 1],
     ['product_id' => 6, 'source_url' => 'https://x.example/t.pdf', 'document_hash' => str_repeat('b', 64), 'tier' => 'A', 'is_official_source' => 1]]);
$byId = array_column($res['rows'], 'classification', 'product_id');
sprawdz('R1 suma klas = liczba produktów kategorii (6; inna kategoria pominięta)', array_sum($res['counts']) === 6 && count($res['rows']) === 6);
sprawdz('R2 klasy: 1 VERIFIED, 2 zestaw, 3 linia EMS, 4 dystrybutor, 5 bez marki, 6 producent spoza rejestru', $byId === [1 => 'VERIFIED_MANUFACTURER_MPN',
    2 => 'BUSINESS_DECISION_REQUIRED', 3 => 'OPERATOR_SET_CODE', 4 => 'OPERATOR_SET_CODE', 5 => 'NO_MPN_CANDIDATE', 6 => 'REVIEW'], json_encode($byId));
$r6 = array_values(array_filter($res['rows'], static fn(array $r): bool => $r['product_id'] === 6))[0];
sprawdz('R3 rekord kolejki: kod-kandydat, SKU, akcja VERIFY_MANUFACTURER, bez wymyślonego kodu', $r6['candidate_codes'] === ['T15-G3']
    && $r6['supplier_sku'] === 'SKU-6' && $r6['suggested_operator_action'] === 'VERIFY_MANUFACTURER' && $r6['verified_code'] === null, json_encode($r6));
$r1 = array_values(array_filter($res['rows'], static fn(array $r): bool => $r['product_id'] === 1))[0];
sprawdz('R4 VERIFIED niesie kod i źródło evidence', $r1['verified_code'] === 'GW12K-ET-20' && str_contains((string) $r1['evidence_source'], 'https://en.goodwe.com/et.pdf'));
sprawdz('R4b grupy A-F: tylko produkty bez producenta urządzenia (3 linia, 4 dystrybutor, 5 bez marki); suma zgodna',
    array_column($res['rows'], 'no_producer_group', 'product_id') === [1 => null, 2 => null, 3 => 'C_OWN_DISTRIBUTOR', 4 => 'C_OWN_DISTRIBUTOR',
        5 => 'D_COMMODITY', 6 => null] && $res['no_producer_groups'] === ['C_OWN_DISTRIBUTOR' => ['OPERATOR_SET_CODE' => 2],
        'D_COMMODITY' => ['NO_MPN_CANDIDATE' => 1]], json_encode($res['no_producer_groups']));
// review kodu NB1: evidence z innego przebiegu / starszych reguł (kod dziś PARTIAL) nie daje VERIFIED
$stale = identity_closure_run('322024', [$prod(8, 7, 'GoodWe GW12K-ET-20 Pro, falownik hybrydowy')], ['7' => 'GoodWe'], $reg,
    [['product_id' => 8, 'code' => 'GW12K-ET-20', 'candidate_key' => 'GW12K-ET-20', 'source_url' => 'https://en.goodwe.com/et.pdf',
        'document_hash' => str_repeat('a', 64), 'tier' => 'A', 'is_official_source' => 1]]);
sprawdz('R6 evidence niezwiązany z bieżącym kandydatem (kod PARTIAL: `… Pro`) -> nie VERIFIED', $stale['rows'][0]['classification'] === 'REVIEW'
    && $stale['rows'][0]['verified_code'] === null, json_encode($stale['rows'][0]));
$src = (string) file_get_contents(__DIR__ . '/../scripts/manual/identity_closure_queue.php');
sprawdz('R5 kod: bez sieci, bazy, config.php, zapisów SQL', preg_match('/(require|include)[^;]*config\.php/', $src) !== 1 && !str_contains($src, 'new Db(')
    && !str_contains($src, 'curl_') && !str_contains($src, 'PdfHttpFetcher') && preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/', $src) !== 1);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
