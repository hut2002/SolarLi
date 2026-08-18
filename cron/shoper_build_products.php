<?php
declare(strict_types=1);

/**
 * Cron: shoper_build_products.php
 *
 * Buduje/aktualizuje tabelę products na podstawie RAW z Shoper.
 * Obsługuje tryby:
 * - BUILD: nadrabianie nowych produktów (INSERT/UPSERT)
 * - REFRESH: aktualizacja istniejących (sprawdzanie hash zmian)
 */

$startTime = microtime(true);
ob_start();

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/CronLock.php';

try {
    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);
    $lock = new CronLock($pdo);

    if (!$lock->acquire('shoper_build_products', 0)) {
        echo "LOCKED\n";
        $logger->info('shoper_build_products', 'LOCKED', ['status' => 'locked'], 0);
        exit(0);
    }

    $shoperBaseUrl = $config['shoper']['base_url'] ?? '';
    $limit = (int) ($config['shoper']['build_products_limit'] ?? 200);

    $allegroPricing = $config['allegro_pricing'] ?? [];
    $marginMultiplier = (float) ($allegroPricing['margin_multiplier'] ?? 1.20);
    $vatMultiplier = (float) ($allegroPricing['vat_multiplier'] ?? 1.23);
    $commissionMultiplier = (float) ($allegroPricing['commission_multiplier'] ?? 1.08);

    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    $stateFile = $logDir . '/.shoper_build_products_last_id.state';
    $producersMapFile = $logDir . '/shoper_producers_map.json';

    $producersMap = [];
    $producersMapExists = false;

    if (is_file($producersMapFile)) {
        $producersMapExists = true;
        $producersMapRaw = file_get_contents($producersMapFile);
        $producersMapData = json_decode((string) $producersMapRaw, true);

        if (
            json_last_error() === JSON_ERROR_NONE
            && is_array($producersMapData)
            && isset($producersMapData['map'])
            && is_array($producersMapData['map'])
        ) {
            $producersMap = $producersMapData['map'];
        }
    }

    $mode = 'build';
    $lastId = 0;

    if (file_exists($stateFile)) {
        $stateContent = file_get_contents($stateFile);
        $stateData = json_decode((string) $stateContent, true);
        if (is_array($stateData)) {
            $mode = $stateData['mode'] ?? 'build';
            $lastId = (int) ($stateData['last_id'] ?? 0);
        }
    }

    echo "MODE: $mode\n";
    echo "LAST_ID: $lastId\n";
    echo "START_LIMIT: $limit\n";
    echo "PRODUCERS_MAP_FILE_EXISTS: " . ($producersMapExists ? '1' : '0') . "\n";
    echo "PRODUCERS_MAP_COUNT: " . count($producersMap) . "\n";

    $logFile = $logDir . '/shoper_build_products.log';
    file_put_contents($logFile, date('Y-m-d H:i:s') . " START mode=$mode limit=$limit last_id=$lastId producers_map_exists=" . ($producersMapExists ? '1' : '0') . " producers_map_count=" . count($producersMap) . "\n", FILE_APPEND);

    $stmt = $pdo->prepare("
        SELECT product_id, data_json, data_hash, fetched_at
        FROM src_shoper_products
        WHERE product_id > :last_id
        ORDER BY product_id ASC
        LIMIT :limit
    ");
    $stmt->bindValue(':last_id', $lastId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rawProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalProducts = count($rawProducts);
    $totalUpserts = 0;
    $totalSkips = 0;
    $maxProcessedId = 0;
    $lastSeenId = 0;

    if ($totalProducts === 0) {
        if ($mode === 'build') {
            echo "NO_WORK_BUILD (end reached)\n";
            $newState = ['mode' => 'refresh', 'last_id' => 0];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            echo "MODE_SWITCHED_TO: refresh\n";
        } else {
            echo "NO_WORK_REFRESH (end reached)\n";
            $newState = ['mode' => 'refresh', 'last_id' => 0];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            echo "REFRESH_RESTARTED_FROM: 0\n";
        }

        $endTime = microtime(true);
        $durationMs = (int) (($endTime - $startTime) * 1000);
        echo "DURATION_MS: $durationMs\n";

        file_put_contents($logFile, date('Y-m-d H:i:s') . " DONE NO_WORK duration_ms=$durationMs\n", FILE_APPEND);
        $logger->info('shoper_build_products', 'NO_WORK', ['mode' => $mode, 'last_id' => $lastId], $durationMs);

        exit(0);
    }

    $stmtCheck = $pdo->prepare("SELECT raw_json FROM products WHERE shoper_product_id = :pid LIMIT 1");

    $stmtUpsert = $pdo->prepare("
        INSERT INTO products (shoper_product_id, sku, name, price_gross, purchase_price_net, allegro_price_gross, stock, raw_json, updated_at, created_at)
        VALUES (:shoper_product_id, :sku, :name, :price_gross, :purchase_price_net, :allegro_price_gross, :stock, :raw_json, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            sku = VALUES(sku),
            name = VALUES(name),
            price_gross = VALUES(price_gross),
            purchase_price_net = VALUES(purchase_price_net),
            allegro_price_gross = VALUES(allegro_price_gross),
            stock = VALUES(stock),
            raw_json = VALUES(raw_json),
            updated_at = NOW()
    ");

    // Stocki pobieramy wylacznie po stock_id z allowlisty produktu
    // ($.stock.stock_id + $.options[]). Liczba placeholderow zalezy od produktu,
    // wiec statement jest przygotowywany w petli.
    $stmtStocksAllowCache = [];

    $stmtOptionValue = $pdo->prepare("
        SELECT data_json
        FROM src_shoper_option_values
        WHERE option_value_id = :option_value_id
        LIMIT 1
    ");

    $stmtImages = $pdo->prepare("
        SELECT gfx_id, sort_order, is_main, is_hidden, extension, name, data_json
        FROM src_shoper_product_images
        WHERE product_id = :product_id
        ORDER BY sort_order ASC, gfx_id ASC
    ");

    foreach ($rawProducts as $rawProduct) {
        $productId = (int) $rawProduct['product_id'];

        if ($productId > $lastSeenId) {
            $lastSeenId = $productId;
        }

        $dataJson = $rawProduct['data_json'];

        $productData = json_decode((string) $dataJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo "ERROR: Failed to decode JSON for product_id=$productId: " . json_last_error_msg() . "\n";
            $logger->error('shoper_build_products', 'JSON decode error', ['product_id' => $productId, 'error' => json_last_error_msg()], 0);
            continue;
        }

        $shoperProductId = $productId;
        $rawSku = (string) ($productData['code'] ?? '');
        $sku = $rawSku;
        $rawSkuLength = mb_strlen($rawSku, 'UTF-8');
        if ($rawSkuLength > 64) {
            $sku = mb_substr($rawSku, 0, 64, 'UTF-8');
            echo "SKU_TRUNCATED product_id=$productId original_len=$rawSkuLength stored_len=64\n";
        }

        $name = '';
        if (isset($productData['translations']['pl_PL']['name'])) {
            $name = (string) $productData['translations']['pl_PL']['name'];
        }
        if ($name === '') {
            $name = $sku !== '' ? $sku : "product_$productId";
        }

        $productIsActive = (string) ($productData['translations']['pl_PL']['active'] ?? '0');
        $producerId = (int) ($productData['producer_id'] ?? 0);
        $producerName = null;

        if ($producerId > 0 && isset($producersMap[(string) $producerId])) {
            $producerNameCandidate = trim((string) $producersMap[(string) $producerId]);
            $producerName = $producerNameCandidate !== '' ? $producerNameCandidate : null;
        }

        $brandSource = $producerName;
        $brandName = null;
        $brandMode = '';

        if ($producerName === null || trim((string) $producerName) === '') {
            $brandName = 'Solarli';
            $brandMode = 'fallback_solarli_no_producer';
        } elseif ($producerName === 'Sklep Jelonek-dystrybutor') {
            $brandName = 'Solarli';
            $brandMode = 'mapped_jelonek_to_solarli';
        } else {
            $brandName = $producerName;
            $brandMode = 'producer_as_brand';
        }

        // --- Allowlist stockow produktu ---
        // Zrodlem prawdy jest src_shoper_products.data_json:
        //   main stock -> $.stock.stock_id  (JSON string)
        //   warianty   -> $.options[]       (JSON array, elementy = stock_id int)
        // Stocki obecne w RAW, ale spoza allowlisty, sa ignorowane.
        $stockAllowlistError = null;
        $mainStockId = 0;
        $stockAllowlist = [];

        $mainStockIdRaw = $productData['stock']['stock_id'] ?? null;
        if (is_int($mainStockIdRaw) || (is_string($mainStockIdRaw) && ctype_digit($mainStockIdRaw))) {
            $mainStockId = (int) $mainStockIdRaw;
        }

        if ($mainStockId <= 0) {
            $stockAllowlistError = 'invalid_main_stock_id';
        } else {
            $stockAllowlist[] = $mainStockId;

            $optionStockIdsRaw = $productData['options'] ?? null;
            if (!is_array($optionStockIdsRaw) || !array_is_list($optionStockIdsRaw)) {
                $stockAllowlistError = 'invalid_options_type';
            } else {
                foreach ($optionStockIdsRaw as $optionStockIdRaw) {
                    $optionStockId = 0;
                    if (is_int($optionStockIdRaw) || (is_string($optionStockIdRaw) && ctype_digit($optionStockIdRaw))) {
                        $optionStockId = (int) $optionStockIdRaw;
                    }

                    if ($optionStockId <= 0) {
                        $stockAllowlistError = 'invalid_option_stock_id';
                        break;
                    }

                    $stockAllowlist[] = $optionStockId;
                }
            }
        }

        $stockRowsAllowed = [];
        // Wiersze obecne w RAW, ale oznaczone przez reconciliation jako nieobecne
        // w źródle. Celowo NIE trafiają do $stockRowsAllowed — dla buildera mają
        // znaczyć to samo co brak wiersza.
        $staleStockIds = [];
        // Nowy powód skipu NIE MOŻE przerywać trybu 'build'. Powód: stan 'missing'
        // jest lepki i cofa go wyłącznie osobny skrypt reconciliation, więc `break`
        // zatrzymałby postęp trybu 'build' na tym produkcie NA STAŁE — a tryb 'build'
        // nigdy nie doszedłby do NO_WORK_BUILD, czyli nigdy nie przełączyłby się
        // na 'refresh'. Istniejące powody skipu zachowują dotychczasowe zachowanie.
        $skipMoznaKontynuowac = false;

        if ($stockAllowlistError === null) {
            $stockAllowlist = array_values(array_unique($stockAllowlist));
            sort($stockAllowlist, SORT_NUMERIC);

            $allowCount = count($stockAllowlist);
            if (!isset($stmtStocksAllowCache[$allowCount])) {
                $placeholders = implode(',', array_fill(0, $allowCount, '?'));
                $stmtStocksAllowCache[$allowCount] = $pdo->prepare("
                    SELECT stock_id, data_json, source_state
                    FROM src_shoper_product_stocks
                    WHERE stock_id IN ($placeholders)
                    ORDER BY stock_id ASC
                ");
            }

            $stmtStocksAllow = $stmtStocksAllowCache[$allowCount];
            $stmtStocksAllow->execute($stockAllowlist);

            foreach ($stmtStocksAllow->fetchAll(PDO::FETCH_ASSOC) as $allowedStockRow) {
                $allowedStockId = (int) $allowedStockRow['stock_id'];

                // Reagujemy WYŁĄCZNIE na 'missing'. 'suspect' oznacza "nie widziany
                // w ostatnim kompletnym runie, ale widziany w poprzednim" — przy progu
                // pokrycia 0.9 run może dostać status 'complete', gubiąc do 127 stocków,
                // więc reakcja na 'suspect' wyłączyłaby z buildu produkty, które żyją.
                // Wartość nieznana (schemat nie ma CHECK) traktujemy jak 'present',
                // czyli zachowawczo: nieznany stan nie może cicho wygasić produktu.
                if ((string) $allowedStockRow['source_state'] === 'missing') {
                    $staleStockIds[] = $allowedStockId;
                    continue;
                }

                $stockRowsAllowed[$allowedStockId] = $allowedStockRow;
            }

            $missingStockIds = [];
            foreach ($stockAllowlist as $expectedStockId) {
                if (isset($stockRowsAllowed[$expectedStockId])) {
                    continue;
                }
                if (in_array($expectedStockId, $staleStockIds, true)) {
                    continue; // brak wiersza to co innego niz wiersz oznaczony
                }
                $missingStockIds[] = $expectedStockId;
            }

            // Kolejnosc ma znaczenie: faktyczny brak wiersza jest powazniejszy
            // i zachowuje dotychczasowa semantyke (z `break` w trybie 'build').
            if (!empty($missingStockIds)) {
                $stockAllowlistError = 'missing_stock_rows:' . implode(',', $missingStockIds);
            } elseif (!empty($staleStockIds)) {
                $stockAllowlistError = 'stale_stock_rows:' . implode(',', $staleStockIds);
                $skipMoznaKontynuowac = true;
            }
        }

        // Fail closed: bez kompletu oczekiwanych stockow nie liczymy czesciowego pricingu.
        if ($stockAllowlistError !== null) {
            echo "SKIP_INCOMPLETE_STOCKS product_id=$productId reason=$stockAllowlistError expected=" . implode(',', $stockAllowlist) . "\n";
            $logger->warn('shoper_build_products', 'SKIP_INCOMPLETE_STOCKS', [
                'product_id' => $productId,
                'mode' => $mode,
                'reason' => $stockAllowlistError,
                'main_stock_id' => $mainStockId,
                'expected_stock_ids' => $stockAllowlist,
                'stale_stock_ids' => $staleStockIds,
            ], 0);
            $totalSkips++;

            if ($mode === 'build' && !$skipMoznaKontynuowac) {
                break;
            }

            continue;
        }

        // Deterministyczna kolejnosc uzytych stockow (rosnaco po stock_id).
        ksort($stockRowsAllowed, SORT_NUMERIC);

        $priceGross = null;
        $purchasePriceNet = null;
        $allegroPriceGross = null;
        if (isset($productData['stock']['price'])) {
            $priceGross = (string) $productData['stock']['price'];
        }

        $stockQuantity = 0;
        $stocksJsonUsed = '';

        foreach ($stockRowsAllowed as $usedStockId => $usedStockRow) {
            $stocksJsonUsed .= '|' . $usedStockId . ':' . (string) $usedStockRow['data_json'];
        }

        $stockRow = $stockRowsAllowed[$mainStockId];
        $stockData = json_decode((string) $stockRow['data_json'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            if ($priceGross === null && isset($stockData['price'])) {
                $priceGross = (string) $stockData['price'];
            }

            $stockIsActive = (string) ($stockData['active'] ?? '0');
            if ($productIsActive === '1' && $stockIsActive === '1') {
                $stockQuantity = (int) ($stockData['stock'] ?? 0);
            } else {
                $stockQuantity = 0;
            }
        }

        $variantNetPrices = [];

        foreach ($stockRowsAllowed as $stockRowAll) {
            $stockDataAll = json_decode((string) $stockRowAll['data_json'], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($stockDataAll)) {
                continue;
            }

            $optionsMap = $stockDataAll['options'] ?? [];
            if (!is_array($optionsMap)) {
                continue;
            }

            foreach ($optionsMap as $optionId => $optionValueIdRaw) {
                $optionValueId = (int) $optionValueIdRaw;
                if ($optionValueId <= 0) {
                    continue;
                }

                $stmtOptionValue->execute([':option_value_id' => $optionValueId]);
                $optionValueRow = $stmtOptionValue->fetch(PDO::FETCH_ASSOC);
                if (!$optionValueRow || empty($optionValueRow['data_json'])) {
                    continue;
                }

                $optionValueData = json_decode((string) $optionValueRow['data_json'], true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($optionValueData)) {
                    continue;
                }

                $optionValueText = (string) ($optionValueData['translations']['pl_PL']['value'] ?? '');
                if ($optionValueText === '') {
                    continue;
                }

                if (preg_match('/-\s*([0-9]+(?:[.,][0-9]+)?)\s*zł(?:\/[[:alpha:].]+)?\s*netto/iu', $optionValueText, $m)) {
                    $netPrice = (float) str_replace(',', '.', $m[1]);
                    if ($netPrice > 0) {
                        $variantNetPrices[] = $netPrice;
                    }
                }
            }
        }

        if (!empty($variantNetPrices)) {
            $purchasePriceNet = number_format(min($variantNetPrices) * 0.90, 2, '.', '');
        } elseif ($priceGross !== null && (float) $priceGross > 0) {
            $purchasePriceNet = number_format((((float) $priceGross) / 1.23) * 0.90, 2, '.', '');
        }

        if ($purchasePriceNet !== null) {
            $allegroPriceGross = number_format(
                (float) $purchasePriceNet * $marginMultiplier * $vatMultiplier * $commissionMultiplier,
                2,
                '.',
                ''
            );
        }

        if ($priceGross === null) {
            $priceGross = '0.00';
        }

        $priceGross = str_replace(',', '.', (string) $priceGross);

        $stmtImages->execute([':product_id' => $productId]);
        $imageRows = $stmtImages->fetchAll(PDO::FETCH_ASSOC);

        $images = [];
        $imagesJsonUsed = '';

        foreach ($imageRows as $imgRow) {
            $imagesJsonUsed .= '|' . (string) $imgRow['data_json'];

            $gfxId = (int) $imgRow['gfx_id'];
            $imageName = (string) $imgRow['name'];
            $extension = (string) $imgRow['extension'];
            $isMain = (int) $imgRow['is_main'];
            $sortOrder = (int) $imgRow['sort_order'];

            $encodedName = rawurlencode(basename($imageName));
            $imageUrl = rtrim($shoperBaseUrl, '/') . "/environment/cache/images/productGfx_{$gfxId}_0_0/{$encodedName}";

            $images[] = [
                'gfx_id' => $gfxId,
                'url' => $imageUrl,
                'is_main' => $isMain,
                'sort_order' => $sortOrder,
                'extension' => $extension,
                'name' => $imageName,
            ];
        }

        $producerNameForHash = $producerName ?? '';
        $brandNameForHash = $brandName ?? '';
        $sourceHash = sha1($dataJson . '|' . $stocksJsonUsed . '|' . $imagesJsonUsed . '|' . $producerId . '|' . $producerNameForHash . '|' . $brandNameForHash);

        if ($mode === 'refresh') {
            $stmtCheck->execute([':pid' => $shoperProductId]);
            $existingRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existingRow) {
                $existingJson = json_decode((string) $existingRow['raw_json'], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $existingHash = $existingJson['integrator']['source_hash'] ?? '';
                    if ($existingHash === $sourceHash) {
                        echo "SKIP $shoperProductId (unchanged)\n";
                        $totalSkips++;
                        continue;
                    }
                }
            }
        }

        if ($producerId > 0) {
            $productData['producer_id'] = $producerId;
        }
        $productData['producer_name'] = $producerName;
        $productData['brand_name'] = $brandName;

        $existingIntegrator = $productData['integrator'] ?? [];
        if (!is_array($existingIntegrator)) {
            $existingIntegrator = [];
        }

        $existingIntegrator['computed_stock'] = $stockQuantity;
        $existingIntegrator['computed_price_gross'] = $priceGross;
        $existingIntegrator['images'] = $images;
        $existingIntegrator['producer'] = [
            'producer_id' => $producerId > 0 ? $producerId : null,
            'producer_name' => $producerName,
        ];
        $existingIntegrator['brand'] = [
            'brand_name' => $brandName,
            'brand_source' => $brandSource,
            'brand_mode' => $brandMode,
        ];
        $existingIntegrator['source'] = 'shoper';
        $existingIntegrator['source_hash'] = $sourceHash;

        $productData['integrator'] = $existingIntegrator;

        $rawJson = json_encode($productData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo "ERROR: Failed to encode raw_json for product_id=$productId: " . json_last_error_msg() . "\n";
            $logger->error('shoper_build_products', 'JSON encode error', ['product_id' => $productId, 'error' => json_last_error_msg()], 0);
            continue;
        }

        $stmtUpsert->execute([
            ':shoper_product_id' => $shoperProductId,
            ':sku' => $sku,
            ':name' => $name,
            ':price_gross' => $priceGross,
            ':purchase_price_net' => $purchasePriceNet,
            ':allegro_price_gross' => $allegroPriceGross,
            ':stock' => $stockQuantity,
            ':raw_json' => $rawJson,
        ]);

        $totalUpserts++;

        if ($productId > $maxProcessedId) {
            $maxProcessedId = $productId;
        }

        $producerText = $producerName !== null ? $producerName : 'null';
        $brandText = $brandName !== null ? $brandName : 'null';
        echo "PRODUCT $shoperProductId SKU=$sku PRICE=$priceGross STOCK=$stockQuantity IMAGES=" . count($images) . " PRODUCER_ID=$producerId PRODUCER_NAME=$producerText BRAND_NAME=$brandText BRAND_MODE=$brandMode\n";
    }

    $savedState = false;
    $nextLastId = $lastId;

    if ($mode === 'build') {
        if ($totalUpserts > 0 && $maxProcessedId > 0) {
            $nextLastId = $maxProcessedId;
            $newState = ['mode' => 'build', 'last_id' => $nextLastId];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            $savedState = true;
        }
    } elseif ($mode === 'refresh') {
        if ($totalUpserts > 0 && $maxProcessedId > 0) {
            $nextLastId = $maxProcessedId;
            $newState = ['mode' => 'refresh', 'last_id' => $nextLastId];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            $savedState = true;
        } elseif ($totalProducts > 0) {
            $nextLastId = $lastSeenId;
            $newState = ['mode' => 'refresh', 'last_id' => $nextLastId];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            $savedState = true;
        }
    }

    echo "DONE\n";
    echo "TOTAL_PRODUCTS: $totalProducts\n";
    echo "TOTAL_UPSERTS: $totalUpserts\n";
    echo "TOTAL_SKIPS: $totalSkips\n";
    if ($savedState) {
        echo "NEXT_LAST_ID_SAVED: $nextLastId\n";
    }

    $endTime = microtime(true);
    $durationMs = (int) (($endTime - $startTime) * 1000);
    echo "DURATION_MS: $durationMs\n";

    file_put_contents($logFile, date('Y-m-d H:i:s') . " DONE mode=$mode products=$totalProducts upserts=$totalUpserts skips=$totalSkips last_id=$nextLastId duration_ms=$durationMs\n", FILE_APPEND);

    $meta = [
        'mode' => $mode,
        'last_id' => $lastId,
        'total_products' => $totalProducts,
        'total_upserts' => $totalUpserts,
        'total_skips' => $totalSkips,
        'producers_map_exists' => $producersMapExists ? 1 : 0,
        'producers_map_count' => count($producersMap),
    ];
    if ($savedState) {
        $meta['next_last_id'] = $nextLastId;
    }

    $logger->info('shoper_build_products', 'OK', $meta, $durationMs);

} catch (Throwable $e) {
    $endTime = microtime(true);
    $durationMs = (int) (($endTime - $startTime) * 1000);

    echo "FATAL_ERROR: " . $e->getMessage() . "\n";
    echo "TRACE: " . $e->getTraceAsString() . "\n";

    if (isset($logger)) {
        $logger->error('shoper_build_products', 'Exception', [
            'mode' => $mode ?? 'unknown',
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString(),
        ], $durationMs);
    }

    exit(1);
}

$output = ob_get_clean();
echo $output;
exit(0);