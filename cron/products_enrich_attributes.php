<?php
declare(strict_types=1);

/**
 * Cron: products_enrich_attributes.php
 * 
 * Analizuje dane produktów (raw_json, name, description) i wyciąga cechy.
 * Zapisuje je w tabeli product_attributes.
 * 
 * Funkcje:
 * - Inkrementalne przetwarzanie (state file)
 * - Obsługa CLI: --reset, --shoper_id=XXXX
 * - Cleanup: usuwa stare atrybuty enrich_regex
 * - Precyzyjne regexy dla: producer_code, tech specs
 * 
 * Usage:
 *   php83 integrator/cron/products_enrich_attributes.php
 *   php83 integrator/cron/products_enrich_attributes.php --reset
 *   php83 integrator/cron/products_enrich_attributes.php --shoper_id=5116
 * 
 * Debug:
 *   SELECT p.shoper_product_id, p.sku, pa.* FROM products p JOIN product_attributes pa ON pa.product_id=p.id WHERE p.shoper_product_id=5116;
 */

$startTime = microtime(true);
ob_start();

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/CronLock.php';

// Parse CLI args
$options = getopt('', ['reset', 'shoper_id:']);
$resetMode = isset($options['reset']);
$debugShoperId = isset($options['shoper_id']) ? (int) $options['shoper_id'] : null;

try {
    // Inicjalizacja klas
    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);
    $lock = new CronLock($pdo);

    // CronLock acquire
    if (!$lock->acquire('products_enrich_attributes', 0)) {
        echo "LOCKED\n";
        $logger->info('products_enrich_attributes', 'LOCKED', ['status' => 'locked'], 0);
        exit(0);
    }

    try {
        // Config parameters
        $limit = (int) ($config['shoper']['products_enrich_limit'] ?? 500);
        if ($limit < 1)
            $limit = 500;

        // Supported Keys Logic
        $supportedKeys = [
            'condition',
            'ean',
            'brand',
            'kind',
            'cross_section_mm2',
            'cores',
            'length_m',
            'producer_code',
            'ip_rating',
            'working_voltage',
            'rated_current'
        ];

        // State file logic (JSON)
        $logDir = __DIR__ . '/../logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        $stateFile = $logDir . '/.products_enrich_attributes.state.json';

        if ($resetMode) {
            echo "RESET MODE: Deleting state file.\n";
            if (file_exists($stateFile)) {
                unlink($stateFile);
            }
        }

        $lastUpdatedAt = '1970-01-01 00:00:00';
        $lastId = 0;

        // Skip state loading if in debug mode (single product)
        if ($debugShoperId === null) {
            if (file_exists($stateFile)) {
                $content = file_get_contents($stateFile);
                $stateData = json_decode($content, true);
                if (is_array($stateData)) {
                    $lastUpdatedAt = $stateData['last_updated_at'] ?? '1970-01-01 00:00:00';
                    $lastId = (int) ($stateData['last_id'] ?? 0);
                }
            }
            echo "MODE: Batch\n";
            echo "START_LIMIT: $limit\n";
            echo "STATE: updated_at=$lastUpdatedAt, id=$lastId\n";
        } else {
            echo "MODE: Single Product (shoper_id=$debugShoperId)\n";
        }

        // Log file
        $logFile = $logDir . '/products_enrich_attributes.log';
        file_put_contents($logFile, date('Y-m-d H:i:s') . " START" . ($debugShoperId !== null ? " shoper_id=$debugShoperId" : " limit=$limit state=[$lastUpdatedAt, $lastId]") . "\n", FILE_APPEND);

        // Fetch products
        if ($debugShoperId !== null) {
            $stmt = $pdo->prepare("
                SELECT id, sku, name, raw_json, updated_at, shoper_product_id
                FROM products
                WHERE shoper_product_id = :shoper_id
                LIMIT 1
            ");
            $stmt->bindValue(':shoper_id', $debugShoperId, PDO::PARAM_INT);
            $stmt->execute();
        } else {
            $stmt = $pdo->prepare("
                SELECT id, sku, name, raw_json, updated_at, shoper_product_id
                FROM products
                WHERE (updated_at > :last_updated_at_gt)
                OR (updated_at = :last_updated_at_eq AND id > :last_id)
                ORDER BY updated_at ASC, id ASC
                LIMIT :limit
            ");
            $stmt->bindValue(':last_updated_at_gt', $lastUpdatedAt);
            $stmt->bindValue(':last_updated_at_eq', $lastUpdatedAt);
            $stmt->bindValue(':last_id', $lastId, PDO::PARAM_INT);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
            $stmt->execute();
        }

        $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $totalProducts = count($products);

        if ($debugShoperId !== null && $totalProducts === 0) {
            echo "NOT_FOUND shoper_id=$debugShoperId\n";
            echo "DONE\n";
            echo "TOTAL_PRODUCTS: 0\n";
            echo "TOTAL_ATTR_UPSERTS: 0\n";
            echo "TOTAL_CLEANUPS: 0\n";
            if (isset($lock)) {
                $lock->release();
            }
            exit(0);
        }
        $totalAttrUpserts = 0;
        $totalCleanups = 0;

        // Prepared statements
        $stmtUpsert = $pdo->prepare("
            INSERT INTO product_attributes (product_id, attr_key, value_text, value_num, value_json, source, created_at, updated_at)
            VALUES (:product_id, :attr_key, :value_text, :value_num, :value_json, :source, NOW(), NOW())
            ON DUPLICATE KEY UPDATE
                value_text = IF(source <> 'enrich_regex', value_text, VALUES(value_text)),
                value_num  = IF(source <> 'enrich_regex', value_num,  VALUES(value_num)),
                value_json = IF(source <> 'enrich_regex', value_json, VALUES(value_json)),
                source     = IF(source <> 'enrich_regex', source,     VALUES(source)),
                updated_at = IF(source <> 'enrich_regex', updated_at, NOW())
        ");

        $stmtCleanup = $pdo->prepare("
            DELETE FROM product_attributes 
            WHERE product_id = :product_id 
              AND source = 'enrich_regex' 
              AND attr_key = :attr_key
        ");

        $processedLastUpdatedAt = $lastUpdatedAt;
        $processedLastId = $lastId;

        foreach ($products as $row) {
            $productId = (int) $row['id'];
            $shoperId = (int) $row['shoper_product_id'];
            $sku = (string) $row['sku'];
            $name = (string) $row['name'];
            $rawJson = $row['raw_json'];

            // Update cursor tracker (only if not debug)
            if ($debugShoperId === null) {
                $processedLastUpdatedAt = $row['updated_at'];
                $processedLastId = $productId;
            }

            $p = json_decode($rawJson, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                $logger->error('products_enrich_attributes', 'JSON decode error', ['id' => $productId], 0);
                continue;
            }

            // Text preparation
            $desc = $p['translations']['pl_PL']['description'] ?? '';
            $short = $p['translations']['pl_PL']['short_description'] ?? '';

            // HTML Decode + Strip Tags (ENHANCED UTF-8 + HTML5)
            $cleanName = html_entity_decode($name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanSku = html_entity_decode($sku, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $cleanDesc = strip_tags(html_entity_decode((string) $desc, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $cleanShort = strip_tags(html_entity_decode((string) $short, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $decodedDescHtml = html_entity_decode((string) $desc, ENT_QUOTES | ENT_HTML5, 'UTF-8');

            $descWithSeparators = preg_replace('/<\/t[dh]>\s*<t[dh][^>]*>/iu', ' : ', $decodedDescHtml);
            $descWithSeparators = preg_replace('/<(br|\/p|\/li|\/tr|\/h[1-6])\b[^>]*>/iu', "\n", (string) $descWithSeparators);
            $descTextForLabels = strip_tags((string) $descWithSeparators);
            $descTextForLabels = preg_replace('/\R+/u', "\n", (string) $descTextForLabels);

            $fullText = $cleanName . ' ' . $cleanSku . ' ' . $cleanShort . ' ' . $cleanDesc;
            // Normalize spaces
            $fullText = preg_replace('/\s+/', ' ', $fullText);

            // Detected attributes map: key => [values]
            $detected = [];

            // Conservative extractor for semantically-safe structured attributes.
            // Reads from feature/attribute collections only when label/key clearly matches allowed terms.
            $extractStructuredValue = static function (array $payload, array $topLevelPaths, array $collectionKeys, array $allowedLabels): ?string {
                $normalize = static function (string $value): string {
                    return trim(preg_replace('/\s+/u', ' ', $value) ?? '');
                };
                $normalizeLabel = static function (string $label): string {
                    $label = mb_strtolower(trim($label), 'UTF-8');
                    return preg_replace('/\s+/u', ' ', $label) ?? $label;
                };
                $firstScalar = static function ($value): ?string {
                    if (is_scalar($value)) {
                        $v = trim((string) $value);
                        return $v !== '' ? $v : null;
                    }
                    return null;
                };
                $getByPath = static function (array $arr, array $path) use ($firstScalar): ?string {
                    $cursor = $arr;
                    foreach ($path as $segment) {
                        if (!is_array($cursor) || !array_key_exists($segment, $cursor)) {
                            return null;
                        }
                        $cursor = $cursor[$segment];
                    }
                    return $firstScalar($cursor);
                };

                // 1) Direct structured paths (highest priority)
                foreach ($topLevelPaths as $path) {
                    $value = $getByPath($payload, $path);
                    if ($value !== null) {
                        $value = $normalize($value);
                        if ($value !== '') {
                            return $value;
                        }
                    }
                }

                // 2) Strictly labeled entries in features/attributes collections
                $allowed = [];
                foreach ($allowedLabels as $label) {
                    $allowed[$normalizeLabel($label)] = true;
                }

                foreach ($collectionKeys as $collectionKey) {
                    if (!isset($payload[$collectionKey]) || !is_array($payload[$collectionKey])) {
                        continue;
                    }

                    $collection = $payload[$collectionKey];

                    // Map-style: ['marka' => 'Huawei', ...]
                    foreach ($collection as $entryKey => $entryValue) {
                        if (is_string($entryKey) && isset($allowed[$normalizeLabel($entryKey)])) {
                            $value = $firstScalar($entryValue);
                            if ($value !== null) {
                                $value = $normalize($value);
                                if ($value !== '') {
                                    return $value;
                                }
                            }
                        }
                    }

                    // List-style: [['name' => 'Marka', 'value' => 'Huawei'], ...]
                    foreach ($collection as $entry) {
                        if (!is_array($entry)) {
                            continue;
                        }

                        $labelRaw = null;
                        foreach (['label', 'name', 'key', 'title'] as $labelField) {
                            if (isset($entry[$labelField]) && is_scalar($entry[$labelField])) {
                                $labelRaw = (string) $entry[$labelField];
                                break;
                            }
                        }
                        if ($labelRaw === null || !isset($allowed[$normalizeLabel($labelRaw)])) {
                            continue;
                        }

                        foreach (['value', 'val', 'text', 'content'] as $valueField) {
                            if (array_key_exists($valueField, $entry)) {
                                $value = $firstScalar($entry[$valueField]);
                                if ($value !== null) {
                                    $value = $normalize($value);
                                    if ($value !== '') {
                                        return $value;
                                    }
                                }
                            }
                        }
                    }
                }

                return null;
            };

            $extractLabeledValue = static function (string $text, array $labels, callable $validator): ?string {
                if ($text === '') {
                    return null;
                }

                $lines = preg_split('/\R/u', $text) ?: [];
                foreach ($lines as $line) {
                    $line = trim(preg_replace('/\s+/u', ' ', $line) ?? '');
                    if ($line === '') {
                        continue;
                    }

                    foreach ($labels as $label) {
                        $quotedLabel = preg_quote($label, '/');
                        if (!preg_match('/(?:^|[\s\|\;])' . $quotedLabel . '(?:\s*\([^)]+\))?\s*[:\-]\s*(.+)$/iu', $line, $m)) {
                            continue;
                        }
                        $candidate = trim($m[1]);
                        $validated = $validator($candidate);
                        if ($validated !== null) {
                            return $validated;
                        }
                    }
                }

                return null;
            };

            $normalizeSingleVoltage = static function (string $value): ?string {
                $value = trim($value);
                if ($value === '') {
                    return null;
                }
                if (preg_match('/\b(od|do|to)\b|[\/–—-]/iu', $value)) {
                    return null;
                }
                if (!preg_match('/^(\d+(?:[.,]\d+)?)\s*V(?:\s*(AC|DC))?$/iu', $value, $m)) {
                    return null;
                }
                $number = str_replace(',', '.', $m[1]);
                $suffix = isset($m[2]) ? ' ' . strtoupper($m[2]) : '';
                return $number . ' V' . $suffix;
            };

            $normalizeSingleCurrent = static function (string $value): ?string {
                $value = trim($value);
                if ($value === '') {
                    return null;
                }
                if (preg_match('/\b(od|do|to)\b|[\/–—-]/iu', $value)) {
                    return null;
                }
                if (!preg_match('/^(\d+(?:[.,]\d+)?)\s*A$/iu', $value, $m)) {
                    return null;
                }
                $number = str_replace(',', '.', $m[1]);
                return $number . ' A';
            };

            // 1. Condition (Always)
            $detected['condition'] = ['val_text' => 'Nowy', 'val_num' => null];

            // 2. EAN
            $ean = '';
            if (!empty($p['ean']) && $p['ean'] !== '0') {
                $ean = (string) $p['ean'];
            } elseif (!empty($p['stock']['ean']) && $p['stock']['ean'] !== '0') {
                $ean = (string) $p['stock']['ean'];
            }
            // Check additional codes (scalar check, numeric filter)
            if ($ean === '' && isset($p['stock']['additional_codes']) && is_array($p['stock']['additional_codes'])) {
                foreach ($p['stock']['additional_codes'] as $code) {
                    if (is_scalar($code)) {
                        $c = (string) $code;
                        $cClean = preg_replace('/\D+/', '', $c); // digits only
                        $len = strlen($cClean);
                        if ($len >= 8 && $len <= 14) {
                            $ean = $cClean;
                            break;
                        }
                    }
                }
            }

            if ($ean !== '') {
                $detected['ean'] = ['val_text' => $ean, 'val_num' => null];
            }

            // 3. Brand
            $brandValue = $extractStructuredValue(
                $p,
                [
                    ['producer', 'name'],
                    ['brand'],
                    ['manufacturer']
                ],
                ['features', 'attributes'],
                ['brand', 'marka', 'producent', 'manufacturer', 'producer']
            );

            if ($brandValue !== null) {
                $detected['brand'] = ['val_text' => $brandValue, 'val_num' => null];
            }

            // Fallback only: keyword scan in product text
            $brandsMap = [
                'HELUKABEL' => 'Helukabel',
                'JOLYWOOD' => 'Jolywood',
                'HUAWEI' => 'Huawei',
                'MUST' => 'MUST',
                'DEYE' => 'Deye',
                'FOXESS' => 'FoxESS'
            ];
            if (!isset($detected['brand'])) {
                foreach ($brandsMap as $keyword => $niceValue) {
                    if (mb_stripos($fullText, $keyword) !== false) {
                        $detected['brand'] = ['val_text' => $niceValue, 'val_num' => null];
                        break;
                    }
                }
            }

            // 3b. Kind (photovoltaics only, conservative)
            $kind = null;
            $kindSourceText = mb_strtolower(trim((string) $fullText), 'UTF-8');
            $kindNameText = mb_strtolower(trim((string) $cleanName), 'UTF-8');

            // Optional structured hint - used only when label clearly denotes type/kind
            $kindStructuredRaw = $extractStructuredValue(
                $p,
                [
                    ['kind'],
                    ['rodzaj'],
                    ['type']
                ],
                ['features', 'attributes'],
                ['rodzaj', 'typ', 'kind', 'type', 'rodzaj produktu', 'typ produktu']
            );
            if ($kindStructuredRaw !== null) {
                $kindSourceText .= ' ' . mb_strtolower(trim($kindStructuredRaw), 'UTF-8');
            }

            $hasPvOrSolarContext = (bool) preg_match(
                '/\b(fotowoltaiczn(?:y|a|e|ych|ym)?|fotowoltaik(?:a|i|ę|ą)?|solarn(?:y|a|e|ych|ym)?|pv)\b/iu',
                $kindSourceText
            );
            $hasStrongSolarCableNameSignal = (bool) (
                preg_match('/\bprzewód\s+solarn(?:y|a|e|ych|ym)\b/iu', $kindNameText)
                || preg_match('/\bkabel\s+solarn(?:y|a|e|ych|ym)\b/iu', $kindNameText)
                || preg_match('/\bsolar\s+cable\b/iu', $kindNameText)
            );

            if (
                $hasStrongSolarCableNameSignal
            ) {
                $kind = 'przewód solarny';
            } elseif (
                (preg_match('/\binwerter(?:y)?\b/iu', $kindSourceText) || preg_match('/\bfalownik(?:i)?\b/iu', $kindSourceText))
                && $hasPvOrSolarContext
            ) {
                $kind = 'inwerter fotowoltaiczny';
            } elseif (
                preg_match('/\b(mc4)\b/iu', $kindSourceText)
                && (
                    preg_match('/\bkonektor(?:y)?\b/iu', $kindSourceText)
                    || preg_match('/\bzłącz(?:e|a)\b/iu', $kindSourceText)
                    || preg_match('/\bconnector(?:s)?\b/iu', $kindSourceText)
                )
            ) {
                $kind = 'konektor';
            } elseif (
                $hasPvOrSolarContext
                && (
                    preg_match('/\bkonektor(?:y)?\b/iu', $kindSourceText)
                    || preg_match('/\bzłącz(?:e|a)\b/iu', $kindSourceText)
                    || preg_match('/\bconnector(?:s)?\b/iu', $kindSourceText)
                )
            ) {
                $kind = 'konektor';
            } elseif (
                (
                    preg_match('/\bmagazyn(?:y)?\s+energii\b/iu', $kindSourceText)
                    || preg_match('/\bbattery\s+storage\b/iu', $kindSourceText)
                ) && $hasPvOrSolarContext
                || preg_match('/\bbateria(?:e)?\s+(?:do|dla)\s+fotowoltaik/i', $kindSourceText)
            ) {
                $kind = 'magazyn energii';
            } elseif (
                preg_match('/\bpanel(?:e)?\s+fotowoltaiczn(?:y|a|e|ych|ym)\b/iu', $kindSourceText)
                || preg_match('/\bpanele\s+fotowoltaiczne\b/iu', $kindSourceText)
                || preg_match('/\bpanel\s+solarn(?:y|a|e|ych|ym)\b/iu', $kindSourceText)
            ) {
                $kind = 'panel fotowoltaiczny';
            } elseif (
                preg_match('/\bprofil(?:e)?\s+montażow(?:y|a|e|ych|ym)\b/iu', $kindSourceText)
            ) {
                $kind = 'profil montażowy';
            } elseif (
                preg_match('/\bprzewód\s+solarn(?:y|a|e|ych|ym)\b/iu', $kindSourceText)
                || preg_match('/\bkabel\s+solarn(?:y|a|e|ych|ym)\b/iu', $kindSourceText)
                || preg_match('/\bsolar\s+cable\b/iu', $kindSourceText)
            ) {
                $kind = 'przewód solarny';
            }

            if ($kind !== null) {
                $detected['kind'] = ['val_text' => $kind, 'val_num' => null];
            }

            // 4. Cross section mm2
            if (preg_match('/(\d+(?:[.,]\d+)?)\s*mm(?:²|2)/ui', $fullText, $m)) {
                $val = str_replace(',', '.', $m[1]);
                $detected['cross_section_mm2'] = [
                    'val_text' => $val . ' mm²',
                    'val_num' => $val
                ];
            }

            // 5. Cores
            if (preg_match('/(\d+)\s*x\s*\d+(?:[.,]\d+)?\s*mm/ui', $fullText, $m)) {
                $cores = $m[1];
                $detected['cores'] = [
                    'val_text' => $cores,
                    'val_num' => $cores
                ];
            }

            // 6. Length m (ENHANCED REGEX)
            if (preg_match('/\b(\d+(?:[.,]\d+)?)\s*m(?!m|²|2)\b/ui', $fullText, $m)) {
                $val = str_replace(',', '.', $m[1]);
                $detected['length_m'] = [
                    'val_text' => $val . ' m',
                    'val_num' => $val
                ];
            }

            // 7. Producer Code (Refined)
            $producerCode = $extractStructuredValue(
                $p,
                [
                    ['producer_code'],
                    ['manufacturer_code'],
                    ['mpn'],
                    ['catalog_number']
                ],
                ['features', 'attributes'],
                ['kod producenta', 'producer code', 'mpn', 'nr katalogowy']
            );

            if ($producerCode !== null) {
                $producerCode = mb_substr(trim($producerCode), 0, 40);
                if (mb_strlen($producerCode) <= 2) {
                    $producerCode = null;
                }
            }

            // Fallback only: regex extraction from product text
            if (!$producerCode && preg_match('/kod\s*producenta[:\s]*([A-Za-z0-9\-\/\. ]{3,40})/iu', $fullText, $m)) {
                $candidate = trim($m[1]);
                // Cut off at stop words
                $stopWords = ['Stan', 'Marka', 'Rodzaj', 'Liczba', 'Przekrój', 'Długość', 'Parametry'];
                foreach ($stopWords as $stop) {
                    $pos = mb_stripos($candidate, $stop);
                    if ($pos !== false) {
                        $candidate = mb_substr($candidate, 0, $pos);
                    }
                }
                $candidate = trim($candidate);
                if (mb_strlen($candidate) > 2) {
                    $producerCode = mb_substr($candidate, 0, 40);
                }
            }
            if (!$producerCode && preg_match('/H1Z2Z2-K/i', $fullText)) {
                $producerCode = 'H1Z2Z2-K';
            }

            if ($producerCode) {
                $detected['producer_code'] = ['val_text' => $producerCode, 'val_num' => null];
            }

            // 8. IP rating (structured first, then description, then name as secondary hint)
            $ipRaw = $extractStructuredValue(
                $p,
                [
                    ['ip_rating'],
                    ['ip']
                ],
                ['features', 'attributes'],
                ['ip', 'ip rating', 'stopień ochrony', 'klasa szczelności', 'ochrona ip']
            );

            $ipRating = null;
            if ($ipRaw !== null && preg_match('/\bIP\s?(\d{2})\b/i', $ipRaw, $m)) {
                $ipRating = 'IP' . $m[1];
            }
            if ($ipRating === null && preg_match('/\bIP\s?(\d{2})\b/i', $cleanDesc . ' ' . $cleanShort, $m)) {
                $ipRating = 'IP' . $m[1];
            }
            if ($ipRating === null && preg_match('/\bIP\s?(\d{2})\b/i', $cleanName, $m)) {
                $ipRating = 'IP' . $m[1];
            }
            if ($ipRating !== null) {
                $detected['ip_rating'] = ['val_text' => strtoupper($ipRating), 'val_num' => null];
            }

            // 9. Working voltage (explicit label only)
            $workingVoltage = $extractStructuredValue(
                $p,
                [
                    ['working_voltage']
                ],
                ['features', 'attributes'],
                ['napięcie pracy', 'working voltage']
            );
            if ($workingVoltage !== null) {
                $workingVoltage = $normalizeSingleVoltage($workingVoltage);
            }
            if ($workingVoltage === null) {
                $workingVoltage = $extractLabeledValue(
                    (string) $descTextForLabels,
                    ['Napięcie pracy', 'Working voltage'],
                    $normalizeSingleVoltage
                );
            }
            if ($workingVoltage !== null) {
                $detected['working_voltage'] = ['val_text' => $workingVoltage, 'val_num' => null];
            }

            // 10. Rated current (explicit label only)
            $ratedCurrent = $extractStructuredValue(
                $p,
                [
                    ['rated_current']
                ],
                ['features', 'attributes'],
                ['prąd znamionowy', 'rated current']
            );
            if ($ratedCurrent !== null) {
                $ratedCurrent = $normalizeSingleCurrent($ratedCurrent);
            }
            if ($ratedCurrent === null) {
                $ratedCurrent = $extractLabeledValue(
                    (string) $descTextForLabels,
                    ['Prąd znamionowy', 'Rated current'],
                    $normalizeSingleCurrent
                );
            }
            if ($ratedCurrent !== null) {
                $detected['rated_current'] = ['val_text' => $ratedCurrent, 'val_num' => null];
            }

            // EXECUTE: UPSERT detected keys
            $upsertedCount = 0;
            foreach ($detected as $key => $data) {
                $stmtUpsert->execute([
                    ':product_id' => $productId,
                    ':attr_key' => $key,
                    ':value_text' => (string) $data['val_text'],
                    ':value_num' => $data['val_num'],
                    ':value_json' => null,
                    ':source' => 'enrich_regex'
                ]);
                $upsertedCount++;
            }
            $totalAttrUpserts += $upsertedCount;

            // CLEANUP: Remove supported keys that were NOT detected this time
            // Only touches attributes where source='enrich_regex'
            $cleanupCount = 0;
            foreach ($supportedKeys as $suppKey) {
                if (!isset($detected[$suppKey])) {
                    $stmtCleanup->execute([
                        ':product_id' => $productId,
                        ':attr_key' => $suppKey
                    ]);
                    $cleanupCount += $stmtCleanup->rowCount();
                }
            }
            $totalCleanups += $cleanupCount;

            echo "PRODUCT $shoperId ATTRS_UPSERTED $upsertedCount CLEANUP $cleanupCount\n";
        }

        // Save state (only if not debug mode)
        $savedState = false;
        if ($debugShoperId === null && $totalProducts > 0) {
            $newState = [
                'last_updated_at' => $processedLastUpdatedAt,
                'last_id' => $processedLastId
            ];
            file_put_contents($stateFile, json_encode($newState, JSON_PRETTY_PRINT), LOCK_EX);
            echo "NEXT_STATE: updated_at=$processedLastUpdatedAt, id=$processedLastId\n";
            $savedState = true;
        }

        echo "DONE\n";
        echo "TOTAL_PRODUCTS: $totalProducts\n";
        echo "TOTAL_ATTR_UPSERTS: $totalAttrUpserts\n";
        echo "TOTAL_CLEANUPS: $totalCleanups\n";

        $endTime = microtime(true);
        $durationMs = (int) (($endTime - $startTime) * 1000);
        echo "DURATION_MS: $durationMs\n";

        // Logs
        file_put_contents($logFile, date('Y-m-d H:i:s') . " DONE products=$totalProducts attrs=$totalAttrUpserts cleanups=$totalCleanups duration_ms=$durationMs\n", FILE_APPEND);

        $logger->info('products_enrich_attributes', 'OK', [
            'total_products' => $totalProducts,
            'attrs_upserted' => $totalAttrUpserts,
            'cleanups' => $totalCleanups,
            'shoper_id' => $debugShoperId
        ], $durationMs);

    } finally {
        // Release Lock safely
        if (isset($lock)) {
            try {
                // Method signature is release(), no args from CronLock.php
                $lock->release();
            } catch (Throwable $e) {
                // Should not happen, but don't crash script
                if (isset($logger)) {
                    $logger->error('products_enrich_attributes', 'LOCK Release Error', ['error' => $e->getMessage()], 0);
                } else {
                    echo "WARN: Lock release error: " . $e->getMessage() . "\n";
                }
            }
        }
    }

} catch (Throwable $e) {
    $endTime = microtime(true);
    $durationMs = (int) (($endTime - $startTime) * 1000);

    echo "FATAL_ERROR: " . $e->getMessage() . "\n";
    echo "TRACE: " . $e->getTraceAsString() . "\n";

    if (isset($logger)) {
        $logger->error('products_enrich_attributes', 'Exception', [
            'error' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'trace' => $e->getTraceAsString()
        ], $durationMs);
    }

    // Lock release handled in finally
    exit(1);
}

$output = ob_get_clean();
echo $output;
exit(0);
