<?php
declare(strict_types=1);

/**
 * Cron: shoper_fetch_producers.php
 *
 * Pobiera pe³n¹ listê producentów z Shopera (wszystkie strony)
 * i zapisuje lokaln¹ mapê:
 * producer_id -> producer_name
 *
 * Wynik zapisuje do:
 *   logs/shoper_producers_map.json
 */

$start = microtime(true);
ob_start();

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/CronLock.php';
require_once __DIR__ . '/../lib/HttpClient.php';

$durationMs = 0;

function mask(?string $val): string
{
    if ($val === null || $val === '') {
        return 'null';
    }
    return substr($val, 0, 6) . '...(len=' . strlen($val) . ')';
}

// PRODUCERS-PARSE START
// Marker dla tests/shoper_producers_parse_test.php: test wycina ten blok
// verbatim i wykonuje PRAWDZIWE funkcje (technika z docs/00 sekcja E).
// Markerow nie wolno usuwac ani przenosic.
function extractListFromResponse(array $json): array
{
    $list = $json['list'] ?? [];
    return is_array($list) ? $list : [];
}

function extractPagesFromResponse(array $json): int
{
    $pages = (int) ($json['pages'] ?? 1);
    return $pages > 0 ? $pages : 1;
}

function extractCurrentPageFromResponse(array $json): int
{
    $page = (int) ($json['page'] ?? 1);
    return $page > 0 ? $page : 1;
}
// PRODUCERS-PARSE END

try {
    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);
    $lock = new CronLock($pdo);

    if (!$lock->acquire('shoper_fetch_producers', 0)) {
        echo "LOCKED\n";
        $durationMs = (int) round((microtime(true) - $start) * 1000);
        $logger->info('shoper_fetch_producers', 'LOCKED', ['status' => 'locked'], $durationMs);
        $output = ob_get_clean();
        echo $output;
        exit(0);
    }

    $c = $config['shoper'] ?? [];
    $baseUrl = rtrim((string) ($c['base_url'] ?? ''), '/');
    $clientId = (string) ($c['client_id'] ?? '');
    $token = (string) ($c['token'] ?? '');
    $timeout = (int) ($c['timeout_sec'] ?? 30);

    if ($baseUrl === '') {
        throw new RuntimeException('Brak shoper.base_url w config.php');
    }
    if ($clientId === '') {
        throw new RuntimeException('Brak shoper.client_id w config.php');
    }
    if ($token === '') {
        throw new RuntimeException('Brak shoper.token w config.php');
    }

    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    $mapFile = $logDir . '/shoper_producers_map.json';
    $logFile = $logDir . '/shoper_fetch_producers.log';

    $http = new HttpClient();
    $endpointBase = $baseUrl . '/webapi/rest/producers';

    $headersA = [
        'X-Client-Id: ' . $clientId,
        'X-Auth-Token: ' . $token,
        'Accept: application/json',
    ];

    $headersB = [
        'Authorization: Bearer ' . $token,
        'X-Client-Id: ' . $clientId,
        'Accept: application/json',
    ];

    $allMap = [];
    $totalPages = 1;
    $fetchedPages = 0;
    $firstHttpCode = 0;
    $usedAuthVariant = 'A';

    for ($page = 1; $page <= $totalPages; $page++) {
        $url = $endpointBase . '?page=' . $page;

        $res = $http->request('GET', $url, $headersA, null, $timeout);
        $httpCode = (int) ($res['http_code'] ?? 0);

        if ($page === 1) {
            $firstHttpCode = $httpCode;
        }

        if (($httpCode === 401 || $httpCode === 403) && $page === 1) {
            $usedAuthVariant = 'B';
            $res = $http->request('GET', $url, $headersB, null, $timeout);
            $httpCode = (int) ($res['http_code'] ?? 0);
            $firstHttpCode = $httpCode;
        } elseif ($usedAuthVariant === 'B') {
            $res = $http->request('GET', $url, $headersB, null, $timeout);
            $httpCode = (int) ($res['http_code'] ?? 0);
        }

        $raw = (string) ($res['raw'] ?? '');
        $json = $res['json'] ?? null;

        if ($httpCode < 200 || $httpCode >= 300) {
            throw new RuntimeException('Shoper /producers request failed for page=' . $page . ', HTTP=' . $httpCode . ', raw=' . substr($raw, 0, 500));
        }

        if (!is_array($json)) {
            throw new RuntimeException('Shoper /producers returned invalid JSON for page=' . $page);
        }

        if ($page === 1) {
            $totalPages = extractPagesFromResponse($json);
        }

        $currentPage = extractCurrentPageFromResponse($json);
        $list = extractListFromResponse($json);

        foreach ($list as $item) {
            if (!is_array($item)) {
                continue;
            }

            $producerId = (int) ($item['producer_id'] ?? 0);
            $name = trim((string) ($item['name'] ?? ''));

            if ($producerId <= 0 || $name === '') {
                continue;
            }

            $allMap[(string) $producerId] = $name;
        }

        $fetchedPages++;
        echo "PAGE: {$currentPage}/{$totalPages} HTTP: {$httpCode} ITEMS: " . count($list) . "\n";
    }

    ksort($allMap, SORT_NATURAL);

    $payload = [
        'fetched_at' => date('Y-m-d H:i:s'),
        'source' => 'shoper:/webapi/rest/producers',
        'auth_variant_used' => $usedAuthVariant,
        'pages_fetched' => $fetchedPages,
        'count' => count($allMap),
        'map' => $allMap,
    ];

    $jsonOut = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    if ($jsonOut === false) {
        throw new RuntimeException('JSON encode failed for producers map: ' . json_last_error_msg());
    }

    file_put_contents($mapFile, $jsonOut, LOCK_EX);

    $durationMs = (int) round((microtime(true) - $start) * 1000);

    echo "OK\n";
    echo "HTTP_CODE: {$firstHttpCode}\n";
    echo "AUTH_VARIANT: {$usedAuthVariant}\n";
    echo "PAGES_FETCHED: {$fetchedPages}\n";
    echo "PRODUCERS_COUNT: " . count($allMap) . "\n";
    echo "MAP_FILE: {$mapFile}\n";
    echo "DURATION_MS: {$durationMs}\n";

    file_put_contents(
        $logFile,
        '[' . date('Y-m-d H:i:s') . "] HTTP={$firstHttpCode} AUTH={$usedAuthVariant} PAGES={$fetchedPages} COUNT=" . count($allMap) . " DURATION_MS={$durationMs}\n",
        FILE_APPEND
    );

    $logger->info('shoper_fetch_producers', 'OK', [
        'http_code' => $firstHttpCode,
        'endpoint' => $endpointBase,
        'auth_variant_used' => $usedAuthVariant,
        'pages_fetched' => $fetchedPages,
        'producers_count' => count($allMap),
        'map_file' => $mapFile,
        'masked_client_id' => mask($clientId),
        'masked_token' => mask($token),
    ], $durationMs);

} catch (Throwable $e) {
    $durationMs = (int) round((microtime(true) - $start) * 1000);
    echo 'ERROR: ' . $e->getMessage() . "\n";

    if (isset($logger)) {
        $logger->error('shoper_fetch_producers', 'Exception', [
            'msg' => $e->getMessage(),
            'file' => $e->getFile(),
            'line' => $e->getLine(),
        ], $durationMs);
    }

    $output = ob_get_clean();
    echo $output;
    exit(1);
}

$output = ob_get_clean();
echo $output;
exit(0);