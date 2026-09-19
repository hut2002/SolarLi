<?php
declare(strict_types=1);

/**
 * Allegro Offer Generator v2
 *
 * Tryb local only:
 *   php83 cron/allegro_generate_offer_v2.php 5209
 *
 * Tryb local only + send do Allegro sandbox:
 *   php83 cron/allegro_generate_offer_v2.php 5209 --send
 */

// Test enabler: pozwala zaladowac BEZSTANOWE funkcje tego pliku do izolowanych
// testow jednostkowych, bez uruchamiania main flow (config/DB/Allegro API).
// Deklaracje funkcji sa rejestrowane na etapie kompilacji, wiec pozostaja
// dostepne mimo tego wczesnego return. UWAGA: staly na poziomie pliku (USAGE_TEXT,
// GENERATOR_VERSION, OFFER_TYPE_*) NIE sa hoistowane i NIE beda zdefiniowane w tym
// trybie, wiec enabler pokrywa wylacznie funkcje niezalezne od tych stalych
// (np. resolveCriticalTextValue, resolveCriticalCategoryParameters).
// W produkcji ta stala NIE jest nigdzie definiowana, wiec main dziala jak dotad.
if (defined('ALLEGRO_GEN_V2_NO_MAIN') && ALLEGRO_GEN_V2_NO_MAIN === true) {
    return;
}

$startedAt = microtime(true);
ob_start();
$exitCode = 0;

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/AllegroApi.php';

const USAGE_TEXT = 'Usage: php83 cron/allegro_generate_offer_v2.php SHOPER_PRODUCT_ID [--send | --check-params]';
const GENERATOR_VERSION = 'allegro_offer_v2_local_send_10';
const OFFER_TYPE_BASE = 1;
const OFFER_TYPE_PACK = 2;

try {
    $runContext = bootstrap($argv, $config);

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();

    // Tryb --check-params konczy przebieg tutaj.
    // Nie tworzy Loggera, nie zapisuje alg_offers, nie dotyka API Allegro.
    if ($runContext['check_params'] === true) {
        $exitCode = runCheckParamsMode($pdo, $config, $runContext);
        echo ob_get_clean();
        exit($exitCode);
    }

    $logger = new Logger($pdo);

    validateAllegroAccountExists($pdo, $runContext['allegro_account_id']);

    $productRow = loadProduct($pdo, $runContext['shoper_product_id']);
    $sourceModel = buildSourceModel($productRow);
    $manualAttributes = loadManualAttributes(
        $pdo,
        (int) $sourceModel['shoper_product_id'],
        normalizeNullableString($sourceModel['allegro_category_id'] ?? null)
    );
    assertProductIsActiveForOffer($sourceModel);
    $pricingModel = resolvePricingAndPack($sourceModel, $config);
    $contentModel = buildOfferContent($sourceModel, $pricingModel);
    $productAttributes = loadProductAttributesForOffer($pdo, $sourceModel);
    $localOfferModel = buildLocalOfferModel($runContext, $sourceModel, $pricingModel, $contentModel, $manualAttributes, $productAttributes);
    $validationResult = validateLocalOffer($localOfferModel);
    $algOfferRow = buildAlgOffersRow($validationResult['local_offer_model'], $validationResult);
    $saveResult = saveAlgOffer($pdo, $algOfferRow);

    $sendResult = null;

    if ($runContext['send'] === true) {
        if ($algOfferRow['status'] === 'ready_to_sync') {
            $sendResult = sendAlgOfferFromDb($pdo, $config, $saveResult['alg_offer_id']);
        } else {
            $sendResult = [
                'mode' => 'send_skipped',
                'reason' => 'status_not_ready_to_sync',
                'status_before_send' => $algOfferRow['status'],
            ];
        }
    }

    $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

    $logger->info('allegro_generate_offer_v2', 'Offer generation finished', [
        'shoper_product_id' => $runContext['shoper_product_id'],
        'product_id' => $sourceModel['product_id'],
        'alg_offer_id' => $saveResult['alg_offer_id'],
        'status' => $algOfferRow['status'],
        'offer_type' => $algOfferRow['offer_type'],
        'last_price_gross' => $algOfferRow['last_price_gross'],
        'last_stock' => $algOfferRow['last_stock'],
        'send_requested' => $runContext['send'],
        'send_result' => $sendResult,
        'allegro_offer_id_preserved' => $saveResult['preserved_allegro_offer_id'],
    ], $durationMs);

    echo "OK\n";
    echo "SHOPER_PRODUCT_ID: " . $runContext['shoper_product_id'] . PHP_EOL;
    echo "PRODUCT_ID: " . $sourceModel['product_id'] . PHP_EOL;
    echo "ALG_OFFER_ID: " . $saveResult['alg_offer_id'] . PHP_EOL;
    echo "SAVE_MODE: " . $saveResult['mode'] . PHP_EOL;
    echo "STATUS: " . $algOfferRow['status'] . PHP_EOL;
    echo "OFFER_TYPE: " . (int) $algOfferRow['offer_type'] . PHP_EOL;
    echo "UNIT_PRICE_GROSS: " . number_format((float) $validationResult['local_offer_model']['pricing']['unit_price_gross'], 2, '.', '') . PHP_EOL;
    echo "PACK_QTY: " . (int) $validationResult['local_offer_model']['pricing']['pack_qty'] . PHP_EOL;
    echo "OFFER_PRICE: " . number_format((float) $algOfferRow['last_price_gross'], 2, '.', '') . PHP_EOL;
    echo "SOURCE_STOCK: " . (int) $validationResult['local_offer_model']['stock']['source_stock'] . PHP_EOL;
    echo "OFFER_STOCK: " . (int) $algOfferRow['last_stock'] . PHP_EOL;
    echo "REQUIRES_MANUAL_REVIEW: " . ($validationResult['local_offer_model']['validation']['requires_manual_review'] ? '1' : '0') . PHP_EOL;
    echo "ERRORS_COUNT: " . count($validationResult['local_offer_model']['validation']['errors']) . PHP_EOL;
    echo "WARNINGS_COUNT: " . count($validationResult['local_offer_model']['validation']['warnings']) . PHP_EOL;
    echo "SEND_REQUESTED: " . ($runContext['send'] ? '1' : '0') . PHP_EOL;

    if ($sendResult !== null) {
        echo "SEND_MODE: " . (string) ($sendResult['mode'] ?? '') . PHP_EOL;
        if (isset($sendResult['status_after_send'])) {
            echo "SEND_STATUS_AFTER: " . (string) $sendResult['status_after_send'] . PHP_EOL;
        }
        if (isset($sendResult['http_code'])) {
            echo "SEND_HTTP_CODE: " . (int) $sendResult['http_code'] . PHP_EOL;
        }
        if (isset($sendResult['allegro_offer_id'])) {
            echo "SEND_ALLEGRO_OFFER_ID: " . (string) ($sendResult['allegro_offer_id'] ?? '') . PHP_EOL;
        }
        if (isset($sendResult['reason'])) {
            echo "SEND_REASON: " . (string) $sendResult['reason'] . PHP_EOL;
        }
        if (isset($sendResult['error_type'])) {
            echo "SEND_ERROR_TYPE: " . (string) $sendResult['error_type'] . PHP_EOL;
        }
        if (isset($sendResult['error_message'])) {
            echo "SEND_ERROR_MESSAGE: " . (string) $sendResult['error_message'] . PHP_EOL;
        }
    }

    echo "DURATION_MS: " . $durationMs . PHP_EOL;

} catch (Throwable $e) {
    $exitCode = 1;
    $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo "FILE: " . $e->getFile() . PHP_EOL;
    echo "LINE: " . $e->getLine() . PHP_EOL;
    echo "DURATION_MS: " . $durationMs . PHP_EOL;
}

$output = ob_get_clean();
echo $output;
exit($exitCode);

/**
 * --------------------------------------------------------------------------
 * Bootstrap
 * --------------------------------------------------------------------------
 */

function bootstrap(array $argv, array $config): array
{
    // Walidacja argumentow jest FAIL-CLOSED i wykonuje sie w calosci
    // PRZED utworzeniem Db, wiec zaden bledny wiersz polecenia nie dojdzie
    // do zapisu w alg_offers.
    //
    // Powod: przed utwardzeniem literowka we fladze (np. --check-param)
    // byla po cichu ignorowana, a generator wchodzil w tryb normalny
    // i zapisywal oferte. Nieznany argument musi zatrzymac przebieg.

    if (!isset($argv[1]) || !is_string($argv[1]) || !ctype_digit($argv[1]) || (int) $argv[1] <= 0) {
        throw new InvalidArgumentException(USAGE_TEXT);
    }

    $shoperProductId = (int) $argv[1];

    $allowedFlags = ['--send', '--check-params'];
    $seenFlags = [];

    foreach (array_slice($argv, 2) as $arg) {
        $arg = (string) $arg;

        if (!in_array($arg, $allowedFlags, true)) {
            throw new InvalidArgumentException(
                "Unknown argument: '" . $arg . "'. " . USAGE_TEXT
            );
        }

        if (in_array($arg, $seenFlags, true)) {
            throw new InvalidArgumentException(
                "Duplicated argument: '" . $arg . "'. " . USAGE_TEXT
            );
        }

        $seenFlags[] = $arg;
    }

    $send = in_array('--send', $seenFlags, true);
    $checkParams = in_array('--check-params', $seenFlags, true);

    // Tryby wykluczaja sie wzajemnie. Fail-closed: --check-params nie moze
    // przypadkiem wspolistniec z wysylka do Allegro.
    if ($checkParams && $send) {
        throw new InvalidArgumentException(
            "--check-params cannot be combined with --send. " . USAGE_TEXT
        );
    }

    $allegroAccountId = 1;
    $sandbox = true;
    $buildPayload = true;

    return [
        'shoper_product_id' => $shoperProductId,
        'allegro_account_id' => $allegroAccountId,
        'sandbox' => $sandbox,
        'build_payload' => $buildPayload,
        'send' => $send,
        'check_params' => $checkParams,
        'generator_version' => GENERATOR_VERSION,
        'started_at' => date('Y-m-d H:i:s'),
        'pricing_config' => [
            'margin_multiplier' => (float) (($config['allegro_pricing']['margin_multiplier'] ?? 1.20)),
            'vat_multiplier' => (float) (($config['allegro_pricing']['vat_multiplier'] ?? 1.23)),
            'commission_multiplier' => (float) (($config['allegro_pricing']['commission_multiplier'] ?? 1.08)),
        ],
    ];
}

/**
 * --------------------------------------------------------------------------
 * Check params mode (--check-params)
 * --------------------------------------------------------------------------
 *
 * Diagnostyka rozwiazywania parametrow kategorii Allegro BEZ wysylki.
 *
 * Powod istnienia trybu: rozwiazywanie parametrow kategorii zyje wylacznie
 * w sciezce send (sendAlgOfferFromDb). Przebieg lokalny bez --send nigdy
 * nie dotyka parametrow, wiec status ready_to_sync nie mowi nic o tym,
 * czy wymagane parametry kategorii w ogole sie rozwiazuja.
 *
 * Ten tryb odtwarza DOKLADNIE wejscie sciezki send:
 * lokalny model oferty przepuszczony przez ten sam round-trip JSON,
 * ktory trafia do alg_offers.raw_json, oraz to samo wyrazenie na category_id.
 * Dzieki temu wynik jest tozsamy z tym, co policzylby --send.
 *
 * Czego ten tryb NIE robi:
 *   - nie tworzy Loggera i nie pisze do sys_logs
 *   - nie wola saveAlgOffer, nie robi INSERT/UPDATE na alg_offers
 *   - nie dotyka API Allegro
 *   - nie zmienia hardkodow parametrow
 *
 * Kody wyjscia:
 *   0  wszystkie krytyczne parametry rozwiazane
 *   4  brak allegro_category_id
 *   5  brak definicji lub brak wartosci parametru (fail-closed)
 *
 * UWAGA: kod wyjscia 0 oznacza "parametry sie rozwiazaly", a NIE
 * "wartosci sa merytorycznie poprawne". Wartosci nalezy przeczytac z raportu.
 */

function runCheckParamsMode(PDO $pdo, array $config, array $runContext): int
{
    validateAllegroAccountExists($pdo, $runContext['allegro_account_id']);

    $productRow = loadProduct($pdo, $runContext['shoper_product_id']);
    $sourceModel = buildSourceModel($productRow);
    $manualAttributes = loadManualAttributes(
        $pdo,
        (int) $sourceModel['shoper_product_id'],
        normalizeNullableString($sourceModel['allegro_category_id'] ?? null)
    );
    assertProductIsActiveForOffer($sourceModel);
    $pricingModel = resolvePricingAndPack($sourceModel, $config);
    $contentModel = buildOfferContent($sourceModel, $pricingModel);
    $productAttributes = loadProductAttributesForOffer($pdo, $sourceModel);
    $localOfferModel = buildLocalOfferModel($runContext, $sourceModel, $pricingModel, $contentModel, $manualAttributes, $productAttributes);
    $validationResult = validateLocalOffer($localOfferModel);

    // buildAlgOffersRow jest funkcja czysta - nic nie zapisuje.
    // Round-trip przez JSON jest tu celowy: sciezka send czyta $raw
    // z alg_offers.raw_json, wiec tylko tak dostajemy identyczne wejscie.
    $algOfferRow = buildAlgOffersRow($validationResult['local_offer_model'], $validationResult);
    $raw = decodeJsonObject((string) $algOfferRow['raw_json'], 'alg_offers.raw_json');

    // To samo wyrazenie co w sendAlgOfferFromDb.
    $categoryId = normalizeNullableString(
        $raw['content']['allegro_category_id'] ?? ($raw['source']['allegro_category_id'] ?? null)
    );

    echo "MODE: check_params" . PHP_EOL;
    echo "SHOPER_PRODUCT_ID: " . (int) $runContext['shoper_product_id'] . PHP_EOL;
    echo "PRODUCT_ID: " . (int) $sourceModel['product_id'] . PHP_EOL;
    echo "PRODUCT_NAME: " . (string) $sourceModel['name'] . PHP_EOL;
    echo "SOURCE_BRAND_NAME: " . (string) ($sourceModel['brand_name'] ?? '(null)') . PHP_EOL;
    echo "SOURCE_SKU: " . (string) $sourceModel['sku'] . PHP_EOL;
    echo "LOCAL_STATUS: " . (string) $validationResult['status'] . PHP_EOL;

    if ($categoryId === null) {
        echo "CATEGORY_ID: (null)" . PHP_EOL;
        echo "CHECK_RESULT: MISSING_CATEGORY_ID" . PHP_EOL;

        return 4;
    }

    echo "CATEGORY_ID: " . $categoryId . PHP_EOL;

    $categoryParams = loadCategoryParameters($pdo, $categoryId);
    $selectedParams = selectCriticalCategoryParameters($categoryParams, $categoryId);
    $parameterResolution = resolveCriticalCategoryParameters($selectedParams, $raw, $config, $categoryId);

    $resolved = $parameterResolution['resolved'] ?? [];
    $missingDefinitions = $parameterResolution['missing_definitions'] ?? [];
    $missingValues = $parameterResolution['missing_values'] ?? [];
    $offerParameters = $parameterResolution['offer_parameters'] ?? [];
    $productParameters = $parameterResolution['product_parameters'] ?? [];

    echo "CATEGORY_PARAMS_IN_DB: " . count($categoryParams) . PHP_EOL;
    echo "SELECTED_PARAMS_KEYS: " . checkParamsJson(array_keys($selectedParams)) . PHP_EOL;
    echo "RESOLVED_COUNT: " . count($resolved) . PHP_EOL;

    foreach ($resolved as $item) {
        if (!is_array($item)) {
            continue;
        }

        $payload = $item['payload'] ?? [];
        $valueText = '';
        if (is_array($payload)) {
            if (isset($payload['valuesIds']) && is_array($payload['valuesIds'])) {
                $valueText = 'valuesIds=' . implode(',', $payload['valuesIds']);
            } elseif (isset($payload['values']) && is_array($payload['values'])) {
                $valueText = 'values=' . implode(' | ', $payload['values']);
            }
        }

        echo "RESOLVED_PARAM: "
            . 'id=' . (string) ($item['parameter_id'] ?? '')
            . ' name=' . (string) ($item['name'] ?? '')
            . ' scope=' . (string) ($item['scope'] ?? '')
            . ' type=' . (string) ($item['type'] ?? '')
            . ' ' . $valueText
            . PHP_EOL;
    }

    echo "MISSING_DEFINITIONS: " . checkParamsJson(array_values($missingDefinitions)) . PHP_EOL;
    echo "MISSING_VALUES: " . checkParamsJson(array_values($missingValues)) . PHP_EOL;
    echo "OFFER_PARAMETERS: " . checkParamsJson($offerParameters) . PHP_EOL;
    echo "PRODUCT_PARAMETERS: " . checkParamsJson($productParameters) . PHP_EOL;
    echo "RESOLVED: " . checkParamsJson($resolved) . PHP_EOL;

    if (!empty($missingDefinitions) || !empty($missingValues)) {
        echo "CHECK_RESULT: MISSING_REQUIRED_PARAMETERS" . PHP_EOL;

        return 5;
    }

    echo "CHECK_RESULT: OK" . PHP_EOL;

    return 0;
}

function checkParamsJson(array $data): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    return $json === false ? '[]' : $json;
}

/**
 * --------------------------------------------------------------------------
 * Allegro account validation
 * --------------------------------------------------------------------------
 */

function validateAllegroAccountExists(PDO $pdo, int $allegroAccountId): void
{
    $stmt = $pdo->prepare("
        SELECT id
        FROM alg_accounts
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $allegroAccountId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException("Allegro account not found in alg_accounts for id={$allegroAccountId}");
    }
}

/**
 * --------------------------------------------------------------------------
 * Load product
 * --------------------------------------------------------------------------
 */

function loadProduct(PDO $pdo, int $shoperProductId): array
{
    $stmt = $pdo->prepare("
        SELECT
            id,
            shoper_product_id,
            sku,
            name,
            price_gross,
            purchase_price_net,
            allegro_price_gross,
            stock,
            raw_json,
            allegro_category_id,
            created_at,
            updated_at
        FROM products
        WHERE shoper_product_id = :sid
        LIMIT 1
    ");
    $stmt->execute([':sid' => $shoperProductId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException("Product not found in products for shoper_product_id={$shoperProductId}");
    }

    return $row;
}

/**
 * --------------------------------------------------------------------------
 * Manual attributes
 * --------------------------------------------------------------------------
 */

function loadManualAttributes(PDO $pdo, int $shoperProductId, ?string $allegroCategoryId): array
{
    $defaults = [
        'ean' => null,
        'working_voltage' => null,
        'rated_current' => null,
        'ip_rating' => null,
        'kind_value_id' => null,
        'brand_value_id' => null,
        'notes' => null,
        'is_ready' => false,
    ];

    if ($shoperProductId <= 0 || $allegroCategoryId === null) {
        return $defaults;
    }

    $stmt = $pdo->prepare("
        SELECT
            ean,
            working_voltage,
            rated_current,
            ip_rating,
            kind_value_id,
            brand_value_id,
            notes,
            is_ready
        FROM alg_product_manual_attributes
        WHERE shoper_product_id = :shoper_product_id
          AND allegro_category_id = :allegro_category_id
        LIMIT 1
    ");
    $stmt->execute([
        ':shoper_product_id' => $shoperProductId,
        ':allegro_category_id' => $allegroCategoryId,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        return $defaults;
    }

    return [
        'ean' => normalizeNullableString($row['ean'] ?? null),
        'working_voltage' => normalizeNullableString($row['working_voltage'] ?? null),
        'rated_current' => normalizeNullableString($row['rated_current'] ?? null),
        'ip_rating' => normalizeNullableString($row['ip_rating'] ?? null),
        'kind_value_id' => normalizeNullableString($row['kind_value_id'] ?? null),
        'brand_value_id' => normalizeNullableString($row['brand_value_id'] ?? null),
        'notes' => normalizeNullableString($row['notes'] ?? null),
        'is_ready' => toBoolDb($row['is_ready'] ?? false),
    ];
}

/**
 * --------------------------------------------------------------------------
 * Product attributes (lokalne fakty o produkcie)
 * --------------------------------------------------------------------------
 */

/**
 * Zwraca lokalne atrybuty produktu WYLACZNIE dla kategorii, ktore ich uzywaja.
 *
 * Dzis jest to jedna kategoria: 322024 (parametr Rodzaj 218961).
 * Dla kazdej innej zwraca pusta tablice, dzieki czemu ksztalt localOfferModel
 * i alg_offers.raw_json pozostaje DOKLADNIE taki jak przed ta zmiana.
 * To jest bramka zakresu: bez niej 121600, 46107, 121619 i 261258 dostalyby
 * nowy klucz w raw_json przy najblizszym wygenerowaniu oferty, mimo ze ich
 * logika parametrow jest nietknieta.
 *
 * Bramka odcina rowniez zapytanie do product_attributes - dla pozostalych
 * kategorii nie wykonuje sie ono w ogole.
 */
function loadProductAttributesForOffer(PDO $pdo, array $sourceModel): array
{
    $categoryId = normalizeNullableString($sourceModel['allegro_category_id'] ?? null);

    if ($categoryId !== '322024') {
        return [];
    }

    return ['kind' => loadProductKind($pdo, (int) $sourceModel['product_id'])];
}

/**
 * Czyta product_attributes.kind dla produktu.
 *
 * Zwraca null, gdy wierszy jest zero ALBO wiecej niz jeden - dwa rozne
 * fakty o rodzaju produktu to stan niejednoznaczny, a nie powod do wyboru
 * pierwszego z brzegu. Fail-closed: null konczy sie missing_values.
 *
 * $productId to products.id, nie shoper_product_id.
 */
function loadProductKind(PDO $pdo, int $productId): ?string
{
    if ($productId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare("
        SELECT value_text
        FROM product_attributes
        WHERE product_id = :product_id
          AND attr_key = 'kind'
    ");
    $stmt->execute([':product_id' => $productId]);

    $rows = $stmt->fetchAll(PDO::FETCH_COLUMN);
    if (!is_array($rows) || count($rows) !== 1) {
        return null;
    }

    return normalizeNullableString($rows[0]);
}

/**
 * --------------------------------------------------------------------------
 * Build source model
 * --------------------------------------------------------------------------
 */

function buildSourceModel(array $productRow): array
{
    $raw = decodeJsonObject((string) ($productRow['raw_json'] ?? ''), 'products.raw_json');

    $images = [];
    $rawImages = $raw['integrator']['images'] ?? [];
    if (is_array($rawImages)) {
        foreach ($rawImages as $img) {
            if (!is_array($img)) {
                continue;
            }
            $url = trim((string) ($img['url'] ?? ''));
            if ($url === '') {
                continue;
            }

            $images[] = [
                'url' => $url,
                'is_main' => (int) ($img['is_main'] ?? 0),
                'sort_order' => (int) ($img['sort_order'] ?? 0),
                'name' => (string) ($img['name'] ?? ''),
            ];
        }
    }

    usort($images, static function (array $a, array $b): int {
        $cmp = ($b['is_main'] <=> $a['is_main']);
        if ($cmp !== 0) {
            return $cmp;
        }
        return ($a['sort_order'] <=> $b['sort_order']);
    });

    $descriptionRaw = '';
    if (isset($raw['translations']['pl_PL']['description']) && is_string($raw['translations']['pl_PL']['description'])) {
        $descriptionRaw = $raw['translations']['pl_PL']['description'];
    }

    $shortDescriptionRaw = '';
    if (isset($raw['translations']['pl_PL']['short_description']) && is_string($raw['translations']['pl_PL']['short_description'])) {
        $shortDescriptionRaw = $raw['translations']['pl_PL']['short_description'];
    }

    $plActiveRaw = $raw['translations']['pl_PL']['active'] ?? null;
    $stockActiveRaw = $raw['stock']['active'] ?? null;

    $brandName = firstNonEmptyString([
        $raw['integrator']['brand']['brand_name'] ?? null,
        $raw['brand_name'] ?? null,
        $raw['producer_name'] ?? null,
    ]);

    $producerName = firstNonEmptyString([
        $raw['producer_name'] ?? null,
    ]);

    return [
        'product_id' => (int) ($productRow['id'] ?? 0),
        'shoper_product_id' => (int) ($productRow['shoper_product_id'] ?? 0),
        'sku' => (string) ($productRow['sku'] ?? ''),
        'name' => (string) ($productRow['name'] ?? ''),
        'purchase_price_net' => normalizeNullableFloat($productRow['purchase_price_net'] ?? null),
        'allegro_price_gross' => normalizeNullableFloat($productRow['allegro_price_gross'] ?? null),
        'price_gross' => normalizeNullableFloat($productRow['price_gross'] ?? null),
        'stock' => normalizeInt($productRow['stock'] ?? 0),
        'allegro_category_id' => normalizeNullableString($productRow['allegro_category_id'] ?? null),
        'brand_name' => $brandName,
        'producer_name' => $producerName,
        'images' => $images,
        'description_raw' => $descriptionRaw,
        'short_description_raw' => $shortDescriptionRaw,
        'pl_active' => toBoolDb($plActiveRaw),
        'pl_active_raw' => $plActiveRaw,
        'stock_active' => toBoolDb($stockActiveRaw),
        'stock_active_raw' => $stockActiveRaw,
        'raw_json' => $raw,
        'product_updated_at' => (string) ($productRow['updated_at'] ?? ''),
        'source_hash' => sha1(json_encode([
            'product_id' => (int) ($productRow['id'] ?? 0),
            'name' => (string) ($productRow['name'] ?? ''),
            'purchase_price_net' => $productRow['purchase_price_net'] ?? null,
            'allegro_price_gross' => $productRow['allegro_price_gross'] ?? null,
            'stock' => $productRow['stock'] ?? null,
            'allegro_category_id' => $productRow['allegro_category_id'] ?? null,
            'raw_json' => $raw,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
    ];
}

function assertProductIsActiveForOffer(array $sourceModel): void
{
    $plActive = (bool) ($sourceModel['pl_active'] ?? false);
    $stockActive = (bool) ($sourceModel['stock_active'] ?? false);

    if ($plActive && $stockActive) {
        return;
    }

    $shoperProductId = (int) ($sourceModel['shoper_product_id'] ?? 0);
    $plRaw = $sourceModel['pl_active_raw'] ?? null;
    $stockRaw = $sourceModel['stock_active_raw'] ?? null;

    $plRawText = is_scalar($plRaw) || $plRaw === null
        ? var_export($plRaw, true)
        : json_encode($plRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    $stockRawText = is_scalar($stockRaw) || $stockRaw === null
        ? var_export($stockRaw, true)
        : json_encode($stockRaw, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    throw new RuntimeException(
        "Produkt jest nieaktywny w Shoper: wymagane translations.pl_PL.active = 1 i stock.active = 1 "
        . "(shoper_product_id={$shoperProductId}, translations.pl_PL.active={$plRawText}, stock.active={$stockRawText})"
    );
}

/**
 * --------------------------------------------------------------------------
 * Resolve pricing and pack
 * --------------------------------------------------------------------------
 */

function resolvePricingAndPack(array $sourceModel, array $config): array
{
    $warnings = [];
    $errors = [];

    $sourceStock = max(0, (int) ($sourceModel['stock'] ?? 0));

    $marginMultiplier = (float) (($config['allegro_pricing']['margin_multiplier'] ?? 1.20));
    $vatMultiplier = (float) (($config['allegro_pricing']['vat_multiplier'] ?? 1.23));
    $commissionMultiplier = (float) (($config['allegro_pricing']['commission_multiplier'] ?? 1.08));

    $unitPriceSource = 'products.allegro_price_gross';
    $unitPriceGross = normalizeNullableFloat($sourceModel['allegro_price_gross'] ?? null);

    if ($unitPriceGross === null || $unitPriceGross <= 0) {
        $purchasePriceNet = normalizeNullableFloat($sourceModel['purchase_price_net'] ?? null);

        if ($purchasePriceNet !== null && $purchasePriceNet > 0) {
            $unitPriceGross = round($purchasePriceNet * $marginMultiplier * $vatMultiplier * $commissionMultiplier, 2);
            $unitPriceSource = 'computed_fallback_from_purchase_price_net';
            $warnings[] = buildIssue('PRICE_FALLBACK_USED', 'Used fallback price computed from purchase_price_net', 'warning');
        } else {
            $unitPriceGross = null;
            $errors[] = buildIssue('MISSING_VALID_PRICE', 'No valid allegro_price_gross and no valid purchase_price_net fallback', 'error');
        }
    }

    if ($unitPriceGross !== null) {
        $unitPriceGross = round($unitPriceGross, 2);
        if ($unitPriceGross <= 0) {
            $errors[] = buildIssue('NON_POSITIVE_UNIT_PRICE', 'Resolved unit price is not positive', 'error');
        }
    }

    $packingEnabled = false;
    $packQty = 1;

    if ($unitPriceGross !== null && $unitPriceGross > 0 && $unitPriceGross < 1.00) {
        $packingEnabled = true;
        $minPackQty = (int) ceil(1.00 / $unitPriceGross);
        $packQty = choosePackQty($minPackQty);
        $warnings[] = buildIssue('PACKING_ENABLED', 'Packing enabled because unit price is below 1 PLN', 'warning');
    }

    $offerPrice = 0.00;
    if ($unitPriceGross !== null && $unitPriceGross > 0) {
        $offerPrice = round($unitPriceGross * $packQty, 2);
        if ($offerPrice < 1.00) {
            $offerPrice = 1.00;
        }
    }

    $offerStock = $packQty > 1
        ? (int) floor($sourceStock / $packQty)
        : $sourceStock;

    if ($offerStock < 0) {
        $offerStock = 0;
    }

    if ($packQty > 500) {
        $warnings[] = buildIssue('HIGH_PACK_QTY', 'Pack quantity is unusually high and may require manual review', 'warning');
    }

    if ($offerStock <= 0) {
        $errors[] = buildIssue('OFFER_STOCK_ZERO', 'Offer stock is zero after pricing/pack calculation', 'error');
    }

    return [
        'unit_price_gross' => $unitPriceGross,
        'unit_price_source' => $unitPriceSource,
        'packing_enabled' => $packingEnabled,
        'pack_qty' => $packQty,
        'offer_price' => $offerPrice,
        'source_stock' => $sourceStock,
        'offer_stock' => $offerStock,
        'warnings' => $warnings,
        'errors' => $errors,
    ];
}

/**
 * --------------------------------------------------------------------------
 * Build offer content
 * --------------------------------------------------------------------------
 */

function buildOfferContent(array $sourceModel, array $pricingModel): array
{
    $baseName = normalizeOfferName((string) ($sourceModel['name'] ?? ''));
    if ($baseName === '') {
        $baseName = 'Produkt ' . (int) ($sourceModel['shoper_product_id'] ?? 0);
    }

    $packQty = (int) ($pricingModel['pack_qty'] ?? 1);
    $offerName = $packQty > 1
        ? $baseName . ' - ' . $packQty . ' szt.'
        : $baseName;

    $descriptionSource = trim((string) ($sourceModel['description_raw'] ?? ''));
    if ($descriptionSource === '') {
        $descriptionSource = trim((string) ($sourceModel['short_description_raw'] ?? ''));
    }

    $descriptionV1 = buildDescriptionV1($descriptionSource, $packQty);

    return [
        'offer_name' => $offerName,
        'description_v1' => $descriptionV1,
    ];
}

/**
 * --------------------------------------------------------------------------
 * Build local offer model
 * --------------------------------------------------------------------------
 */

function buildLocalOfferModel(
    array $runContext,
    array $sourceModel,
    array $pricingModel,
    array $contentModel,
    array $manualAttributes,
    array $productAttributes = []
): array {
    $offerType = ((int) ($pricingModel['pack_qty'] ?? 1) > 1)
        ? OFFER_TYPE_PACK
        : OFFER_TYPE_BASE;

    $localModel = [
        'meta' => [
            'generator_version' => (string) ($runContext['generator_version'] ?? GENERATOR_VERSION),
            'generated_at' => date('Y-m-d H:i:s'),
            'sandbox' => (bool) ($runContext['sandbox'] ?? true),
            'build_payload' => (bool) ($runContext['build_payload'] ?? true),
        ],
        'source' => [
            'product_id' => (int) $sourceModel['product_id'],
            'shoper_product_id' => (int) $sourceModel['shoper_product_id'],
            'sku' => (string) $sourceModel['sku'],
            'brand_name' => $sourceModel['brand_name'] ?? null,
            'producer_name' => $sourceModel['producer_name'] ?? null,
            'allegro_account_id' => (int) $runContext['allegro_account_id'],
            'allegro_category_id' => $sourceModel['allegro_category_id'],
            'source_hash' => (string) $sourceModel['source_hash'],
            'product_updated_at' => (string) $sourceModel['product_updated_at'],
        ],
        'manual_attributes' => [
            'ean' => $manualAttributes['ean'] ?? null,
            'working_voltage' => $manualAttributes['working_voltage'] ?? null,
            'rated_current' => $manualAttributes['rated_current'] ?? null,
            'ip_rating' => $manualAttributes['ip_rating'] ?? null,
            'kind_value_id' => $manualAttributes['kind_value_id'] ?? null,
            'brand_value_id' => $manualAttributes['brand_value_id'] ?? null,
            'notes' => $manualAttributes['notes'] ?? null,
            'is_ready' => (bool) ($manualAttributes['is_ready'] ?? false),
        ],
        'pricing' => [
            'purchase_price_net' => $sourceModel['purchase_price_net'],
            'allegro_price_gross_source' => $sourceModel['allegro_price_gross'],
            'unit_price_gross' => $pricingModel['unit_price_gross'],
            'unit_price_source' => $pricingModel['unit_price_source'],
            'packing_enabled' => (bool) $pricingModel['packing_enabled'],
            'pack_qty' => (int) $pricingModel['pack_qty'],
            'offer_price' => (float) $pricingModel['offer_price'],
        ],
        'stock' => [
            'source_stock' => (int) $pricingModel['source_stock'],
            'offer_stock' => (int) $pricingModel['offer_stock'],
        ],
        'content' => [
            'offer_name' => (string) $contentModel['offer_name'],
            'description_v1' => (string) $contentModel['description_v1'],
            'images' => $sourceModel['images'],
            'images_count' => count($sourceModel['images']),
            'allegro_category_id' => $sourceModel['allegro_category_id'],
        ],
        'issues' => [
            'errors' => array_values($pricingModel['errors'] ?? []),
            'warnings' => array_values($pricingModel['warnings'] ?? []),
        ],
        'offer_type' => $offerType,
        'validation' => [
            'is_valid' => false,
            'requires_manual_review' => false,
            'errors' => [],
            'warnings' => [],
            'status' => 'generated',
        ],
    ];

    // Lokalne fakty o produkcie z product_attributes.
    // Klucz dodawany WYLACZNIE gdy wolajacy go dostarczyl, czyli dzis wylacznie
    // dla kategorii 322024 (patrz loadProductAttributesForOffer).
    // Dla pozostalych kategorii $productAttributes jest puste i ksztalt
    // localOfferModel oraz alg_offers.raw_json pozostaje bez zmian.
    // Blok jest addytywny i nie wchodzi do source_hash.
    if ($productAttributes !== []) {
        $localModel['product_attributes'] = [
            'kind' => $productAttributes['kind'] ?? null,
        ];
    }

    if (!empty($runContext['build_payload'])) {
        $localModel['payload_draft_preview'] = buildMinimalPayloadDraftPreview($localModel);
    }

    return $localModel;
}

/**
 * --------------------------------------------------------------------------
 * Validate local offer
 * --------------------------------------------------------------------------
 */

function validateLocalOffer(array $localOfferModel): array
{
    $errors = [];
    $warnings = [];

    $errors = array_merge($errors, $localOfferModel['issues']['errors'] ?? []);
    $warnings = array_merge($warnings, $localOfferModel['issues']['warnings'] ?? []);

    if ($localOfferModel['pricing']['unit_price_gross'] === null) {
        $errors[] = buildIssue('UNIT_PRICE_NULL', 'Unit price is null after pricing resolution', 'error');
    }

    if ((float) ($localOfferModel['pricing']['offer_price'] ?? 0) <= 0) {
        $errors[] = buildIssue('INVALID_OFFER_PRICE', 'Offer price is not positive', 'error');
    }

    if ((int) ($localOfferModel['stock']['offer_stock'] ?? 0) <= 0) {
        $errors[] = buildIssue('INVALID_OFFER_STOCK', 'Offer stock is zero or negative', 'error');
    }

    if (trim((string) ($localOfferModel['content']['offer_name'] ?? '')) === '') {
        $errors[] = buildIssue('EMPTY_OFFER_NAME', 'Offer name is empty', 'error');
    }

    if (normalizeNullableString($localOfferModel['content']['allegro_category_id'] ?? null) === null) {
        $errors[] = buildIssue('MISSING_CATEGORY_ID', 'allegro_category_id is missing', 'error');
    }

    if ((int) ($localOfferModel['content']['images_count'] ?? 0) === 0) {
        $warnings[] = buildIssue('NO_IMAGES', 'Offer has no images in local model', 'warning');
    }

    if (trim((string) ($localOfferModel['content']['description_v1'] ?? '')) === '') {
        $warnings[] = buildIssue('EMPTY_DESCRIPTION', 'Description v1 is empty after cleanup', 'warning');
    }

    if ((string) ($localOfferModel['pricing']['unit_price_source'] ?? '') === 'computed_fallback_from_purchase_price_net') {
        $warnings[] = buildIssue('PRICE_FROM_FALLBACK', 'Offer uses fallback price source', 'warning');
    }

    if ((int) ($localOfferModel['pricing']['pack_qty'] ?? 1) > 500) {
        $warnings[] = buildIssue('MANUAL_REVIEW_PACK_HIGH', 'Pack quantity is high and should be reviewed manually', 'warning');
    }

    $isValid = count($errors) === 0;
    $requiresManualReview = $isValid && hasManualReviewCondition($warnings);

    $status = 'invalid';
    if ($isValid && $requiresManualReview) {
        $status = 'manual_review';
    } elseif ($isValid) {
        $status = 'ready_to_sync';
    }

    $localOfferModel['validation'] = [
        'is_valid' => $isValid,
        'requires_manual_review' => $requiresManualReview,
        'errors' => array_values($errors),
        'warnings' => array_values($warnings),
        'status' => $status,
    ];

    return [
        'status' => $status,
        'is_valid' => $isValid,
        'requires_manual_review' => $requiresManualReview,
        'errors' => array_values($errors),
        'warnings' => array_values($warnings),
        'local_offer_model' => $localOfferModel,
    ];
}

/**
 * --------------------------------------------------------------------------
 * Build alg_offers row
 * --------------------------------------------------------------------------
 */

function buildAlgOffersRow(array $localOfferModel, array $validationResult): array
{
    return [
        'product_id' => (int) $localOfferModel['source']['product_id'],
        'allegro_account_id' => (int) $localOfferModel['source']['allegro_account_id'],
        'offer_type' => (int) $localOfferModel['offer_type'],
        'allegro_offer_id' => null,
        'status' => (string) $validationResult['status'],
        'last_price_gross' => round((float) ($localOfferModel['pricing']['offer_price'] ?? 0), 2),
        'last_stock' => (int) ($localOfferModel['stock']['offer_stock'] ?? 0),
        'raw_json' => jsonEncodeOrThrow($localOfferModel, 'alg_offers.raw_json'),
    ];
}

/**
 * --------------------------------------------------------------------------
 * Save alg offer
 * --------------------------------------------------------------------------
 */

function saveAlgOffer(PDO $pdo, array $algOfferRow): array
{
    $existing = findExistingAlgOffer(
        $pdo,
        (int) $algOfferRow['product_id'],
        (int) $algOfferRow['allegro_account_id'],
        (int) $algOfferRow['offer_type']
    );

    if ($existing) {
        $stmt = $pdo->prepare("
            UPDATE alg_offers
            SET
                status = :status,
                last_price_gross = :last_price_gross,
                last_stock = :last_stock,
                raw_json = :raw_json,
                updated_at = NOW()
            WHERE id = :id
        ");
        $stmt->execute([
            ':status' => $algOfferRow['status'],
            ':last_price_gross' => $algOfferRow['last_price_gross'],
            ':last_stock' => $algOfferRow['last_stock'],
            ':raw_json' => $algOfferRow['raw_json'],
            ':id' => (int) $existing['id'],
        ]);

        return [
            'mode' => 'update',
            'alg_offer_id' => (int) $existing['id'],
            'preserved_allegro_offer_id' => $existing['allegro_offer_id'],
        ];
    }

    $stmt = $pdo->prepare("
        INSERT INTO alg_offers
            (product_id, allegro_account_id, offer_type, allegro_offer_id, status, last_price_gross, last_stock, raw_json, created_at, updated_at)
        VALUES
            (:product_id, :allegro_account_id, :offer_type, :allegro_offer_id, :status, :last_price_gross, :last_stock, :raw_json, NOW(), NOW())
    ");
    $stmt->execute([
        ':product_id' => $algOfferRow['product_id'],
        ':allegro_account_id' => $algOfferRow['allegro_account_id'],
        ':offer_type' => $algOfferRow['offer_type'],
        ':allegro_offer_id' => $algOfferRow['allegro_offer_id'],
        ':status' => $algOfferRow['status'],
        ':last_price_gross' => $algOfferRow['last_price_gross'],
        ':last_stock' => $algOfferRow['last_stock'],
        ':raw_json' => $algOfferRow['raw_json'],
    ]);

    return [
        'mode' => 'insert',
        'alg_offer_id' => (int) $pdo->lastInsertId(),
        'preserved_allegro_offer_id' => null,
    ];
}

/**
 * --------------------------------------------------------------------------
 * Send stage
 * --------------------------------------------------------------------------
 */

function sendAlgOfferFromDb(PDO $pdo, array $config, int $algOfferId): array
{
    $algOffer = loadAlgOfferForSend($pdo, $algOfferId);

    if ((string) $algOffer['status'] !== 'ready_to_sync') {
        return [
            'mode' => 'send_skipped',
            'reason' => 'status_not_ready_to_sync',
            'status_before_send' => (string) $algOffer['status'],
        ];
    }

    $raw = decodeJsonObject((string) $algOffer['raw_json'], 'alg_offers.raw_json');
    $categoryId = normalizeNullableString($raw['content']['allegro_category_id'] ?? ($raw['source']['allegro_category_id'] ?? null));

    if ($categoryId === null) {
        $precheck = [
            'mode' => 'send_precheck_failed',
            'status_after_send' => 'sync_error',
            'http_code' => 0,
            'allegro_offer_id' => null,
            'error_type' => 'precheck_error',
            'error_code' => 'MISSING_CATEGORY_ID',
            'error_message' => 'Missing allegro_category_id before send',
            'reason' => 'missing_category_id',
            'parameter_resolution' => null,
        ];
        updateAlgOfferAfterPrecheckFailure($pdo, $algOffer, $raw, $precheck);
        return $precheck;
    }

    $categoryParams = loadCategoryParameters($pdo, $categoryId);
    $selectedParams = selectCriticalCategoryParameters($categoryParams, $categoryId);
    $parameterResolution = resolveCriticalCategoryParameters($selectedParams, $raw, $config, $categoryId);

    if (!empty($parameterResolution['missing_definitions']) || !empty($parameterResolution['missing_values'])) {
        echo "DEBUG_CATEGORY_ID: " . $categoryId . PHP_EOL;
        echo "DEBUG_WANTED_KEYS: " . json_encode(array_keys(getWantedCriticalParameters($categoryId)), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        echo "DEBUG_SELECTED_PARAMS_KEYS: " . json_encode(array_keys($selectedParams), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        echo "DEBUG_SELECTED_PARAMS: " . json_encode($selectedParams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        echo "DEBUG_PARAMETER_RESOLUTION: " . json_encode($parameterResolution, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;


        $parts = [];
        if (!empty($parameterResolution['missing_definitions'])) {
            $parts[] = 'missing parameter definitions: ' . implode(', ', $parameterResolution['missing_definitions']);
        }
        if (!empty($parameterResolution['missing_values'])) {
            $parts[] = 'missing parameter values: ' . implode(', ', $parameterResolution['missing_values']);
        }

        $precheck = [
            'mode' => 'send_precheck_failed',
            'status_after_send' => 'sync_error',
            'http_code' => 0,
            'allegro_offer_id' => null,
            'error_type' => 'precheck_error',
            'error_code' => 'MISSING_REQUIRED_PARAMETERS',
            'error_message' => 'Send blocked by parameter precheck: ' . implode('; ', $parts),
            'reason' => 'missing_required_parameters',
            'parameter_resolution' => $parameterResolution,
        ];
        updateAlgOfferAfterPrecheckFailure($pdo, $algOffer, $raw, $precheck);
        return $precheck;
    }

    $payload = buildFinalAllegroPayload($raw, $parameterResolution);
    $imageUrls = $payload['productSet'][0]['product']['images'] ?? [];
    if (!is_array($imageUrls)) {
        $imageUrls = [];
    }

    $filteredImageUrls = filterReachableImageUrls($imageUrls);
    $payload['productSet'][0]['product']['images'] = $filteredImageUrls;

    if (count($filteredImageUrls) === 0) {
        $precheck = [
            'mode' => 'send_precheck_failed',
            'status_after_send' => 'sync_error',
            'http_code' => 0,
            'allegro_offer_id' => null,
            'error_type' => 'precheck_error',
            'error_code' => 'NO_VALID_IMAGES',
            'error_message' => 'Send blocked: no reachable images after image filter',
            'reason' => 'no_valid_images_after_filter',
            'parameter_resolution' => $parameterResolution,
        ];
        updateAlgOfferAfterPrecheckFailure($pdo, $algOffer, $raw, $precheck);
        return $precheck;
    }

    $syncState = buildSyncStateBeforeSend($raw, $parameterResolution);
    updateAlgOfferSyncPending($pdo, $algOffer, $raw, $syncState);

    $auth = loadAllegroAccountAuth($pdo, (int) $algOffer['allegro_account_id']);
    $tokenData = refreshAccessToken($pdo, $config, $auth);

    $httpResult = sendDraftOfferToAllegro($config, $tokenData['access_token'], $payload);
    $parsed = parseAllegroSendResult($httpResult);
    $parsed['parameter_resolution'] = $parameterResolution;

    updateAlgOfferAfterSend($pdo, $algOffer, $raw, $payload, $httpResult, $parsed);

    return $parsed;
}

function loadAlgOfferForSend(PDO $pdo, int $algOfferId): array
{
    $stmt = $pdo->prepare("
        SELECT
            id,
            product_id,
            allegro_account_id,
            offer_type,
            allegro_offer_id,
            status,
            last_price_gross,
            last_stock,
            raw_json,
            updated_at,
            created_at
        FROM alg_offers
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $algOfferId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new RuntimeException("alg_offers record not found for id={$algOfferId}");
    }

    return $row;
}

function buildFinalAllegroPayload(array $raw, array $parameterResolution): array
{
    $preview = $raw['payload_draft_preview'] ?? null;
    if (!is_array($preview)) {
        throw new RuntimeException('Missing payload_draft_preview in alg_offers.raw_json');
    }

    if (!isset($preview['productSet'][0]['product']) || !is_array($preview['productSet'][0]['product'])) {
        throw new RuntimeException('Invalid payload_draft_preview structure: missing productSet[0].product');
    }

    $payload = $preview;
    $payload['parameters'] = array_values($parameterResolution['offer_parameters']);
    $payload['productSet'][0]['product']['parameters'] = array_values($parameterResolution['product_parameters']);

    return $payload;
}

function buildSyncStateBeforeSend(array $raw, array $parameterResolution): array
{
    $sync = $raw['sync'] ?? [];
    if (!is_array($sync)) {
        $sync = [];
    }

    $sync['is_sent_to_allegro'] = false;
    $sync['sandbox_mode'] = true;
    $sync['last_attempt_at'] = date('Y-m-d H:i:s');
    $sync['last_request_type'] = 'create_draft';
    $sync['last_http_code'] = null;
    $sync['last_error_type'] = null;
    $sync['last_error_code'] = null;
    $sync['last_error_message'] = null;
    $sync['parameter_resolution'] = $parameterResolution;

    return $sync;
}

function updateAlgOfferSyncPending(PDO $pdo, array $algOffer, array $raw, array $syncState): void
{
    $raw['sync'] = $syncState;

    $stmt = $pdo->prepare("
        UPDATE alg_offers
        SET
            status = :status,
            raw_json = :raw_json,
            updated_at = NOW()
        WHERE id = :id
    ");
    $stmt->execute([
        ':status' => 'sync_pending',
        ':raw_json' => jsonEncodeOrThrow($raw, 'alg_offers.raw_json.sync_pending'),
        ':id' => (int) $algOffer['id'],
    ]);
}

function loadAllegroAccountAuth(PDO $pdo, int $allegroAccountId): array
{
    $stmt = $pdo->prepare("
        SELECT id, refresh_token
        FROM alg_accounts
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $allegroAccountId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        throw new RuntimeException("alg_accounts record not found for id={$allegroAccountId}");
    }

    $refreshToken = trim((string) ($row['refresh_token'] ?? ''));
    if ($refreshToken === '') {
        throw new RuntimeException("Missing refresh_token in alg_accounts for id={$allegroAccountId}");
    }

    return [
        'id' => (int) $row['id'],
        'refresh_token' => $refreshToken,
    ];
}

function refreshAccessToken(PDO $pdo, array $config, array $auth): array
{
    $allegro = new AllegroApi($config['allegro'] ?? []);
    $tokenRes = $allegro->refresh((string) $auth['refresh_token']);

    $httpCode = (int) ($tokenRes['http_code'] ?? 0);
    if ($httpCode < 200 || $httpCode >= 300) {
        $rawShort = substr((string) ($tokenRes['raw'] ?? ''), 0, 500);
        throw new RuntimeException("Refresh token failed. HTTP={$httpCode} RAW(first500)={$rawShort}");
    }

    $newRefresh = trim((string) ($tokenRes['json']['refresh_token'] ?? ''));
    if ($newRefresh !== '' && $newRefresh !== (string) $auth['refresh_token']) {
        $stmt = $pdo->prepare("
            UPDATE alg_accounts
            SET refresh_token = :refresh_token
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([
            ':refresh_token' => $newRefresh,
            ':id' => (int) $auth['id'],
        ]);
        $auth['refresh_token'] = $newRefresh;
    }

    $accessToken = trim((string) ($tokenRes['json']['access_token'] ?? ''));
    if ($accessToken === '') {
        throw new RuntimeException('Missing access_token in Allegro refresh response');
    }

    return [
        'access_token' => $accessToken,
        'refresh_token' => (string) $auth['refresh_token'],
        'token_http_code' => $httpCode,
        'token_raw' => (string) ($tokenRes['raw'] ?? ''),
        'token_json' => $tokenRes['json'] ?? null,
    ];
}

function sendDraftOfferToAllegro(array $config, string $accessToken, array $payload): array
{
    $apiBase = rtrim((string) ($config['allegro']['api_base'] ?? ''), '/');
    if ($apiBase === '') {
        throw new RuntimeException('Missing allegro.api_base in config.php');
    }

    $url = $apiBase . '/sale/product-offers';
    $payloadJson = jsonEncodeCompactOrThrow($payload, 'allegro.request_payload');

    $ch = curl_init($url);
    if ($ch === false) {
        throw new RuntimeException('curl_init failed');
    }

    $headers = [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/vnd.allegro.public.v1+json',
        'Content-Type: application/vnd.allegro.public.v1+json',
        'Accept-Language: pl-PL',
    ];

    $responseHeaders = [];
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_POSTFIELDS => $payloadJson,
        CURLOPT_HEADERFUNCTION => static function ($ch, $line) use (&$responseHeaders) {
            $len = strlen($line);
            $line = trim($line);
            if ($line !== '' && strpos($line, ':') !== false) {
                [$k, $v] = explode(':', $line, 2);
                $responseHeaders[strtolower(trim($k))] = trim($v);
            }
            return $len;
        },
        CURLOPT_TIMEOUT => 60,
    ]);

    $rawResp = curl_exec($ch);
    if ($rawResp === false) {
        $err = curl_error($ch);
        curl_close($ch);

        return [
            'http_code' => 0,
            'headers' => [],
            'json' => null,
            'raw' => '',
            'curl_error' => $err,
            'request_payload' => $payload,
        ];
    }

    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $respJson = json_decode((string) $rawResp, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        $respJson = null;
    }

    return [
        'http_code' => $httpCode,
        'headers' => $responseHeaders,
        'json' => $respJson,
        'raw' => (string) $rawResp,
        'curl_error' => null,
        'request_payload' => $payload,
    ];
}

function parseAllegroSendResult(array $httpResult): array
{
    $httpCode = (int) ($httpResult['http_code'] ?? 0);
    $headers = is_array($httpResult['headers'] ?? null) ? $httpResult['headers'] : [];
    $json = $httpResult['json'] ?? null;
    $raw = (string) ($httpResult['raw'] ?? '');
    $curlError = $httpResult['curl_error'] ?? null;
    $location = (string) ($headers['location'] ?? '');

    $parsed = [
        'mode' => 'send_attempted',
        'http_code' => $httpCode,
        'status_after_send' => 'sync_error',
        'allegro_offer_id' => null,
        'location' => $location !== '' ? $location : null,
        'error_type' => null,
        'error_code' => null,
        'error_message' => null,
        'errors' => [],
        'validation_errors' => [],
    ];

    if ($curlError !== null && $curlError !== '') {
        $parsed['error_type'] = 'transport_error';
        $parsed['error_message'] = $curlError;
        return $parsed;
    }

    $errors = [];
    if (is_array($json['errors'] ?? null)) {
        $errors = $json['errors'];
    }

    $validationErrors = [];
    if (is_array($json['validation']['errors'] ?? null)) {
        $validationErrors = $json['validation']['errors'];
    }

    $parsed['errors'] = $errors;
    $parsed['validation_errors'] = $validationErrors;

    if ($httpCode >= 200 && $httpCode < 300) {
        $parsed['status_after_send'] = 'synced';
        $parsed['allegro_offer_id'] = extractAllegroOfferId($json, $location);
        return $parsed;
    }

    if ($httpCode === 401 || $httpCode === 403) {
        $parsed['error_type'] = 'auth_error';
        $parsed['error_message'] = firstErrorMessage($errors, $validationErrors, $raw, 'Authorization failed');
        $parsed['error_code'] = firstErrorCode($errors, $validationErrors);
        return $parsed;
    }

    if (!empty($errors) || !empty($validationErrors) || ($httpCode >= 400 && $httpCode < 500)) {
        $parsed['error_type'] = 'validation_error';
        $parsed['error_message'] = firstErrorMessage($errors, $validationErrors, $raw, 'Validation failed');
        $parsed['error_code'] = firstErrorCode($errors, $validationErrors);
        return $parsed;
    }

    if ($httpCode >= 500) {
        $parsed['error_type'] = 'api_error';
        $parsed['error_message'] = firstErrorMessage($errors, $validationErrors, $raw, 'Allegro API server error');
        $parsed['error_code'] = firstErrorCode($errors, $validationErrors);
        return $parsed;
    }

    $parsed['error_type'] = 'api_error';
    $parsed['error_message'] = firstErrorMessage($errors, $validationErrors, $raw, 'Unexpected Allegro API error');
    $parsed['error_code'] = firstErrorCode($errors, $validationErrors);

    return $parsed;
}

function updateAlgOfferAfterSend(PDO $pdo, array $algOffer, array $rawBeforeSend, array $payload, array $httpResult, array $parsed): void
{
    $raw = $rawBeforeSend;

    $sync = $raw['sync'] ?? [];
    if (!is_array($sync)) {
        $sync = [];
    }

    $sync['is_sent_to_allegro'] = ($parsed['status_after_send'] === 'synced');
    $sync['sandbox_mode'] = true;
    $sync['last_attempt_at'] = $sync['last_attempt_at'] ?? date('Y-m-d H:i:s');
    $sync['last_http_code'] = (int) ($parsed['http_code'] ?? 0);
    $sync['last_request_type'] = 'create_draft';
    $sync['last_error_type'] = $parsed['error_type'] ?? null;
    $sync['last_error_code'] = $parsed['error_code'] ?? null;
    $sync['last_error_message'] = $parsed['error_message'] ?? null;
    $sync['location_header'] = $parsed['location'] ?? null;
    $sync['allegro_offer_id'] = $parsed['allegro_offer_id'] ?? null;
    $sync['parameter_resolution'] = $parsed['parameter_resolution'] ?? ($sync['parameter_resolution'] ?? null);

    if ($parsed['status_after_send'] === 'synced') {
        $sync['last_success_at'] = date('Y-m-d H:i:s');
    }

    $sync['request'] = [
        'payload' => $payload,
    ];

    $sync['response'] = [
        'http_code' => (int) ($httpResult['http_code'] ?? 0),
        'headers' => is_array($httpResult['headers'] ?? null) ? $httpResult['headers'] : [],
        'json' => $httpResult['json'] ?? null,
        'raw' => (string) ($httpResult['raw'] ?? ''),
        'curl_error' => $httpResult['curl_error'] ?? null,
        'errors' => $parsed['errors'] ?? [],
        'validation_errors' => $parsed['validation_errors'] ?? [],
    ];

    $raw['sync'] = $sync;

    $allegroOfferIdToSave = $algOffer['allegro_offer_id'];
    if (($parsed['status_after_send'] ?? '') === 'synced' && !empty($parsed['allegro_offer_id'])) {
        $allegroOfferIdToSave = (string) $parsed['allegro_offer_id'];
    }

    $stmt = $pdo->prepare("
        UPDATE alg_offers
        SET
            status = :status,
            allegro_offer_id = :allegro_offer_id,
            raw_json = :raw_json,
            updated_at = NOW()
        WHERE id = :id
    ");
    $stmt->execute([
        ':status' => (string) $parsed['status_after_send'],
        ':allegro_offer_id' => $allegroOfferIdToSave,
        ':raw_json' => jsonEncodeOrThrow($raw, 'alg_offers.raw_json.after_send'),
        ':id' => (int) $algOffer['id'],
    ]);
}

function updateAlgOfferAfterPrecheckFailure(PDO $pdo, array $algOffer, array $rawBeforeSend, array $precheck): void
{
    $raw = $rawBeforeSend;

    $sync = $raw['sync'] ?? [];
    if (!is_array($sync)) {
        $sync = [];
    }

    $sync['is_sent_to_allegro'] = false;
    $sync['sandbox_mode'] = true;
    $sync['last_attempt_at'] = date('Y-m-d H:i:s');
    $sync['last_request_type'] = 'create_draft';
    $sync['last_http_code'] = 0;
    $sync['last_error_type'] = $precheck['error_type'] ?? 'precheck_error';
    $sync['last_error_code'] = $precheck['error_code'] ?? 'PRECHECK_FAILED';
    $sync['last_error_message'] = $precheck['error_message'] ?? 'Send blocked by precheck';
    $sync['parameter_resolution'] = $precheck['parameter_resolution'] ?? null;
    $sync['request'] = null;
    $sync['response'] = null;

    $raw['sync'] = $sync;

    $stmt = $pdo->prepare("
        UPDATE alg_offers
        SET
            status = :status,
            raw_json = :raw_json,
            updated_at = NOW()
        WHERE id = :id
    ");
    $stmt->execute([
        ':status' => (string) ($precheck['status_after_send'] ?? 'sync_error'),
        ':raw_json' => jsonEncodeOrThrow($raw, 'alg_offers.raw_json.precheck_failure'),
        ':id' => (int) $algOffer['id'],
    ]);
}

/**
 * --------------------------------------------------------------------------
 * Category parameters
 * --------------------------------------------------------------------------
 */

function loadCategoryParameters(PDO $pdo, string $categoryId): array
{
    $stmt = $pdo->prepare("
        SELECT
            category_id,
            parameter_id,
            name,
            scope,
            type,
            required,
            required_for_product,
            describes_product,
            raw_json
        FROM alg_category_parameters
        WHERE category_id = :category_id
        ORDER BY parameter_id ASC
    ");
    $stmt->execute([':category_id' => $categoryId]);

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (!is_array($rows)) {
        return [];
    }

    return $rows;
}

function selectCriticalCategoryParameters(array $rows, string $categoryId): array
{
    $wantedRaw = getWantedCriticalParameters($categoryId);
    $wanted = [];

    foreach ($wantedRaw as $key => $label) {
        $wanted[normalizeParameterKey($key)] = $label;
    }

    $selected = [];
    foreach ($rows as $row) {
        if (!is_array($row)) {
            continue;
        }

        $name = trim((string) ($row['name'] ?? ''));
        if ($name === '') {
            continue;
        }

        $key = normalizeParameterKey($name);
        if (!array_key_exists($key, $wanted)) {
            continue;
        }

        if (!isset($selected[$key])) {
            $selected[$key] = $row;
            continue;
        }

        $current = $selected[$key];
        $currentScore = scoreCategoryParameterRow($current);
        $newScore = scoreCategoryParameterRow($row);

        if ($newScore > $currentScore) {
            $selected[$key] = $row;
        }
    }

    $fallbackDefs = getHardcodedFallbackParameterDefinitions($categoryId);
    foreach ($fallbackDefs as $key => $row) {
        $normalizedKey = normalizeParameterKey($key);
        if (!isset($selected[$normalizedKey])) {
            $selected[$normalizedKey] = $row;
        }
    }

    return $selected;
}

function getWantedCriticalParameters(string $categoryId): array
{
    $wanted = [
        'stan' => 'Stan',
        'rodzaj' => 'Rodzaj',
        'kod producenta' => 'Kod producenta',
        'marka' => 'Marka',
    ];

    if ($categoryId === '121600') {
        $wanted['liczba sztuk w opakowaniu'] = 'Liczba sztuk w opakowaniu';
    }

    if ($categoryId === '322024') {
        // startowo ten sam minimalny zestaw 4 krytycznych parametr�w
    }

    if ($categoryId === '46107') {
        $wanted['ean (gtin)'] = 'EAN (GTIN)';
        $wanted['napiecie pracy'] = 'Napiecie pracy';
        $wanted['prad znamionowy'] = 'Prad znamionowy';
        $wanted['stopien ochrony ip'] = 'Stopien ochrony IP';
    }

    return $wanted;
}

function scoreCategoryParameterRow(array $row): int
{
    $score = 0;

    if (toBoolDb($row['required'] ?? null)) {
        $score += 10;
    }
    if (toBoolDb($row['required_for_product'] ?? null)) {
        $score += 5;
    }
    if (toBoolDb($row['describes_product'] ?? null)) {
        $score += 3;
    }

    return $score;
}

function resolveCriticalCategoryParameters(array $selectedParams, array $raw, array $config, string $categoryId): array
{
    $wanted = getWantedCriticalParameters($categoryId);
    $wantedNormalized = [];
    foreach ($wanted as $k => $v) {
        $wantedNormalized[normalizeParameterKey($k)] = $v;
    }
    $wanted = $wantedNormalized;

    $fallbacks = getCategoryParameterFallbacks($config, $categoryId);

    $offerParameters = [];
    $productParameters = [];
    $resolved = [];
    $missingDefinitions = [];
    $missingValues = [];

    foreach ($wanted as $key => $displayName) {
        if (!isset($selectedParams[$key]) || !is_array($selectedParams[$key])) {
            $missingDefinitions[] = $displayName;
            continue;
        }

        $paramRow = $selectedParams[$key];
        $parameterId = trim((string) ($paramRow['parameter_id'] ?? ''));

        if ($parameterId === '') {
            $missingDefinitions[] = $displayName;
            continue;
        }

        $type = mb_strtolower(trim((string) ($paramRow['type'] ?? '')));
        $targetScope = resolveParameterTargetScope($paramRow, $key);

        $payloadParam = buildCriticalPayloadParameter($key, $paramRow, $raw, $fallbacks, $categoryId);
        if ($payloadParam === null) {
            $missingValues[] = $displayName;
            continue;
        }

        if ($targetScope === 'product') {
            $productParameters[] = $payloadParam;
        } else {
            $offerParameters[] = $payloadParam;
        }

        $resolved[] = [
            'parameter_id' => $parameterId,
            'name' => (string) ($paramRow['name'] ?? $displayName),
            'scope' => $targetScope,
            'type' => $type,
            'payload' => $payloadParam,
        ];
    }

    return [
        'offer_parameters' => $offerParameters,
        'product_parameters' => $productParameters,
        'resolved' => $resolved,
        'missing_definitions' => array_values($missingDefinitions),
        'missing_values' => array_values($missingValues),
    ];
}

function buildCriticalPayloadParameter(string $key, array $paramRow, array $raw, array $fallbacks, string $categoryId): ?array
{
    $parameterId = trim((string) ($paramRow['parameter_id'] ?? ''));
    if ($parameterId === '') {
        return null;
    }

    if (
        $categoryId === '46107'
        && $key === 'stopien ochrony ip'
    ) {
        $valueId = normalizeNullableString($raw['manual_attributes']['ip_rating'] ?? null);
        if ($valueId === null) {
            return null;
        }

        return [
            'id' => $parameterId,
            'valuesIds' => [$valueId],
        ];
    }

    $type = mb_strtolower(trim((string) ($paramRow['type'] ?? '')));

    if ($type === 'dictionary') {
        $valueId = resolveCriticalDictionaryValueId($key, $categoryId, $raw, $fallbacks, $paramRow);
        if ($valueId === null) {
            return null;
        }

        return [
            'id' => $parameterId,
            'valuesIds' => [$valueId],
        ];
    }

    $value = resolveCriticalTextValue($key, $raw, $fallbacks, $categoryId);
    if ($value === null || trim((string) $value) === '') {
        return null;
    }

    return [
        'id' => $parameterId,
        'values' => [(string) $value],
    ];
}

function getCategoryParameterFallbacks(array $config, string $categoryId): array
{
    $cfg = $config['allegro_parameter_fallbacks'] ?? [];
    if (!is_array($cfg)) {
        $cfg = [];
    }

    if ($categoryId === '121600') {
        return [
            'brand' => 'Solarli',
            'producer_code' => 'SOLARLI-DEFAULT',
            'kind' => 'Profil monta�owy',
        ];
    }

    if ($categoryId === '322024') {
        return [
            'brand' => 'Solarli',
            'producer_code' => 'SOLARLI-DEFAULT',
            'kind' => 'elektrownia solarna',
        ];
    }

    $brand = trim((string) ($cfg['brand_by_category'][$categoryId] ?? ($cfg['brand'] ?? '')));
    $producerCode = trim((string) ($cfg['producer_code_by_category'][$categoryId] ?? ($cfg['producer_code'] ?? '')));
    $kind = trim((string) ($cfg['kind_by_category'][$categoryId] ?? ($cfg['kind'] ?? '')));

    return [
        'brand' => $brand,
        'producer_code' => $producerCode,
        'kind' => $kind,
    ];
}

function getHardcodedFallbackParameterDefinitions(string $categoryId): array
{
    if ($categoryId === '121600') {
        return [
            'stan' => [
                'category_id' => '121600',
                'parameter_id' => '11323',
                'name' => 'Stan',
                'scope' => 'offer',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '0',
                'describes_product' => '0',
            ],
            'rodzaj' => [
                'category_id' => '121600',
                'parameter_id' => '230741',
                'name' => 'Rodzaj',
                'scope' => 'product',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'marka' => [
                'category_id' => '121600',
                'parameter_id' => '248811',
                'name' => 'Marka',
                'scope' => 'product',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'kod producenta' => [
                'category_id' => '121600',
                'parameter_id' => '224017',
                'name' => 'Kod producenta',
                'scope' => 'product',
                'type' => 'string',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'liczba sztuk w opakowaniu' => [
                'category_id' => '121600',
                'parameter_id' => '230753',
                'name' => 'Liczba sztuk w opakowaniu',
                'scope' => 'product',
                'type' => 'integer',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
        ];
    }

    if ($categoryId === '322024') {
        return [
            'stan' => [
                'category_id' => '322024',
                'parameter_id' => '11323',
                'name' => 'Stan',
                'scope' => 'offer',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '0',
                'describes_product' => '0',
            ],
            'rodzaj' => [
                'category_id' => '322024',
                'parameter_id' => '218961',
                'name' => 'Rodzaj',
                'scope' => 'product',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'marka' => [
                'category_id' => '322024',
                'parameter_id' => '248811',
                'name' => 'Marka',
                'scope' => 'product',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'kod producenta' => [
                'category_id' => '322024',
                'parameter_id' => '224017',
                'name' => 'Kod producenta',
                'scope' => 'product',
                'type' => 'string',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
        ];
    }

    if ($categoryId === '46107') {
        return [
            'napiecie pracy' => [
                'category_id' => '46107',
                'parameter_id' => '247931',
                'name' => 'Napiecie pracy',
                'scope' => 'product',
                'type' => 'float',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'prad znamionowy' => [
                'category_id' => '46107',
                'parameter_id' => '249474',
                'name' => 'Prad znamionowy',
                'scope' => 'product',
                'type' => 'float',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
            'stopien ochrony ip' => [
                'category_id' => '46107',
                'parameter_id' => '235878',
                'name' => 'Stopien ochrony IP',
                'scope' => 'product',
                'type' => 'dictionary',
                'required' => '1',
                'required_for_product' => '1',
                'describes_product' => '1',
            ],
        ];
    }

    return [];
}

function resolveCriticalDictionaryValueId(
    string $key,
    string $categoryId,
    array $raw,
    array $fallbacks,
    array $paramRow = []
): ?string {
    if ($categoryId === '121600') {
        switch ($key) {
            case 'stan':
                return '11323_1';

            case 'rodzaj':
                return '230741_355549';

            case 'marka':
                $brandName = resolveBrandNameForParameter($raw, $fallbacks);
                if ($brandName === null) {
                    return null;
                }

                $brandMap = [
                    'solarli' => '248811_958954',
                ];

                $brandKey = mb_strtolower(trim($brandName));
                return $brandMap[$brandKey] ?? null;
        }
    }

    if ($categoryId === '322024') {
        switch ($key) {
            case 'stan':
                return '11323_1';

            case 'rodzaj':
                // 2026-08-21: koniec hardkodu '218961_283429' ("elektrownia solarna").
                //
                // Stara wartosc byla zwracana bezwarunkowo dla KAZDEGO produktu
                // w tej kategorii, a nie odpowiadala ani jednemu z 509 produktow
                // (zmierzone). Klema i uchwyt dachowy jechaly na Allegro
                // jako elektrownie solarne - dowod w alg_offers id 11 i 12.
                //
                // Teraz: wylacznie DOSLOWNE dopasowanie product_attributes.kind
                // do slownika parametru 218961. Brak dopasowania -> null ->
                // missing_values. Bez fuzzy, bez substring, bez wartosci "inny".
                //
                // Swiadomie NIEROZSTRZYGNIETE: kind 'panel fotowoltaiczny' (33 produkty)
                // nie ma odpowiednika doslownego - slownik ma 'panele fotowoltaiczne'
                // oraz 'panel solarny'. Wybor miedzy nimi to decyzja operatora,
                // nie zadanie kodu, wiec te produkty trafiaja do missing_values.
                return resolveKindValueIdFromDictionary($paramRow, $raw);

            case 'marka':
                // 2026-08-21: koniec trzyelementowej mapy i fallbacku na 'solarli'.
                //
                // Stary kod konczyl sie wyrazeniem:
                //     return $brandMap[$brandKey] ?? $brandMap['solarli'] ?? null;
                // czyli KAZDA marka spoza mapy dostawala 248811_958954, ktore
                // w slowniku Allegro znaczy doslownie "bez marki". Dotyczylo to
                // 91 produktow o realnej, znanej marce (Dyness, LONGI, PYLONTECH,
                // DB Invest Energy, Hyundai Solar, Heysolar, Leapton, PHONO, GOKIN).
                //
                // Teraz: dopasowanie do slownika 248811, najpierw doslowne, potem
                // po bezpiecznej normalizacji. Brak jednoznacznego trafienia -> null
                // -> missing_values. Bez fuzzy, bez substring, bez fallbacku.
                return resolveBrandValueIdFromDictionary($paramRow, $raw);
        }

        return null;
    }

    if ($categoryId === '46107') {
        switch ($key) {
            case 'stan':
                return '11323_1';

            case 'rodzaj':
                return normalizeNullableString($raw['manual_attributes']['kind_value_id'] ?? null);

            case 'marka':
                return normalizeNullableString($raw['manual_attributes']['brand_value_id'] ?? null);
        }
    }

    return null;
}

/**
 * Doslowne dopasowanie product_attributes.kind do slownika parametru.
 *
 * Zwraca value_id WYLACZNIE gdy:
 *   - kind istnieje i jest niepusty,
 *   - slownik da sie odczytac z raw_json parametru,
 *   - dokladnie JEDNA pozycja slownika ma value identyczne z kind.
 *
 * Kazdy inny przypadek -> null -> missing_values. Porownanie jest doslowne
 * (===), bez normalizacji wielkosci liter i bialych znakow: normalizacja
 * to osobna decyzja operatora, podjeta swiadomie dla Marki, a NIE dla Rodzaju.
 */
function resolveKindValueIdFromDictionary(array $paramRow, array $raw): ?string
{
    $kind = normalizeNullableString($raw['product_attributes']['kind'] ?? null);
    if ($kind === null) {
        return null;
    }

    $rawJson = $paramRow['raw_json'] ?? null;
    if (!is_string($rawJson) || trim($rawJson) === '') {
        return null;
    }

    $decoded = json_decode($rawJson, true);
    if (!is_array($decoded) || !isset($decoded['dictionary']) || !is_array($decoded['dictionary'])) {
        return null;
    }

    $matches = [];
    foreach ($decoded['dictionary'] as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $value = $entry['value'] ?? null;
        $id = $entry['id'] ?? null;

        if (!is_string($value) || !is_string($id) || $id === '') {
            continue;
        }

        if ($value === $kind) {
            $matches[$id] = true;
        }
    }

    if (count($matches) !== 1) {
        return null;
    }

    return (string) array_key_first($matches);
}

/**
 * Bezpieczna normalizacja nazwy marki na potrzeby dopasowania do slownika.
 *
 * DOKLADNIE trzy operacje i ani jednej wiecej:
 *   1. trim
 *   2. wielokrotne biale znaki -> pojedyncza spacja
 *   3. male litery
 *
 * NIE usuwa znakow, NIE transliteruje, NIE obcina, NIE porownuje podobienstwa.
 * Kazde rozszerzenie tej listy zmienia klase problemu z "higiena danych"
 * na "zgadywanie" i wymaga osobnej decyzji operatora.
 */
function normalizeBrandForMatching(string $value): string
{
    $value = trim($value);
    $value = preg_replace('/\s+/u', ' ', $value);

    return mb_strtolower((string) $value, 'UTF-8');
}

/**
 * Dopasowanie brand_name do slownika parametru Marka (248811) dla 322024.
 *
 * Kolejnosc:
 *   1. dopasowanie DOSLOWNE do label ze slownika,
 *   2. dopasowanie po normalizeBrandForMatching() po obu stronach,
 *   3. w kazdym innym przypadku null -> missing_values.
 *
 * Zwraca value_id WYLACZNIE gdy trafienie jest jednoznaczne. Dwie pozycje
 * slownika o tym samym label (lub tym samym label po normalizacji) daja null,
 * bo wybor miedzy nimi bylby zgadywaniem.
 *
 * Dwie rzeczy, ktorych ta funkcja swiadomie NIE robi:
 *
 *   - NIE korzysta z fallbacku 'brand' z konfiguracji. Dla 322024 wynosi on
 *     'Solarli', wiec produkt bez marki dostawalby marke tylko dlatego,
 *     ze konfiguracja tak mowi. Brak marki ma zostac brakiem marki.
 *
 *   - NIE mapuje 'Solarli' na 248811_958954 ("bez marki"). Audyt 2026-08-21
 *     wykazal, ze zadne z 283 wystapien 'Solarli' w tej kategorii nie pochodzi
 *     od producenta: 173 to fallback_solarli_no_producer (brak producenta
 *     w zrodle), 110 to mapped_jelonek_to_solarli (producentem jest dystrybutor).
 *     'Solarli' jest wiec znacznikiem "marki nie ustalono", a nie marka.
 *     Uzycie tu "bez marki" utrwaliloby te utrate informacji w ofercie.
 *     Naprawa nalezy do buildera - osobny task upstream.
 */
function resolveBrandValueIdFromDictionary(array $paramRow, array $raw): ?string
{
    // Jedno zrodlo kontraktu dla brand_name: ta sama funkcja i ta sama kolejnosc
    // co reszta generatora. Pusta tablica fallbackow odcina WYLACZNIE ostatni
    // element lancucha ($fallbacks['brand']), ktory dla 322024 wynosi 'Solarli'.
    // Wlasna kopia listy zrodel rozjechalaby sie przy pierwszej zmianie tamtej.
    $brandName = resolveBrandNameForParameter($raw, []);

    if ($brandName === null) {
        return null;
    }

    if (normalizeBrandForMatching($brandName) === 'solarli') {
        return null;
    }

    $rawJson = $paramRow['raw_json'] ?? null;
    if (!is_string($rawJson) || trim($rawJson) === '') {
        return null;
    }

    $decoded = json_decode($rawJson, true);
    if (!is_array($decoded) || !isset($decoded['dictionary']) || !is_array($decoded['dictionary'])) {
        return null;
    }

    $exact = [];
    $normalized = [];

    foreach ($decoded['dictionary'] as $entry) {
        if (!is_array($entry)) {
            continue;
        }

        $value = $entry['value'] ?? null;
        $id = $entry['id'] ?? null;

        if (!is_string($value) || !is_string($id) || $id === '') {
            continue;
        }

        $exact[$value][$id] = true;
        $normalized[normalizeBrandForMatching($value)][$id] = true;
    }

    if (isset($exact[$brandName]) && count($exact[$brandName]) === 1) {
        return (string) array_key_first($exact[$brandName]);
    }

    $key = normalizeBrandForMatching($brandName);
    if (isset($normalized[$key]) && count($normalized[$key]) === 1) {
        return (string) array_key_first($normalized[$key]);
    }

    return null;
}

function resolveBrandNameForParameter(array $raw, array $fallbacks): ?string
{
    return firstNonEmptyString([
        $raw['source']['brand_name'] ?? null,
        $raw['source']['producer_name'] ?? null,
        $raw['integrator']['brand']['brand_name'] ?? null,
        $raw['brand_name'] ?? null,
        $raw['source']['brand'] ?? null,
        $raw['content']['brand'] ?? null,
        $fallbacks['brand'] ?? null,
    ]);
}

function resolveCriticalTextValue(string $key, array $raw, array $fallbacks, ?string $categoryId = null): ?string
{
    // 322024: parametr 224017 "Kod producenta" (MPN) jest FAIL-CLOSED.
    //
    // Generator nie ma jeszcze integracji z zaakceptowanym product_identity
    // (product_identity.accepted_code). Do czasu tej integracji ZADEN lokalny
    // kod NIE moze trafic do 224017 dla tej kategorii:
    //   - raw.source.sku            (kod wewnetrzny Shopera, bywa z sufiksem czasowym)
    //   - raw.source.producer_code  (brak wiarygodnego zrodla MPN)
    //   - fallbacks.producer_code = 'SOLARLI-DEFAULT'
    // Zwracamy null -> buildCriticalPayloadParameter zwraca null -> missing_values
    // -> reason 'missing_required_parameters' (istniejacy fail-closed flow).
    // Patrz docs/00 sekcja C i docs/04 "Kod producenta (224017) - bloker".
    // Inne kategorie (121600, 46107) NIE sa objete i zachowuja dotychczasowa logike.
    if ($categoryId === '322024' && $key === 'kod producenta') {
        return null;
    }

    if ($categoryId === '46107') {
        switch ($key) {
            case 'ean (gtin)':
                return normalizeNullableString($raw['manual_attributes']['ean'] ?? null);

            case 'napiecie pracy':
                return normalizeNullableString($raw['manual_attributes']['working_voltage'] ?? null);

            case 'prad znamionowy':
                return normalizeNullableString($raw['manual_attributes']['rated_current'] ?? null);

            case 'stopien ochrony ip':
                return normalizeNullableString($raw['manual_attributes']['ip_rating'] ?? null);
        }
    }

    switch ($key) {
        case 'kod producenta':
            return firstNonEmptyString([
                $raw['source']['producer_code'] ?? null,
                $raw['source']['sku'] ?? null,
                $fallbacks['producer_code'] ?? null,
            ]);

        case 'rodzaj':
            return firstNonEmptyString([
                $raw['content']['kind'] ?? null,
                $fallbacks['kind'] ?? null,
            ]);

        case 'marka':
            return resolveBrandNameForParameter($raw, $fallbacks);

        case 'stan':
            return 'Nowy';

        case 'liczba sztuk w opakowaniu':
            $packQty = (int) ($raw['pricing']['pack_qty'] ?? 0);
            if ($packQty > 0) {
                return (string) $packQty;
            }
            return null;
    }

    return null;
}

function resolveParameterTargetScope(array $row, string $key): string
{
    if ($key === 'stan') {
        return 'offer';
    }

    $scope = mb_strtolower(trim((string) ($row['scope'] ?? '')));
    if ($scope !== '') {
        if (str_contains($scope, 'product')) {
            return 'product';
        }
        if (str_contains($scope, 'offer')) {
            return 'offer';
        }
    }

    if (toBoolDb($row['required_for_product'] ?? null) || toBoolDb($row['describes_product'] ?? null)) {
        return 'product';
    }

    return 'offer';
}

/**
 * --------------------------------------------------------------------------
 * Helpers
 * --------------------------------------------------------------------------
 */

function filterReachableImageUrls(array $urls): array
{
    $valid = [];

    foreach ($urls as $url) {
        $u = trim((string) $url);
        if ($u === '') {
            continue;
        }

        $ch = curl_init($u);
        if ($ch === false) {
            continue;
        }

        curl_setopt_array($ch, [
            CURLOPT_NOBODY => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_USERAGENT => 'SolarliIntegrator/1.0 (+https://test.solarli.pl)',
        ]);

        curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode >= 200 && $httpCode < 300) {
            $valid[] = $u;
        }
    }

    return array_values(array_unique($valid));
}

function normalizeParameterKey(string $value): string
{
    $value = mb_strtolower($value, 'UTF-8');
    $value = strtr($value, [
        '�' => 'a',
        '�' => 'c',
        '�' => 'e',
        '�' => 'l',
        '�' => 'n',
        '�' => 'o',
        '�' => 's',
        '�' => 'z',
        '�' => 'z',
    ]);
    $value = preg_replace('/\s+/u', ' ', $value);
    return trim((string) $value);
}

function findExistingAlgOffer(PDO $pdo, int $productId, int $allegroAccountId, int $offerType): ?array
{
    $stmt = $pdo->prepare("
        SELECT id, allegro_offer_id
        FROM alg_offers
        WHERE product_id = :product_id
          AND allegro_account_id = :allegro_account_id
          AND offer_type = :offer_type
        ORDER BY id DESC
        LIMIT 1
    ");
    $stmt->execute([
        ':product_id' => $productId,
        ':allegro_account_id' => $allegroAccountId,
        ':offer_type' => $offerType,
    ]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    return $row ?: null;
}

function choosePackQty(int $minPackQty): int
{
    if ($minPackQty <= 10) {
        return 10;
    }
    if ($minPackQty <= 25) {
        return 25;
    }
    if ($minPackQty <= 50) {
        return 50;
    }
    if ($minPackQty <= 100) {
        return 100;
    }

    return (int) (ceil($minPackQty / 100) * 100);
}

function normalizeOfferName(string $value): string
{
    $value = str_replace("\xC2\xA0", ' ', $value);
    $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $value = preg_replace('/\s+/u', ' ', $value);
    $value = is_string($value) ? trim($value) : trim($value ?? '');
    return $value;
}

function buildDescriptionV1(string $html, int $packQty): string
{
    $text = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = strip_tags($text);
    $text = preg_replace('/\s+/u', ' ', $text);
    $text = is_string($text) ? trim($text) : '';

    if ($text === '') {
        $text = 'Opis produktu zostanie uzupe�niony w kolejnej wersji generatora.';
    }

    if (mb_strlen($text) > 1000) {
        $text = mb_substr($text, 0, 1000);
        $text = rtrim($text, " \t\n\r\0\x0B.,;:-");
        $text .= '...';
    }

    if ($packQty > 1) {
        $text = 'Oferta dotyczy pakietu ' . $packQty . ' szt. ' . $text;
    }

    return $text;
}

function buildMinimalPayloadDraftPreview(array $localOfferModel): array
{
    $images = [];
    $sourceImages = $localOfferModel['content']['images'] ?? [];
    if (is_array($sourceImages)) {
        foreach ($sourceImages as $img) {
            if (!is_array($img)) {
                continue;
            }
            $url = trim((string) ($img['url'] ?? ''));
            if ($url !== '') {
                $images[] = $url;
            }
        }
    }

    $descriptionText = (string) ($localOfferModel['content']['description_v1'] ?? '');

    return [
        'name' => (string) ($localOfferModel['content']['offer_name'] ?? ''),
        'productSet' => [
            [
                'product' => [
                    'name' => (string) ($localOfferModel['content']['offer_name'] ?? ''),
                    'category' => [
                        'id' => (string) ($localOfferModel['content']['allegro_category_id'] ?? ''),
                    ],
                    'images' => $images,
                    'parameters' => [],
                ],
                'quantity' => [
                    'value' => 1,
                ],
            ]
        ],
        'parameters' => [],
        'sellingMode' => [
            'format' => 'BUY_NOW',
            'price' => [
                'amount' => number_format((float) ($localOfferModel['pricing']['offer_price'] ?? 0), 2, '.', ''),
                'currency' => 'PLN',
            ],
        ],
        'stock' => [
            'available' => (int) ($localOfferModel['stock']['offer_stock'] ?? 0),
            'unit' => 'UNIT',
        ],
        'publication' => [
            'status' => 'INACTIVE',
        ],
        'description' => [
            'sections' => buildAllegroDescriptionSectionsFromText($descriptionText),
        ],
    ];
}

function buildAllegroDescriptionSectionsFromText(string $text): array
{
    $text = trim($text);
    if ($text === '') {
        $text = 'Opis produktu zostanie uzupe�niony w kolejnej wersji generatora.';
    }

    $safeHtml = '<p>' . nl2br(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';

    return [
        [
            'items' => [
                [
                    'type' => 'TEXT',
                    'content' => $safeHtml,
                ]
            ],
        ]
    ];
}

function buildIssue(string $code, string $message, string $severity): array
{
    return [
        'code' => $code,
        'message' => $message,
        'severity' => $severity,
    ];
}

function hasManualReviewCondition(array $warnings): bool
{
    $manualCodes = [
        'HIGH_PACK_QTY',
        'MANUAL_REVIEW_PACK_HIGH',
    ];

    foreach ($warnings as $warning) {
        if (!is_array($warning)) {
            continue;
        }
        $code = (string) ($warning['code'] ?? '');
        if (in_array($code, $manualCodes, true)) {
            return true;
        }
    }

    return false;
}

function decodeJsonObject(string $json, string $context): array
{
    if ($json === '') {
        return [];
    }

    $decoded = json_decode($json, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        throw new RuntimeException("JSON decode failed for {$context}: " . json_last_error_msg());
    }

    return $decoded;
}

function jsonEncodeOrThrow(array $data, string $context): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($json === false) {
        throw new RuntimeException("JSON encode failed for {$context}: " . json_last_error_msg());
    }
    return $json;
}

function jsonEncodeCompactOrThrow(array $data, string $context): string
{
    $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException("JSON encode failed for {$context}: " . json_last_error_msg());
    }
    return $json;
}

function normalizeNullableFloat($value): ?float
{
    if ($value === null || $value === '') {
        return null;
    }
    if (!is_numeric((string) $value)) {
        return null;
    }
    return (float) $value;
}

function normalizeNullableString($value): ?string
{
    if ($value === null) {
        return null;
    }
    $value = trim((string) $value);
    return $value === '' ? null : $value;
}

function normalizeInt($value): int
{
    if ($value === null || $value === '' || !is_numeric((string) $value)) {
        return 0;
    }
    return (int) $value;
}

function extractAllegroOfferId($json, string $location): ?string
{
    if (is_array($json)) {
        $directId = trim((string) ($json['id'] ?? ''));
        if ($directId !== '') {
            return $directId;
        }

        if (isset($json['offer']['id'])) {
            $offerId = trim((string) $json['offer']['id']);
            if ($offerId !== '') {
                return $offerId;
            }
        }
    }

    if ($location !== '') {
        if (preg_match('~/sale/product-offers/([^/?#]+)~', $location, $m)) {
            return trim((string) $m[1]) !== '' ? trim((string) $m[1]) : null;
        }
    }

    return null;
}

function firstErrorMessage(array $errors, array $validationErrors, string $raw, string $fallback): string
{
    foreach ([$errors, $validationErrors] as $group) {
        foreach ($group as $e) {
            if (!is_array($e)) {
                continue;
            }
            $msg = trim((string) ($e['userMessage'] ?? ''));
            if ($msg !== '') {
                return $msg;
            }
            $msg = trim((string) ($e['message'] ?? ''));
            if ($msg !== '') {
                return $msg;
            }
        }
    }

    $raw = trim($raw);
    if ($raw !== '') {
        return mb_substr($raw, 0, 500);
    }

    return $fallback;
}

function firstErrorCode(array $errors, array $validationErrors): ?string
{
    foreach ([$errors, $validationErrors] as $group) {
        foreach ($group as $e) {
            if (!is_array($e)) {
                continue;
            }
            $code = trim((string) ($e['code'] ?? ''));
            if ($code !== '') {
                return $code;
            }
        }
    }

    return null;
}

function toBoolDb($value): bool
{
    if (is_bool($value)) {
        return $value;
    }

    $value = trim((string) $value);
    return in_array($value, ['1', 'true', 'TRUE', 'yes', 'YES'], true);
}

function firstNonEmptyString(array $values): ?string
{
    foreach ($values as $value) {
        if ($value === null) {
            continue;
        }
        $s = trim((string) $value);
        if ($s !== '') {
            return $s;
        }
    }

    return null;
}