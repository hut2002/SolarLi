<?php
declare(strict_types=1);
/**
 * Testy adaptera tożsamości Jelonek/Shoper (products.raw_json -> identity_fields).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_adapter_test.php
 *                (fingerprint wymaga ext/intl przez IdentityNormalizer::nfkc)
 *
 * ZERO bazy, ZERO config.php, ZERO sieci — raw_json inline (kształt jak LIVE products.raw_json).
 * Pokrycie: kompletność FIELDS (T1), determinizm (T2 same fp), pole tożsamości -> zmiana fp,
 * pole POZA tożsamością (cena/stock/availability) -> ten sam fp (frozen §5.2 T2), jawne puste/null,
 * fail-closed na złym JSON, brak automatycznego OWN.
 */

require_once __DIR__ . '/../lib/identity/adapter/JelonekShoperIdentityAdapter.php';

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

/** @return string nazwa klasy wyjątku albo '' */
function rzuca(callable $fn): string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return get_class($e);
    }

    return '';
}

if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_adapter_test.php\n";
    exit(1);
}

/** Wiersz products o kształcie jak LIVE (raw_json = string JSON). */
function produkt(array $override = []): array
{
    $raw = [
        'code' => 'TSM-NEG9RC.27-435',
        'ean' => '',
        'category_id' => 84,
        'producer_name' => 'Trina Solar',
        'brand_name' => 'Trina Solar',
        'stock' => ['active' => 1, 'stock' => 7],
        'translations' => ['pl_PL' => [
            'name' => 'TRINA SOLAR NEG9RC.27 435Wp',
            'short_description' => 'Panel fotowoltaiczny 435W',
            'description' => '<p>Opis <b>HTML</b> panelu.</p>',
            'permalink' => 'https://www.jelonek.store/pl/p/TRINA-SOLAR-NEG9RC/6792',
        ]],
        'integrator' => ['producer' => ['producer_name' => 'Trina Solar']],
    ];
    if (isset($override['raw'])) {
        $raw = array_replace_recursive($raw, $override['raw']);
    }
    $row = [
        'id' => 15,
        'shoper_product_id' => 6792,
        'availability_status' => 'present',
        'price_gross' => '999.00',
        'stock' => 7,
        'raw_json' => json_encode($raw, JSON_UNESCAPED_UNICODE),
    ];

    return array_replace($row, $override['row'] ?? []);
}

$adapter = new JelonekShoperIdentityAdapter();

echo "== ADAPTER ==\n";

// T1 — komplet kluczy FIELDS + metadane głowy
$in = $adapter->identityInput(produkt());
$expected = IdentityFingerprint::FIELDS;
sort($expected);
$actual = array_keys($in['identity_fields']);
sort($actual);
sprawdz('T1: identity_fields == IdentityFingerprint::FIELDS (10 kluczy)', $actual === $expected, implode(',', $actual));
sprawdz('T1: supplier_id = jelonek_shoper', $in['supplier_id'] === 'jelonek_shoper');
sprawdz('T1: source_product_ref = string(shoper_product_id)', $in['source_product_ref'] === '6792' && is_string($in['source_product_ref']));
sprawdz('T1: product_id = int(products.id)', $in['product_id'] === 15);
sprawdz('T1: availability literal (present)', $in['availability'] === 'present');

// mapowanie wartości (potwierdzone ścieżki LIVE)
$f = $in['identity_fields'];
sprawdz('MAP: name <- translations.pl_PL.name', $f['name'] === 'TRINA SOLAR NEG9RC.27 435Wp');
sprawdz('MAP: sku <- code', $f['sku'] === 'TSM-NEG9RC.27-435');
sprawdz('MAP: ean <- ean (literal "")', $f['ean'] === '');
sprawdz('MAP: category_ref <- category_id', $f['category_ref'] === 84);
sprawdz('MAP: producer_label <- producer_name (surowa etykieta)', $f['producer_label'] === 'Trina Solar');
sprawdz('MAP: product_page_url <- translations.pl_PL.permalink', $f['product_page_url'] === 'https://www.jelonek.store/pl/p/TRINA-SOLAR-NEG9RC/6792');
sprawdz('MAP: attachments := [] (H0, bez discovery)', $f['attachments'] === []);
sprawdz('MAP: supplier_own_code := null (Jelonek)', $f['supplier_own_code'] === null);
sprawdz('NO-OWN: adapter nie ustawia manufacturer_type/OWN (brak takiego klucza)',
    !array_key_exists('manufacturer_type', $f) && !array_key_exists('own', $f));

// T2 — determinizm: ten sam produkt -> ten sam fingerprint
$fp1 = IdentityFingerprint::compute($adapter->identityInput(produkt())['identity_fields']);
$fp2 = IdentityFingerprint::compute($adapter->identityInput(produkt())['identity_fields']);
sprawdz('T2: ten sam produkt -> ten sam fingerprint', $fp1 === $fp2 && strlen($fp1) === 64);

// T3 — zmiana pola TOŻSAMOŚCI -> zmiana fingerprint
$fpName = IdentityFingerprint::compute($adapter->identityInput(produkt(['raw' => ['translations' => ['pl_PL' => ['name' => 'INNA NAZWA']]]]))['identity_fields']);
sprawdz('T3: zmiana name -> inny fingerprint', $fpName !== $fp1);
$fpEan = IdentityFingerprint::compute($adapter->identityInput(produkt(['raw' => ['ean' => '5901234567890']]))['identity_fields']);
sprawdz('T3: zmiana ean -> inny fingerprint', $fpEan !== $fp1);

// T2 (frozen §5.2): pole POZA tożsamością -> ten sam fingerprint
$fpPrice = IdentityFingerprint::compute($adapter->identityInput(produkt(['row' => ['price_gross' => '1.00', 'stock' => 0, 'availability_status' => 'missing']]))['identity_fields']);
sprawdz('T2: zmiana ceny/stock/availability -> ten sam fingerprint (poza §5.2)', $fpPrice === $fp1);
// stock w raw_json też jest poza fingerprintem
$fpStockRaw = IdentityFingerprint::compute($adapter->identityInput(produkt(['raw' => ['stock' => ['stock' => 999]]]))['identity_fields']);
sprawdz('T2: zmiana raw.stock -> ten sam fingerprint', $fpStockRaw === $fp1);

// Brak danych -> wszystkie klucze istnieją, wartości null, compute działa
$pusty = ['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => json_encode(['code' => 'X'], JSON_UNESCAPED_UNICODE)];
$inPusty = $adapter->identityInput($pusty);
$fpNull = IdentityFingerprint::compute($inPusty['identity_fields']);
sprawdz('BRAK: raw bez translations -> name/desc/permalink = null, klucze obecne',
    array_key_exists('name', $inPusty['identity_fields']) && $inPusty['identity_fields']['name'] === null
    && $inPusty['identity_fields']['product_page_url'] === null && strlen($fpNull) === 64);
sprawdz('BRAK: producer_label null gdy brak producer_name', $inPusty['identity_fields']['producer_label'] === null);

// Akceptuje już zdekodowaną tablicę raw_json
$inArr = $adapter->identityInput(['id' => 15, 'shoper_product_id' => 6792, 'availability_status' => 'present', 'raw_json' => json_decode(produkt()['raw_json'], true)]);
sprawdz('DECODE: akceptuje raw_json jako tablicę (ten sam fp co string)',
    IdentityFingerprint::compute($inArr['identity_fields']) === $fp1);

// Fail-closed: nie-JSON / puste
sprawdz('FAIL-CLOSED: raw_json = "{niepoprawny" -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '{niepoprawny']))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: raw_json = "" -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '']))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: brak products.id -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '{"code":"X"}']))
    === 'IdentityAdapterException');

// raw_json musi być OBIEKTEM produktu (nie listą / pustym) — inaczej głowa H0 z bezsensownym fp
sprawdz('FAIL-CLOSED: raw_json = "[1,2,3]" (lista) -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '[1,2,3]']))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: raw_json = "{}" (pusty obiekt) -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '{}']))
    === 'IdentityAdapterException');
// ta sama kontrola musi działać, gdy raw_json podano JUŻ jako tablicę (nie string)
sprawdz('FAIL-CLOSED: raw_json = [] (tablica-lista) -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => []]))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: raw_json = [1,2,3] (tablica-lista) -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => [1, 2, 3]]))
    === 'IdentityAdapterException');
// kotwica \z: końcowy \n NIE może przejść walidacji liczby
sprawdz('FAIL-CLOSED: products.id = "1\\n" -> IdentityAdapterException (\\z, nie $)',
    rzuca(fn() => $adapter->identityInput(['id' => "1\n", 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '{"code":"X"}']))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: shoper_product_id = "2\\n" -> IdentityAdapterException (\\z, nie $)',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => "2\n", 'availability_status' => 'present', 'raw_json' => '{"code":"X"}']))
    === 'IdentityAdapterException');

// Walidacja metadanych głowy w adapterze (dodatnia liczba, availability niepuste)
sprawdz('FAIL-CLOSED: products.id = 0 -> IdentityAdapterException (dodatnia liczba)',
    rzuca(fn() => $adapter->identityInput(['id' => 0, 'shoper_product_id' => 2, 'availability_status' => 'present', 'raw_json' => '{"code":"X"}']))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: shoper_product_id = "" -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => '', 'availability_status' => 'present', 'raw_json' => '{"code":"X"}']))
    === 'IdentityAdapterException');
sprawdz('FAIL-CLOSED: brak availability_status -> IdentityAdapterException',
    rzuca(fn() => $adapter->identityInput(['id' => 1, 'shoper_product_id' => 2, 'raw_json' => '{"code":"X"}']))
    === 'IdentityAdapterException');

// Dryf typu w raw_json: category_id jako int 84 i string "84" -> ten sam fingerprint (LIVE ma oba typy)
$fpCatInt = IdentityFingerprint::compute($adapter->identityInput(produkt(['raw' => ['category_id' => 84]]))['identity_fields']);
$fpCatStr = IdentityFingerprint::compute($adapter->identityInput(produkt(['raw' => ['category_id' => '84']]))['identity_fields']);
sprawdz('DRYF: category_id 84 (int) == "84" (string) -> ten sam fingerprint', $fpCatInt === $fpCatStr && $fpCatInt === $fp1);

echo "\n== WYNIK ==\n";
echo "PASS: {$zaliczone}\n";
if ($bledy !== []) {
    echo 'FAIL: ' . count($bledy) . "\n";
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
echo "OK\n";
