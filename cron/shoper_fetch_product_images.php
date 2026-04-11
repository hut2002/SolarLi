<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/shoper_fetch_product_images.log';
$start = microtime(true);
ob_start();

function mask(?string $val): string
{
    if ($val === null || $val === '')
        return 'null';
    return substr($val, 0, 6) . '...(len=' . strlen($val) . ')';
}

$httpCode = 0;
$finalUrl = 'N/A';
$durationMs = 0;

try {
    $config = require __DIR__ . '/../config.php';

    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';
    require __DIR__ . '/../lib/CronLock.php';
    require __DIR__ . '/../lib/HttpClient.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);
    $lock = new CronLock($pdo);

    if (!$lock->acquire('shoper_fetch_product_images', 0)) {
        echo "LOCKED\n";
        $durationMs = (int) round((microtime(true) - $start) * 1000);

        $line = "[" . date('Y-m-d H:i:s') . "] HTTP: LOCKED | URL: N/A | Duration: {$durationMs} ms";
        file_put_contents($logFile, $line . "\n", FILE_APPEND);

        $logger->info('shoper_fetch_product_images', 'LOCKED', ['msg' => 'Script is already running'], $durationMs);

        $output = ob_get_clean();
        echo $output;
        exit(0);
    }

    $c = $config['shoper'] ?? [];
    $baseUrl = rtrim((string) ($c['base_url'] ?? ''), '/');
    $clientId = (string) ($c['client_id'] ?? '');
    $token = (string) ($c['token'] ?? '');
    $timeout = (int) ($c['timeout_sec'] ?? 30);

    if ($baseUrl === '')
        throw new RuntimeException("Brak shoper.base_url w config.php");
    if ($clientId === '')
        throw new RuntimeException("Brak shoper.client_id w config.php");
    if ($token === '')
        throw new RuntimeException("Brak shoper.token w config.php");
    if ($timeout <= 0)
        $timeout = 30;

    // Resume state / limit per run
    $logsDir = __DIR__ . '/../logs';
    if (!is_dir($logsDir)) {
        @mkdir($logsDir, 0775, true);
    }

    $stateFile = $logsDir . '/.shoper_images_page.state';

    $maxPagesPerRun = (int) (($c['images_max_pages_per_run'] ?? $c['product_images_max_pages_per_run'] ?? 10));
    if ($maxPagesPerRun < 1)
        $maxPagesPerRun = 10;

    $startPage = 1;
    if (is_file($stateFile)) {
        $tmp = trim((string) file_get_contents($stateFile));
        $startPage = (int) $tmp;
        if ($startPage < 1)
            $startPage = 1;
    }

    $page = $startPage;
    $stopAtPage = $page + $maxPagesPerRun - 1;

    $http = new HttpClient();

    $upsert = $pdo->prepare("
        INSERT INTO src_shoper_product_images
            (gfx_id, product_id, sort_order, is_main, is_hidden, extension, name, data_json, data_hash, fetched_at, created_at, updated_at)
        VALUES
            (:gfx_id, :product_id, :sort_order, :is_main, :is_hidden, :extension, :name, :data_json, :data_hash, :fetched_at, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            product_id = VALUES(product_id),
            sort_order = VALUES(sort_order),
            is_main = VALUES(is_main),
            is_hidden = VALUES(is_hidden),
            extension = VALUES(extension),
            name = VALUES(name),
            data_json = VALUES(data_json),
            data_hash = VALUES(data_hash),
            fetched_at = VALUES(fetched_at),
            updated_at = NOW()
    ");

    $pages = 1;
    $totalItems = 0;
    $totalUpserts = 0;

    $usedAuthVariant = '';
    $rawPreview = '';
    $errors = [];

    echo "START_PAGE: {$startPage}\n";
    echo "MAX_PAGES_PER_RUN: {$maxPagesPerRun}\n";
    echo "STOP_AT_PAGE: {$stopAtPage}\n";

    do {
        $qs = http_build_query(['page' => $page]);
        $finalUrl = $baseUrl . '/webapi/rest/product-images' . ($qs !== '' ? ('?' . $qs) : '');

        $headersA = [
            'X-Client-Id: ' . $clientId,
            'X-Auth-Token: ' . $token,
            'Accept: application/json'
        ];

        $headersB = [
            'Authorization: Bearer ' . $token,
            'X-Client-Id: ' . $clientId,
            'Accept: application/json'
        ];

        // Try A
        $usedAuthVariant = 'A';
        $res = $http->request('GET', $finalUrl, $headersA, null, $timeout);
        $httpCode = (int) ($res['http_code'] ?? 0);

        if ($httpCode !== 200) {
            $usedAuthVariant = 'B';
            $res = $http->request('GET', $finalUrl, $headersB, null, $timeout);
            $httpCode = (int) ($res['http_code'] ?? 0);
        }

        $raw = (string) ($res['raw'] ?? '');
        $rawPreview = substr($raw, 0, 300);

        if ($httpCode !== 200) {
            $errors[] = [
                'page' => $page,
                'http' => $httpCode,
                'url' => $finalUrl,
                'auth_variant' => $usedAuthVariant,
                'raw_preview' => $rawPreview,
            ];
            echo "HTTP ERROR page={$page} http={$httpCode}\n";
            break;
        }

        $json = json_decode($raw, true);
        if (!is_array($json)) {
            $errors[] = [
                'page' => $page,
                'http' => $httpCode,
                'url' => $finalUrl,
                'auth_variant' => $usedAuthVariant,
                'raw_preview' => $rawPreview,
                'json_error' => json_last_error_msg(),
            ];
            echo "JSON ERROR page={$page}: " . json_last_error_msg() . "\n";
            break;
        }

        $pages = (int) ($json['pages'] ?? 1);
        if ($pages <= 0)
            $pages = 1;

        $list = $json['list'] ?? [];
        if (!is_array($list))
            $list = [];

        $fetchedAt = date('Y-m-d H:i:s');

        $pageItems = 0;
        foreach ($list as $item) {
            if (!is_array($item))
                continue;

            $gfxId = (int) ($item['gfx_id'] ?? 0);
            if ($gfxId <= 0)
                continue;

            $productId = (int) ($item['product_id'] ?? 0);
            $sortOrder = (int) ($item['order'] ?? 0);
            $isHidden = (int) ($item['hidden'] ?? 0);
            $isMain = (int) ($item['main'] ?? 0);

            $extension = isset($item['extension']) ? (string) $item['extension'] : null;
            $name = isset($item['name']) ? (string) $item['name'] : null;

            $itemJson = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($itemJson === false)
                $itemJson = '{}';
            $hash = sha1($itemJson);

            $upsert->execute([
                ':gfx_id' => $gfxId,
                ':product_id' => $productId,
                ':sort_order' => $sortOrder,
                ':is_main' => $isMain ? 1 : 0,
                ':is_hidden' => $isHidden ? 1 : 0,
                ':extension' => $extension,
                ':name' => $name,
                ':data_json' => $itemJson,
                ':data_hash' => $hash,
                ':fetched_at' => $fetchedAt,
            ]);

            $pageItems++;
            $totalUpserts++;
        }

        $totalItems += $pageItems;

        echo "PAGE {$page}/{$pages} HTTP {$httpCode} ITEMS {$pageItems} AUTH {$usedAuthVariant}\n";

        usleep(1500000);

        $page++;
    } while ($page <= $pages && $page <= $stopAtPage);

    if (empty($errors) && $httpCode === 200) {
        $nextPage = ($page <= $pages) ? $page : 1;
        $ok = @file_put_contents($stateFile, (string) $nextPage, LOCK_EX);
        if ($ok === false) {
            $errors[] = ['state_save' => 'FAILED', 'state_file' => $stateFile, 'next_page' => $nextPage];
            echo "WARN: Could not write state file: {$stateFile}\n";
        } else {
            echo "NEXT_PAGE_SAVED: {$nextPage}\n";
        }
    }

    $durationMs = (int) round((microtime(true) - $start) * 1000);

    echo "DONE\n";
    echo "TOTAL_ITEMS: {$totalItems}\n";
    echo "TOTAL_UPSERTS: {$totalUpserts}\n";
    echo "LAST_HTTP: {$httpCode}\n";
    echo "LAST_URL: {$finalUrl}\n";
    echo "RAW(first 300 chars): {$rawPreview}\n";
    echo "DURATION_MS: {$durationMs}\n";

    $context = [
        'last_http_code' => $httpCode,
        'last_url' => $finalUrl,
        'total_items' => $totalItems,
        'total_upserts' => $totalUpserts,
        'pages_last_seen' => $pages,
        'start_page' => $startPage,
        'stop_at_page' => $stopAtPage,
        'max_pages_per_run' => $maxPagesPerRun,
        'auth_variant_last_used' => $usedAuthVariant,
        'errors' => $errors,
        'masked_client_id' => mask($clientId),
        'masked_token' => mask($token),
    ];

    if (empty($errors) && $httpCode >= 200 && $httpCode < 300) {
        $logger->info('shoper_fetch_product_images', 'OK', $context, $durationMs);
    } else {
        $logger->error('shoper_fetch_product_images', 'ERROR', $context, $durationMs);
    }

} catch (Throwable $e) {
    $durationMs = (int) round((microtime(true) - $start) * 1000);
    echo "ERROR: " . $e->getMessage() . "\n";

    if (isset($logger)) {
        $logger->error('shoper_fetch_product_images', 'Exception', [
            'msg' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ], $durationMs);
    }
}

$output = ob_get_clean();
$line = "[" . date('Y-m-d H:i:s') . "] HTTP: " . ($httpCode ?? 'null') . " | URL: " . ($finalUrl ?? 'null') . " | Duration: " . ($durationMs ?? 0) . " ms";
file_put_contents($logFile, $line . "\n", FILE_APPEND);

echo $output;
