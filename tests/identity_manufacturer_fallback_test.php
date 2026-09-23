<?php
declare(strict_types=1);
/**
 * Testy fallbacku MPN z oficjalnych dokumentów producenta: PdfTableCellJoiner (pdfnorm-v2), ManufacturerRegistry
 * (weryfikacja domen, hosty, rozpoznanie producenta), IdentityNameGuards (zestawy, odwołania kompatybilności),
 * OfficialManufacturerPdfSource (allowlista hostów, cache, zatrzymanie per host) i CLI identity_manufacturer_dryrun.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_manufacturer_fallback_test.php
 * ZERO sieci / bazy / config: fetch i ekstrakcja są fake; fragmenty tekstu -layout skopiowane z realnych
 * datasheetów Deye (2026-09-23) wyłącznie w zakresie wiersza „Model".
 */

define('IDENTITY_MFR_DRYRUN_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_manufacturer_dryrun.php';
require_once __DIR__ . '/../lib/identity/evidence/PdfTableCellJoiner.php';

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

echo "== PdfTableCellJoiner (pdfnorm-v2)\n";
$sm2 = str_repeat(' ', 0) . "Model" . str_repeat(' ', 46) . "SUN-3K-SG05 SUN-4K-SG05 SUN-5K-SG05 SUN-6K-SG05 SUN-8K-SG05 SUN-10K-SG05 SUN-12K-SG05\n"
    . str_repeat(' ', 51) . "LP3-EU-SM2 LP3-EU-SM2 LP3-EU-SM2 LP3-EU-SM2 LP3-EU-SM2 LP3-EU-SM2 LP3-EU-SM2\n";
$j = PdfTableCellJoiner::joinedTokens($sm2);
sprawdz('J1 Deye SM2 (dryf w lewo): 7 pełnych kodów', count(array_intersect($j, ['SUN-3K-SG05LP3-EU-SM2', 'SUN-12K-SG05LP3-EU-SM2'])) === 2 && count($j) === 7,
    json_encode($j));
$bm4 = "Model" . str_repeat(' ', 46) . "SUN-29.9K-SG01HP3 SUN-30K-SG01HP3 SUN-35K-SG01HP3 SUN-40K-SG01HP3 SUN-50K-SG01HP3\n\n"
    . str_repeat(' ', 51) . "-EU-BM3    -EU-BM3    -EU-BM3                        -EU-BM4                       -EU-BM4\n";
$j = PdfTableCellJoiner::joinedTokens($bm4);
sprawdz('J2 Deye BM4 (kontynuacja od „-", pusta linia między, dryf w prawo): kody BM3/BM4', in_array('SUN-50K-SG01HP3-EU-BM4', $j, true)
    && in_array('SUN-29.9K-SG01HP3-EU-BM3', $j, true), json_encode($j));
sprawdz('J3 linia B z prozą (nie tylko fragmenty) -> brak sklejeń', PdfTableCellJoiner::joinedTokens("SUN-12K-SG05 SUN-10K-SG05\nLP3-EU-SM2 oraz tekst\n") === []);
sprawdz('J4 pierwsza kolumna niewyrównana (> 2 znaki) -> brak sklejeń', PdfTableCellJoiner::joinedTokens("SUN-12K-SG05\n     LP3-EU-SM2\n") === []);
sprawdz('J5 różna liczność kolumn (B dłuższa niż ogon A-fragmentów) -> brak sklejeń',
    PdfTableCellJoiner::joinedTokens("Model SUN-12K-SG05\n      LP3-EU-SM2 LP3-EU-SM2\n") === []);
sprawdz('J6 token A przed ogonem nachodzi na B -> brak sklejeń', PdfTableCellJoiner::joinedTokens("Model-dlugi SUN-12K-SG05\n   LP3-EU-SM2\n") === []);
sprawdz('J7 sklejenie bez litery+cyfry pominięte', PdfTableCellJoiner::joinedTokens("AB\nCD\n") === []);
foreach (['liczby (Weight)' => '25                  27', 'IP65' => 'IP65                IP65', 'L-N-PE (bez cyfry)' => 'L-N-PE              L-N-PE',
    'zakres z jednostką (J10)' => '150-850V            150-850V', 'zakres ujemny (J10)' => '-25-60C             -25-60C'] as $opis => $row) {
    $jj = PdfTableCellJoiner::joinedTokens("Model                 SUN-5K-SG04LP3-EU   SUN-6K-SG04LP3-EU\n                      {$row}\n");
    sprawdz("J9 wiersz specyfikacji pod Model ({$opis}) nie jest kontynuacją -> brak sklejeń (review R1)", $jj === [], json_encode($jj));
}
$j = PdfTableCellJoiner::joinedTokens("Model  SUN-40K-SG01HP3 RS485/RS232/CAN 3/2+2+2\n       -EU-BM4         GPRS/WIFI/LAN(optional) Tracker\n");
// Linia z prozą / wersalikami bez cyfr (`GPRS/WIFI/LAN(optional)`, `Tracker`) nie jest kontynuacją kodu => para odrzucona
// w całości; śmieciowe sklejenia (`…LAN(optional)`) nie trafiają do tekstu (regresja „optional" w oknie kontekstu).
// Kody BM4 skleja J2 (linia wyłącznie z kontynuacjami).
sprawdz('J8 linia z prozą obok kontynuacji -> brak sklejeń (żadnego śmiecia w tekście)', $j === [], json_encode($j));

echo "== ManufacturerRegistry\n";
$sig = static fn(string $t): array => ['type' => $t, 'ref' => 'x', 'checked_at' => '2026-09-23'];
$base = ['schema' => 'manufacturer_sources/v1', 'non_manufacturer_labels' => ['Sklep Jelonek-dystrybutor'], 'manufacturers' => [
    ['key' => 'goodwe', 'canonical_name' => 'GoodWe', 'supplier_producer_labels' => ['GoodWe'], 'brand_tokens' => ['GOODWE'],
        'official_domains' => [['domain' => 'goodwe.com', 'hosts' => ['en.goodwe.com', 'goodwe.com.evil.example', 'evilgoodwe.com'],
            'signals' => [$sig('wikidata_p856'), $sig('printed_in_datasheet')]]],
        'documents' => [
            ['url' => 'https://en.goodwe.com/ds.pdf', 'found_via' => 'websearch'],
            ['url' => 'https://evil.example/ds.pdf', 'found_via' => 'websearch'],
            ['url' => 'http://en.goodwe.com/plain.pdf', 'found_via' => 'websearch'],
            ['url' => 'https://en.goodwe.com/q.pdf?x=1', 'found_via' => 'websearch'],
            ['url' => 'https://en.goodwe.com/noprov.pdf'],
        ]],
    ['key' => 'onesig', 'canonical_name' => 'OneSignal', 'supplier_producer_labels' => ['OneSig'], 'brand_tokens' => ['ONESIG'],
        'official_domains' => [['domain' => 'onesig.com', 'hosts' => ['www.onesig.com'], 'signals' => [$sig('tls_ov_org'), $sig('tls_ov_org')]]],
        'documents' => [['url' => 'https://www.onesig.com/ds.pdf', 'found_via' => 'websearch']]],
    ['key' => 'huawei', 'canonical_name' => 'Huawei', 'supplier_producer_labels' => ['Huawei'], 'brand_tokens' => ['HUAWEI'],
        'official_domains' => [['domain' => 'huawei.com', 'hosts' => ['solar.huawei.com'], 'signals' => [$sig('wikidata_p856'), $sig('tls_ov_org')]]],
        'documents' => [['url' => 'https://solar.huawei.com/a.pdf', 'found_via' => 'websearch']]],
]];
$reg = ManufacturerRegistry::fromArray($base);
$reasons = array_count_values(array_column($reg->rejected(), 'reason'));
sprawdz('M1 domena z >= 2 typami sygnałów = VERIFIED', $reg->domainStatus()['goodwe']['goodwe.com'] === true);
sprawdz('M2 dwa sygnały TEGO SAMEGO typu = NOT VERIFIED (hosty i dokumenty odrzucone)', $reg->domainStatus()['onesig']['onesig.com'] === false
    && $reg->officialHosts('onesig') === [] && $reg->documents('onesig') === []);
sprawdz('M3 host spoza domeny (sufiks/przedrostek) odrzucony', $reg->officialHosts('goodwe') === ['en.goodwe.com'] && ($reasons['HOST_NOT_UNDER_DOMAIN'] ?? 0) === 2,
    json_encode($reg->officialHosts('goodwe')));
sprawdz('M4 dokumenty: tylko https + host zweryfikowany + bez query + z provenance', array_column($reg->documents('goodwe'), 'url') === ['https://en.goodwe.com/ds.pdf']
    && ($reasons['DOCUMENT_HOST_NOT_VERIFIED'] ?? 0) === 4 && ($reasons['DOCUMENT_WITHOUT_PROVENANCE'] ?? 0) === 1, json_encode($reasons));
sprawdz('M5 allHosts = suma zweryfikowanych', $reg->allHosts() === ['en.goodwe.com', 'solar.huawei.com']);
$bad = $base;
$bad['manufacturers'][1]['official_domains'][0]['signals'] = [$sig('tls_ov_org'), ['type' => 'wikidata_p856', 'ref' => '', 'checked_at' => '2026-09-23']];
sprawdz('M6 sygnał z pustym ref się nie liczy', ManufacturerRegistry::fromArray($bad)->domainStatus()['onesig']['onesig.com'] === false);
$m = '';
try {
    ManufacturerRegistry::fromArray(['schema' => 'x', 'manufacturers' => []]);
} catch (InvalidArgumentException $e) {
    $m = $e->getMessage();
}
sprawdz('M7 zły schemat -> odmowa', $m !== '');
$r = $reg->resolve('GoodWe', 'GoodWe GW12K-ET-20 G2');
sprawdz('M8 etykieta dostawcy -> producent (SUPPLIER_PRODUCER_LABEL)', $r['key'] === 'goodwe' && $r['via'] === 'SUPPLIER_PRODUCER_LABEL');
sprawdz('M9 etykieta X + token marki Y w nazwie -> CONFLICT', $reg->resolve('GoodWe', 'GoodWe + Huawei zestaw')['reason'] === 'CONFLICT');
sprawdz('M10 brak etykiety -> token marki (osobne słowo)', $reg->resolve(null, 'HUAWEI SUN2000-10K-MAP0')['via'] === 'BRAND_TOKEN');
sprawdz('M11 token marki jako część słowa nie liczy się', $reg->resolve(null, 'SUPERHUAWEIX 10K')['reason'] === 'NONE');
sprawdz('M12 etykieta dystrybutora -> token marki', $reg->resolve('Sklep Jelonek-dystrybutor', 'Huawei LUNA2000-5-E0')['key'] === 'huawei');
sprawdz('M13 dwie marki bez etykiety -> AMBIGUOUS', $reg->resolve(null, 'GoodWe i Huawei')['reason'] === 'AMBIGUOUS');
sprawdz('M14 etykieta nieznana rejestrowi -> NOT_IN_REGISTRY (bez zgadywania po nazwie)', $reg->resolve('Dyness', 'Dyness + HUAWEI')['reason'] === 'NOT_IN_REGISTRY');
$real = ManufacturerRegistry::fromArray(json_decode((string) file_get_contents(__DIR__ . '/../lib/identity/data/manufacturer_sources.json'), true));
sprawdz('M15 rejestr w repo: 0 odrzuceń, każdy dokument na zweryfikowanym hoście', $real->rejected() === [] && $real->allHosts() !== []);
// Rejestr = allowlista requestów wychodzących: każda zmiana hostów musi świadomie zaktualizować ten snapshot (review NB-1).
sprawdz('M16 snapshot allowlisty hostów rejestru', $real->allHosts() === ['en.goodwe.com', 'fr.goodwe.com', 'solar.huawei.com', 'static.longi.com',
    'static.trinasolar.com', 'www.deyeinverter.com', 'www.jinkosolar.com', 'www.longi.com', 'www.trinasolar.com'], json_encode($real->allHosts()));

echo "== IdentityNameGuards\n";
foreach (['Zestaw Deye 10HP, Zineric F1 10,24kwh, Zineric Wind T-1', 'Goodwe Lynx zestaw: moduł bateryjny LX D5.0-10 V2',
    'NOWY - GoodWe kit: GW10KN-ET Plus', 'NOWY - Set: Energy Storage Dyness Tower T10', 'Komplet montażowy'] as $n) {
    sprawdz("G1 zestaw: {$n}", IdentityNameGuards::isKit($n));
}
foreach (['Deye SUN-12K-SG05LP3-EU-SM2', 'Magazyn Energii Huawei LUNA2000-10-S0 // (BMS + 2x akumulator)', 'Settings SUNSET-10',
    'Sofar SET-10K falownik', 'Solar-Kit 5kW', 'Zestawienie cen'] as $n) {
    sprawdz("G2 nie zestaw: {$n}", !IdentityNameGuards::isKit($n));
}
$c = static fn(string $k, string $raw, string $src = 'name_token'): array => ['candidate_source' => $src, 'candidate_key' => $k, 'raw_value' => $raw];
sprawdz('G3 kod po „do" = odwołanie kompatybilności', IdentityNameGuards::compatReferenced('KStar przewody do połączenia falownika KAC50 z Akumulatorem BCM100',
    [$c('KAC50', 'KAC50'), $c('BCM100', 'BCM100')]) === ['KAC50', 'BCM100']);
sprawdz('G4 kod przed znacznikiem nie jest odwołaniem', IdentityNameGuards::compatReferenced('Deye SUN-6K-SG04LP3-EU, 3PH hybrid inverter, LV - 48V do domu',
    [$c('SUN-6K-SG04LP3-EU', 'SUN-6K-SG04LP3-EU')]) === []);
sprawdz('G5 local_sku nie jest oceniane', IdentityNameGuards::compatReferenced('Kabel do X-100', [$c('X-100', 'X-100', 'local_sku')]) === []);
sprawdz('G6 bez znacznika -> brak', IdentityNameGuards::compatReferenced('Huawei LUNA2000-5-E0', [$c('LUNA2000-5-E0', 'LUNA2000-5-E0')]) === []);
sprawdz('G8 LIVE: `D5.0-10` po `LX ` = końcówka kodu ze spacją (PARTIAL)', IdentityNameGuards::partialSpacedCodes(
    'Goodwe Lynx moduł bateryjny LX D5.0-10 V2 o mocy 5kWh z BMS, HV', [$c('D5.0-10', 'D5.0-10'), $c('V2', 'V2')]) === ['D5.0-10']);
sprawdz('G9 `2000-40KTL-M3` po `SUN ` = PARTIAL', IdentityNameGuards::partialSpacedCodes('HUAWEI SUN 2000-40KTL-M3 bez WiFi',
    [$c('2000-40KTL-M3', '2000-40KTL-M3')]) === ['2000-40KTL-M3']);
sprawdz('G10 poprzedzony marką / słowem / cyfrą nie jest PARTIAL', IdentityNameGuards::partialSpacedCodes(
    'Deye SUN-6K-SG04LP3-EU; GoodWe ET PLUS+ GW8KN-ET; MUST 3F PH11-5KL3-EU; Falownik GW12K-ET-20',
    [$c('SUN-6K-SG04LP3-EU', 'SUN-6K-SG04LP3-EU'), $c('GW8KN-ET', 'GW8KN-ET'), $c('PH11-5KL3-EU', 'PH11-5KL3-EU'), $c('GW12K-ET-20', 'GW12K-ET-20')]) === []);
sprawdz('G12 LIVE closure: modyfikator wariantu po kodzie (`SE-F5 Pro-C`, `SE-G5.1 PRO-B`) = PARTIAL',
    IdentityNameGuards::partialSpacedCodes('Deye SE-F5 Pro-C, akumulator 5,12kWh', [$c('SE-F5', 'SE-F5')]) === ['SE-F5']
    && IdentityNameGuards::partialSpacedCodes('Magazyn energii DEYE SE-G5.1 PRO-B, 5,1kWh LV', [$c('SE-G5.1', 'SE-G5.1')]) === ['SE-G5.1']);
sprawdz('G13 `G2` po kodzie NIE jest modyfikatorem wariantu (GoodWe `GW12K-ET-20 G2` = oficjalny model)',
    IdentityNameGuards::partialSpacedCodes('GoodWe GW12K-ET-20 G2, AFCI', [$c('GW12K-ET-20', 'GW12K-ET-20')]) === []);
sprawdz('G11 skróty AC/DC/HV/LV/PV przed kodem nie czynią go PARTIAL (review R4)', IdentityNameGuards::partialSpacedCodes(
    'GoodWe AC GW5000-EH; Bateria HV DL5.0C-PRO-EU', [$c('GW5000-EH', 'GW5000-EH'), $c('DL5.0C-PRO-EU', 'DL5.0C-PRO-EU')]) === []);
sprawdz('G7 „dom" / „dlatego" nie są znacznikiem (granice słowa)', IdentityNameGuards::compatReferenced('Magazyn domowy dlatego X-100',
    [$c('X-100', 'X-100')]) === []);

echo "== OfficialManufacturerPdfSource\n";
$regS = ManufacturerRegistry::fromArray(['schema' => 'manufacturer_sources/v1', 'manufacturers' => [
    ['key' => 'goodwe', 'official_domains' => [['domain' => 'goodwe.com', 'hosts' => ['en.goodwe.com', 'fr.goodwe.com'],
        'signals' => [$sig('wikidata_p856'), $sig('printed_in_datasheet')]]],
        'documents' => [['url' => 'https://en.goodwe.com/b.pdf', 'found_via' => 'w'], ['url' => 'https://en.goodwe.com/a.pdf', 'found_via' => 'w'],
            ['url' => 'https://fr.goodwe.com/c.pdf', 'found_via' => 'w']]],
]]);
$pdf = '%PDF-1.4 x';
$calls = [];
$fetch = static function (string $u) use (&$calls, $pdf): array {
    $calls[] = $u;

    return ['status' => 'OK', 'http_code' => 200, 'bytes' => $pdf, 'sha256' => hash('sha256', $pdf), 'size' => strlen($pdf)];
};
$extract = static fn(string $b): array => ['status' => 'OK', 'text' => 'GW12K-ET-20', 'joined' => 1];
$sleeps = [];
$sleep = static function (int $ms) use (&$sleeps): void {
    $sleeps[] = $ms;
};
$src = new OfficialManufacturerPdfSource($regS, $fetch, $extract, $sleep, 2000);
$d1 = $src->documentsFor(['id' => 1, 'manufacturer_key' => 'goodwe']);
$d2 = $src->documentsFor(['id' => 2, 'manufacturer_key' => 'goodwe']);
sprawdz('S1 3 dokumenty, posortowane po URL, typ manufacturer_datasheet, official=1', array_column($d1, 'source_url') === ['https://en.goodwe.com/a.pdf',
    'https://en.goodwe.com/b.pdf', 'https://fr.goodwe.com/c.pdf'] && $d1[0]['source_type'] === 'manufacturer_datasheet' && $d1[0]['is_official_source'] === 1);
sprawdz('S2 cache: drugi produkt bez nowych requestów (3 pobrania łącznie)', count($calls) === 3 && $d1 === $d2);
sprawdz('S3 throttle przed każdym pobraniem poza pierwszym', $sleeps === [2000, 2000]);
sprawdz('S4 metoda z komórkami gdy joined>0; hash = sha256 bajtów', $d1[0]['extraction_method'] === 'pdftotext+cells' && $d1[0]['document_hash'] === hash('sha256', $pdf));
sprawdz('S5 produkt bez manufacturer_key -> 0 dokumentów, 0 requestów', $src->documentsFor(['id' => 3]) === [] && count($calls) === 3);
$calls = [];
$seq = ['https://en.goodwe.com/a.pdf' => 'FORBIDDEN'];
$halt = static function (string $u) use (&$calls, $seq, $pdf): array {
    $calls[] = $u;
    $st = $seq[$u] ?? 'OK';

    return ['status' => $st, 'http_code' => $st === 'OK' ? 200 : 403, 'bytes' => $st === 'OK' ? $pdf : null, 'sha256' => $st === 'OK' ? hash('sha256', $pdf) : null,
        'size' => $st === 'OK' ? strlen($pdf) : 0];
};
$src = new OfficialManufacturerPdfSource($regS, $halt, $extract, $sleep, 0);
$d = $src->documentsFor(['id' => 1, 'manufacturer_key' => 'goodwe']);
sprawdz('S6 403 na hoście -> host zatrzymany; kolejny dokument z niego bez requestu; inny host działa',
    $calls === ['https://en.goodwe.com/a.pdf', 'https://fr.goodwe.com/c.pdf'] && $src->haltedHosts() === ['en.goodwe.com' => 'FORBIDDEN'], json_encode($calls));
sprawdz('S7 dokument z zatrzymanego hosta = tekst pusty bez hasha (UNAVAILABLE, nie NOT_FOUND)', $d[1]['source_url'] === 'https://en.goodwe.com/b.pdf'
    && $d[1]['text'] === '' && $d[1]['document_hash'] === null);
$calls = [];
$fail = static function (string $u) use (&$calls): array {
    $calls[] = $u;

    return ['status' => 'HTTP_NOT_200', 'http_code' => 404, 'bytes' => null, 'sha256' => null, 'size' => 0];
};
$regF = ManufacturerRegistry::fromArray(['schema' => 'manufacturer_sources/v1', 'manufacturers' => [
    ['key' => 'goodwe', 'official_domains' => [['domain' => 'goodwe.com', 'hosts' => ['en.goodwe.com'], 'signals' => [$sig('wikidata_p856'), $sig('tls_ov_org')]]],
        'documents' => array_map(static fn(int $i): array => ['url' => "https://en.goodwe.com/{$i}.pdf", 'found_via' => 'w'], range(1, 5))],
]]);
$src = new OfficialManufacturerPdfSource($regF, $fail, $extract, $sleep, 0);
$src->documentsFor(['id' => 1, 'manufacturer_key' => 'goodwe']);
// run B+C (review kodu REQUIRED 2): martwy link (404) to błąd DOKUMENTU, nie hosta — nie zatrzymuje źródła
sprawdz('S8 5 x 404 (martwe linki) -> host NIE zatrzymany, każdy dokument sprawdzony', count($calls) === 5 && $src->haltedHosts() === []);
$calls = [];
$timeout = static function (string $u) use (&$calls): array {
    $calls[] = $u;

    return ['status' => 'TIMEOUT', 'http_code' => null, 'bytes' => null, 'sha256' => null, 'size' => 0];
};
$src = new OfficialManufacturerPdfSource($regF, $timeout, $extract, $sleep, 0);
$src->documentsFor(['id' => 1, 'manufacturer_key' => 'goodwe']);
sprawdz('S8b 3 awarie HOSTA z rzędu (timeout) -> CONSECUTIVE_FAILURES, reszta bez requestów', count($calls) === 3
    && $src->haltedHosts() === ['en.goodwe.com' => 'CONSECUTIVE_FAILURES']);

echo "== CLI identity_manufacturer_dryrun (fake fetch / extract)\n";
$prod = static fn(int $id, int $pid, string $name, string $cat = '322024'): array => ['id' => $id, 'shoper_product_id' => 1000 + $id,
    'availability_status' => 'available', 'allegro_category_id' => $cat,
    'raw_json' => json_encode(['producer_id' => $pid, 'code' => 'SKU-' . $id, 'translations' => ['pl_PL' => ['name' => $name]]])];
$products = [
    $prod(1, 7, 'GoodWe GW12K-ET-20 G2, AFCI, falownik hybrydowy'),
    $prod(2, 7, 'GoodWe zestaw: falownik GW10KN-ET + bateria'),
    $prod(3, 0, 'EMS Klema końcowa H=40mm'),
    $prod(4, 9, 'Dyness DL5.0C-Pro-EU'),
    $prod(5, 7, 'GoodWe przewody do GW99K-ET-20'),
    $prod(6, 7, 'GoodWe GW12K-ET-20 inna kategoria', '46107'),
    $prod(7, 7, 'Goodwe Lynx moduł bateryjny LX D5.0-10 V2 o mocy 5kWh'),
];
$producers = ['7' => 'GoodWe', '9' => 'Dyness'];
$regC = ManufacturerRegistry::fromArray(['schema' => 'manufacturer_sources/v1', 'manufacturers' => [
    ['key' => 'goodwe', 'canonical_name' => 'GoodWe', 'supplier_producer_labels' => ['GoodWe'], 'brand_tokens' => ['GOODWE'],
        'official_domains' => [['domain' => 'goodwe.com', 'hosts' => ['en.goodwe.com'], 'signals' => [$sig('wikidata_p856'), $sig('printed_in_datasheet')]]],
        'documents' => [['url' => 'https://en.goodwe.com/et.pdf', 'found_via' => 'w']]],
]]);
$lines = [];
$out = static function (string $l) use (&$lines): void {
    $lines[] = $l;
};
$calls = [];
$fetchC = static function (string $u) use (&$calls, $pdf): array {
    $calls[] = $u;

    return ['status' => 'OK', 'http_code' => 200, 'bytes' => $pdf, 'sha256' => hash('sha256', $pdf), 'size' => strlen($pdf)];
};
$extractC = static fn(string $b): array => ['status' => 'OK', 'text' => 'Model GW10K-ET-20 GW12K-ET-20 GW15K-ET-20 GW99K-ET-20 Lynx LX D5.0-10', 'joined' => 0];
$code = identity_mfr_run(identity_mfr_parse_args(['x', '--confirm-live', '--category=322024']), $products, $producers, $regC, $fetchC, $extractC, $out,
    static function (int $ms): void {
    }, '2026-09-23 10:00:00');
$txt = implode("\n", $lines);
sprawdz('C1 exit 0', $code === 0, $txt);
sprawdz('C2 klasy: zestaw -> BUSINESS_DECISION_REQUIRED, bez producenta, spoza rejestru; inna kategoria pominięta',
    str_contains($txt, 'classes category=322024 products=6 BATCH=3 BUSINESS_DECISION_REQUIRED=1 NOT_IN_REGISTRY=1 NO_MANUFACTURER=1'), $txt);
sprawdz('C3 GW12K-ET-20 -> PDF_EXACT_FOUND z evidence oficjalnym (tier A, official=1, URL, sha256)',
    preg_match('/product id=1 outcome=PDF_EXACT_FOUND manufacturer=goodwe via=SUPPLIER_PRODUCER_LABEL/', $txt) === 1
    && str_contains($txt, 'evidence code=GW12K-ET-20 source=https://en.goodwe.com/et.pdf') && str_contains($txt, 'tier=A official=1'), $txt);
sprawdz('C4 kod po „do" (akcesorium) usunięty z kandydatów -> brak FOUND', preg_match('/product id=5 outcome=(REVIEW|UNKNOWN) .*guard_dropped=GW99K-ET-20/', $txt) === 1, $txt);
sprawdz('C5 jeden dokument pobrany raz dla trzech produktów', $calls === ['https://en.goodwe.com/et.pdf'], json_encode($calls));
sprawdz('C9 okablowanie PARTIAL w CLI: `D5.0-10` z `LX D5.0-10` odrzucony, brak FOUND (review test)',
    preg_match('/product id=7 outcome=(REVIEW|UNKNOWN) .*guard_dropped=D5.0-10/', $txt) === 1, $txt);
$lines = [];
$code = identity_mfr_run(identity_mfr_parse_args(['x', '--confirm-live', '--category=322024', '--product-ids=3']), $products, $producers, $regC, $fetchC,
    $extractC, $out, static function (int $ms): void {
    }, '2026-09-23 10:00:00');
sprawdz('C6 product-ids spoza BATCH -> WARN + STOP exit 2, bez requestu', $code === 2 && str_contains(implode("\n", $lines), 'WARN: --product-ids'));
$evOut = tempnam(sys_get_temp_dir(), 'evout');
$lines = [];
$code = identity_mfr_run(identity_mfr_parse_args(['x', '--confirm-live', '--category=322024', '--evidence-out=' . $evOut]), $products, $producers, $regC,
    $fetchC, $extractC, $out, static function (int $ms): void {
    }, '2026-09-23 10:00:00');
$ev = json_decode((string) file_get_contents($evOut), true);
@unlink($evOut);
sprawdz('C10 --evidence-out: tylko wiersze FOUND (produkt 1, kod, URL, sha256, tier A, official), bez PARTIAL / po „do"',
    $code === 0 && is_array($ev) && count($ev) === 1 && $ev[0]['product_id'] === 1 && $ev[0]['code'] === 'GW12K-ET-20'
    && $ev[0]['source_url'] === 'https://en.goodwe.com/et.pdf' && $ev[0]['document_hash'] === hash('sha256', $pdf) && $ev[0]['tier'] === 'A'
    && (int) $ev[0]['is_official_source'] === 1 && $ev[0]['shoper_product_id'] === 1001 && !array_key_exists('text', $ev[0])
    && in_array('evidence_out rows=' . count($ev), $lines, true), json_encode($ev));
$evOut = tempnam(sys_get_temp_dir(), 'evout');
@unlink($evOut);
$lines = [];
$fetch429 = static fn(string $u): array => ['status' => 'RATE_LIMITED', 'http_code' => 429, 'bytes' => null, 'sha256' => null, 'size' => 0];
$code = identity_mfr_run(identity_mfr_parse_args(['x', '--confirm-live', '--category=322024', '--evidence-out=' . $evOut]), $products, $producers, $regC,
    $fetch429, $extractC, $out, static function (int $ms): void {
    }, '2026-09-23 10:00:00');
sprawdz('C11 host zatrzymany (429) -> exit 3, plik --evidence-out NIE powstaje (brak częściowego evidence dla closure; review kodu NB7)',
    $code === 3 && !file_exists($evOut) && in_array('WARN: EVIDENCE_OUT_SKIPPED_HALTED', $lines, true), implode("
", $lines));
@unlink($evOut);
$src = (string) file_get_contents(__DIR__ . '/../scripts/manual/identity_manufacturer_dryrun.php');
sprawdz('C7 kod: brak config.php, bazy, zapisów SQL, publishera, decision writera', preg_match('/(require|include)[^;]*config\.php/', $src) !== 1
    && !str_contains($src, 'new Db(') && !str_contains($src, 'lib/Db.php')
    && preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/', $src) !== 1
    && !str_contains($src, 'SqlIdentityEvaluationPublisher') && !str_contains($src, 'SqlIdentityDecisionWriter'));
foreach (['brak category' => [], 'limit 0' => ['--category=1', '--limit=0'], 'limit 601' => ['--category=1', '--limit=601'], 'nieznana' => ['--category=1', '--x']] as $o => $a) {
    $m = '';
    try {
        identity_mfr_parse_args(array_merge(['x'], $a));
    } catch (InvalidArgumentException $e) {
        $m = $e->getMessage();
    }
    sprawdz("C8 odmowa argumentów: {$o}", $m !== '');
}

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
