<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/shoper_ping.log';
$start = microtime(true);
ob_start();

// Helper to mask secrets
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

    // 1) CronLock: acquire('shoper_ping', 0)
    if (!$lock->acquire('shoper_ping', 0)) {
        echo "LOCKED\n";
        $durationMs = (int) round((microtime(true) - $start) * 1000);

        $line = "[" . date('Y-m-d H:i:s') . "] HTTP: LOCKED | URL: N/A | Duration: {$durationMs} ms";
        file_put_contents($logFile, $line . "\n", FILE_APPEND);

        $logger->info('shoper_ping', 'LOCKED', ['msg' => 'Script is already running'], $durationMs);

        $output = ob_get_clean();
        echo $output;
        exit(0);
    }

    $c = $config['shoper'] ?? [];
    $baseUrl = rtrim((string) ($c['base_url'] ?? ''), '/');
    $clientId = (string) ($c['client_id'] ?? '');
    $token = (string) ($c['token'] ?? '');

    if ($baseUrl === '') {
        throw new RuntimeException("Brak shoper.base_url w config.php");
    }
    if ($clientId === '') {
        throw new RuntimeException("Brak shoper.client_id w config.php");
    }
    if ($token === '') {
        throw new RuntimeException("Brak shoper.token w config.php");
    }

    $paths = [
        '/webapi/rest/ping',
        '/webapi/rest/status',
        '/webapi/rest/shop',
        '/ping',
        '/status',
        '/shop'
    ];

    $http = new HttpClient();
    $rawFirst300 = '';
    $usedAuthVariant = '';
    $triedPaths = [];

    foreach ($paths as $path) {
        $finalUrl = $baseUrl . $path;
        $triedPaths[] = $finalUrl;

        // Variant A
        $headersA = [
            'X-Client-Id: ' . $clientId,
            'X-Auth-Token: ' . $token,
            'Accept: application/json'
        ];

        // Variant B
        $headersB = [
            'Authorization: Bearer ' . $token,
            'X-Client-Id: ' . $clientId,
            'Accept: application/json'
        ];

        // Try A
        $usedAuthVariant = 'A';
        $res = $http->request('GET', $finalUrl, $headersA, null, 30);
        $httpCode = (int) ($res['http_code'] ?? 0);

        if ($httpCode === 401 || $httpCode === 403) {
            // Try B
            $usedAuthVariant = 'B';
            $res = $http->request('GET', $finalUrl, $headersB, null, 30);
            $httpCode = (int) ($res['http_code'] ?? 0);
        }

        $rawBody = (string) ($res['raw'] ?? '');

        if ($httpCode === 200) {
            $rawFirst300 = substr($rawBody, 0, 300);
            break;
        }

        $rawFirst300 = substr($rawBody, 0, 300);
    }

    $durationMs = (int) round((microtime(true) - $start) * 1000);

    echo "SHOPER PING HTTP: {$httpCode}\n";
    echo "SHOPER URL: {$finalUrl}\n";
    echo "RAW(first 300 chars): {$rawFirst300}\n";
    echo "DURATION_MS: {$durationMs}\n";

    $context = [
        'http_code' => $httpCode,
        'url' => $finalUrl,
        'tried_paths' => $triedPaths,
        'auth_variant_used' => $usedAuthVariant,
        'raw_preview' => $rawFirst300,
        'masked_client_id' => mask($clientId),
        'masked_token' => mask($token)
    ];

    if ($httpCode >= 200 && $httpCode < 300) {
        $logger->info('shoper_ping', 'OK', $context, $durationMs);
    } else {
        $logger->error('shoper_ping', "Error HTTP $httpCode", $context, $durationMs);
    }

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
    $durationMs = (int) round((microtime(true) - $start) * 1000);
    if (isset($logger)) {
        $logger->error('shoper_ping', 'Exception', [
            'msg' => $e->getMessage(),
            'trace' => $e->getTraceAsString()
        ], $durationMs);
    }
}

$output = ob_get_clean();
$line = "[" . date('Y-m-d H:i:s') . "] HTTP: " . ($httpCode ?? 'null') . " | URL: " . ($finalUrl ?? 'null') . " | Duration: " . $durationMs . " ms";
file_put_contents($logFile, $line . "\n", FILE_APPEND);

echo $output;
