<?php
declare(strict_types=1);

/**
 * Regression test — FAIL-CLOSED MPN dla kategorii 322024 (parametr 224017).
 *
 * Kontrakt: dla category_id=322024 + key "kod producenta" generator NIE moze
 * uzyc zadnego lokalnego kodu jako MPN (sku / source.producer_code /
 * fallbacks.producer_code = 'SOLARLI-DEFAULT'), dopoki nie ma integracji
 * z zaakceptowanym product_identity. Wynik = null -> missing_values ->
 * istniejacy fail-closed flow (reason 'missing_required_parameters').
 *
 * Inne kategorie (121600, 46107) zachowuja dotychczasowa logike.
 *
 * Uruchomienie:
 *   C:\xampp\php\php.exe tests\allegro_offer_mpn_322024_test.php
 *   php83 tests/allegro_offer_mpn_322024_test.php
 *
 * Test laduje SAME funkcje generatora (ALLEGRO_GEN_V2_NO_MAIN), bez main flow,
 * bez config.php, bez DB i bez Allegro API.
 */

define('ALLEGRO_GEN_V2_NO_MAIN', true);
require __DIR__ . '/../cron/allegro_generate_offer_v2.php';

$failures = [];
$passed = 0;

function check(string $name, bool $cond, array &$failures, int &$passed): void
{
    if ($cond) {
        $passed++;
        echo "PASS: {$name}\n";
    } else {
        $failures[] = $name;
        echo "FAIL: {$name}\n";
    }
}

// Fallbacks 322024 (jak w produkcji: getCategoryParameterFallbacks, branch 322024).
$fallbacks322024 = getCategoryParameterFallbacks([], '322024');
// Straznik sanity: fallback faktycznie niesie SOLARLI-DEFAULT.
check(
    'sanity: 322024 fallback producer_code == SOLARLI-DEFAULT',
    ($fallbacks322024['producer_code'] ?? null) === 'SOLARLI-DEFAULT',
    $failures,
    $passed
);

// --- Kontrakt 1: source.sku ustawiony => NIE trafia do 224017 dla 322024 ---
$rawSku = ['source' => ['sku' => 'JINKO-560W-INTERNAL']];
check(
    '322024 + kod producenta: source.sku NIE jest uzywany (null)',
    resolveCriticalTextValue('kod producenta', $rawSku, $fallbacks322024, '322024') === null,
    $failures,
    $passed
);

// --- Kontrakt 2: fallbacks.producer_code = SOLARLI-DEFAULT => NIE trafia ---
$rawEmpty = ['source' => []];
check(
    '322024 + kod producenta: fallback SOLARLI-DEFAULT NIE jest uzywany (null)',
    resolveCriticalTextValue('kod producenta', $rawEmpty, $fallbacks322024, '322024') === null,
    $failures,
    $passed
);

// --- Kontrakt 3: source.producer_code (lokalny) => NIE trafia ---
$rawProducerCode = ['source' => ['producer_code' => 'LOCAL-PC-123', 'sku' => 'SKU-XYZ']];
check(
    '322024 + kod producenta: source.producer_code NIE jest uzywany (null)',
    resolveCriticalTextValue('kod producenta', $rawProducerCode, $fallbacks322024, '322024') === null,
    $failures,
    $passed
);

// --- Kontrakt 4: brak identity => null => missing_values (integracja) ---
// Odtwarzamy selectedParams tak, jak robi to selectCriticalCategoryParameters
// z definicji hardcoded (klucze znormalizowane), bez dostepu do DB.
$selected322024 = [];
foreach (getHardcodedFallbackParameterDefinitions('322024') as $k => $row) {
    $selected322024[normalizeParameterKey($k)] = $row;
}
$resolution = resolveCriticalCategoryParameters($selected322024, $rawSku, [], '322024');

$missingValues = $resolution['missing_values'] ?? [];
check(
    '322024 integracja: "Kod producenta" trafia do missing_values',
    in_array('Kod producenta', $missingValues, true),
    $failures,
    $passed
);

$resolvedParamIds = array_map(
    static fn(array $r): string => (string) ($r['parameter_id'] ?? ''),
    $resolution['resolved'] ?? []
);
check(
    '322024 integracja: 224017 NIE jest wsrod resolved',
    !in_array('224017', $resolvedParamIds, true),
    $failures,
    $passed
);

// 224017 nie moze pojawic sie w zadnym payloadzie parametru (offer ani product).
$allPayloadIds = [];
foreach (array_merge($resolution['offer_parameters'] ?? [], $resolution['product_parameters'] ?? []) as $p) {
    $allPayloadIds[] = (string) ($p['id'] ?? '');
}
check(
    '322024 integracja: 224017 nie ma w offer/product payload parameters',
    !in_array('224017', $allPayloadIds, true),
    $failures,
    $passed
);

// --- Kontrakt 5: inna kategoria (121600) — zachowanie BEZ ZMIANY ---
// 121600 nie jest objeta guardem: nadal uzywa source.sku, potem fallback.
$fallbacks121600 = getCategoryParameterFallbacks([], '121600');
check(
    '121600 + kod producenta: source.sku nadal uzywany (bez regresji)',
    resolveCriticalTextValue('kod producenta', ['source' => ['sku' => 'ABC-121600']], $fallbacks121600, '121600') === 'ABC-121600',
    $failures,
    $passed
);
check(
    '121600 + kod producenta: fallback SOLARLI-DEFAULT nadal uzywany gdy brak sku',
    resolveCriticalTextValue('kod producenta', ['source' => []], $fallbacks121600, '121600') === 'SOLARLI-DEFAULT',
    $failures,
    $passed
);

// --- Kontrakt 5b: kategoria kontrolna 46107 — zachowanie BEZ ZMIANY ---
// 46107 ma wlasny branch w resolveCriticalTextValue (ean/napiecie/prad/stopien),
// ale 'kod producenta' nie jest w nim obslugiwane => spada do generycznej galezi
// => source.sku, potem fallback. Guard (categoryId==='322024') NIE moze tego dotknac.
$fallbacks46107 = getCategoryParameterFallbacks([], '46107');
check(
    '46107 + kod producenta: source.sku nadal uzywany (bez regresji)',
    resolveCriticalTextValue('kod producenta', ['source' => ['sku' => 'ABC-46107']], $fallbacks46107, '46107') === 'ABC-46107',
    $failures,
    $passed
);

// --- Regresja: guard jest waski (categoryId + key), nie lapie innych keyow 322024 ---
check(
    '322024 + stan: nadal zwraca "Nowy" (guard nie dotyka innych parametrow)',
    resolveCriticalTextValue('stan', $rawEmpty, $fallbacks322024, '322024') === 'Nowy',
    $failures,
    $passed
);
check(
    '322024 + rodzaj: guard nie lapie innego klucza tekstowego (uzywa content.kind)',
    resolveCriticalTextValue('rodzaj', ['content' => ['kind' => 'konektor']], $fallbacks322024, '322024') === 'konektor',
    $failures,
    $passed
);

echo "\n";
if ($failures === []) {
    echo "ALL {$passed} CHECKS PASSED\n";
    exit(0);
}

echo count($failures) . " CHECK(S) FAILED (passed {$passed}):\n";
foreach ($failures as $f) {
    echo "  - {$f}\n";
}
exit(1);
