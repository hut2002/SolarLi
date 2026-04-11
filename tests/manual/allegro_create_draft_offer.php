<?php
declare(strict_types=1);

$root = getcwd();
$config = require $root . '/config.php';
require $root . '/lib/Db.php';
require $root . '/lib/AllegroApi.php';

$pdo = (new Db($config['db']))->pdo();

$stmt = $pdo->prepare("SELECT id, refresh_token FROM alg_accounts WHERE code=:code LIMIT 1");
$stmt->execute([':code' => 'konto1']);
$acc = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$acc) {
    echo "NO_ACCOUNT\n";
    exit(1);
}

if (!isset($argv[1]) || (int)$argv[1] <= 0) { fwrite(STDERR, "USAGE: php83 cron/allegro_create_draft_offer.php SHOPER_ID
"); exit(1); }
$shoperId = (int)$argv[1];
$al = new AllegroApi($config['allegro'] ?? []);
$tok = $al->refresh((string)$acc['refresh_token']);
echo "TOKEN_HTTP: " . ($tok['http_code'] ?? '') . PHP_EOL;

$newRt = (string)($tok['json']['refresh_token'] ?? '');
if ($newRt !== '' && $newRt !== (string)$acc['refresh_token']) {
    $up = $pdo->prepare("UPDATE alg_accounts SET refresh_token=:rt WHERE id=:id LIMIT 1");
    $up->execute([':rt' => $newRt, ':id' => $acc['id']]);
    echo "REFRESH_ROTATED: YES\n";
} else {
    echo "REFRESH_ROTATED: NO\n";
}

$accessToken = (string)($tok['json']['access_token'] ?? '');
if ($accessToken === '') {
    echo "NO_ACCESS_TOKEN\n";
    exit(1);
}

$stmt = $pdo->prepare("SELECT shoper_product_id, name, price_gross, purchase_price_net, allegro_price_gross, stock, raw_json, allegro_category_id FROM products WHERE shoper_product_id=:sid LIMIT 1");
if (!isset($argv[1]) || (int)$argv[1] <= 0) { fwrite(STDERR, "USAGE: php83 cron/allegro_create_draft_offer.php SHOPER_ID\n"); exit(1); }
$shoperId = (int)$argv[1];
$stmt->execute([':sid' => $shoperId]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$row) {
    echo "PRODUCT_NOT_FOUND\n";
    exit(1);
}

$raw = json_decode((string)$row['raw_json'], true);
$imgs = [];
foreach (($raw['integrator']['images'] ?? []) as $img) {
    $url = (string)($img['url'] ?? '');
    if ($url !== '') {
        $imgs[] = $url;
    }
}

$rawName = (string)$row['name'];
$baseName = str_replace("\xC2\xA0", ' ', $rawName);
$baseName = preg_replace('/\s+/u', ' ', $baseName);
$baseName = is_string($baseName) ? trim($baseName) : trim($rawName);
$unitExactPrice = max(0.000001, (float)($row['purchase_price_net'] ?? 0) * 1.20 * 1.23 * 1.08);
$packQty = 1;
if ($unitExactPrice < 1.0) {
    $minPackQty = (int)ceil(1.0 / $unitExactPrice);
    if ($minPackQty <= 10) {
        $packQty = 10;
    } elseif ($minPackQty <= 25) {
        $packQty = 25;
    } elseif ($minPackQty <= 50) {
        $packQty = 50;
    } elseif ($minPackQty <= 100) {
        $packQty = 100;
    } else {
        $packQty = (int)(ceil($minPackQty / 100) * 100);
    }
}
$offerName = $packQty > 1 ? ($baseName . ' - ' . $packQty . ' szt.') : $baseName;
$offerPrice = number_format(max(1.00, $unitExactPrice * $packQty), 2, '.', '');
$offerStock = max(1, $packQty > 1 ? intdiv(max(0, (int)$row['stock']), $packQty) : (int)$row['stock']);

$payload = [
    'name' => $offerName,
    'productSet' => [[
        'product' => [
            'name' => $offerName,
            'category' => ['id' => (string)$row['allegro_category_id']],
            'images' => $imgs,
            'parameters' => [
                ['id' => '230753', 'values' => [$packQty]],
                ['id' => '224017', 'values' => [(string)$row['shoper_product_id']]],
                ['id' => '248811', 'values' => ['Bez marki']],
            ],
        ],
        'quantity' => ['value' => 1],
        'responsibleProducer' => ['id' => '42f7dc72-77fe-4ff1-90e8-dbb41d21bf44'],
        'responsiblePerson' => ['id' => '2ecb556c-f253-4be2-acab-1de5a1e08412'],
        'safetyInformation' => ['type' => 'TEXT', 'description' => 'Uzywaj zgodnie z przeznaczeniem. Przechowuj poza zasiegiem dzieci. Przed montazem sprawdz zgodnosc wymiaru M8 i warunki pracy elementu.'],
    ]],
    'parameters' => [
        ['id' => '11323', 'values' => ['Nowy']],
    ],
    'sellingMode' => [
        'format' => 'BUY_NOW',
        'price' => [
            'amount' => $offerPrice,
            'currency' => 'PLN',
        ],
    ],
    'stock' => [
        'available' => $offerStock,
        'unit' => 'UNIT',
    ],
    'publication' => [
        'status' => 'INACTIVE',
    ],
    'description' => [
        'sections' => [[
            'items' => [[
                'type' => 'TEXT',
                'content' => '<p>Test draft offer dla produktu ' . $shoperId . '. Pakiet: ' . $packQty . ' szt.</p>',
            ]],
        ]],
    ],
];

$apiBase = rtrim((string)$config['allegro']['api_base'], '/');
$url = $apiBase . '/sale/product-offers';

$payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

$ch = curl_init($url);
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
    CURLOPT_HEADERFUNCTION => function($ch, $line) use (&$responseHeaders) {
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
    echo 'CURL_ERROR: ' . curl_error($ch) . PHP_EOL;
    curl_close($ch);
    exit(1);
}
$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$respJson = json_decode((string)$rawResp, true);

$ts = date('Ymd_His');
$payloadFile = $root . '/logs/offer' . $shoperId . '_draft_' . $ts . '.payload.json';
$responseFile = $root . '/logs/offer' . $shoperId . '_draft_' . $ts . '.response.json';
file_put_contents($payloadFile, $payloadJson . PHP_EOL);
file_put_contents($responseFile, json_encode([
    'http_code' => $http,
    'headers' => $responseHeaders,
    'json' => $respJson,
    'raw' => $rawResp,
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) . PHP_EOL);

echo "POST_HTTP: " . $http . PHP_EOL;
echo "PAYLOAD_FILE: " . $payloadFile . PHP_EOL;
echo "RESPONSE_FILE: " . $responseFile . PHP_EOL;
if (isset($responseHeaders['location'])) {
    echo "LOCATION: " . $responseHeaders['location'] . PHP_EOL;
}

$printed = 0;
if (is_array($respJson['errors'] ?? null)) {
    foreach ($respJson['errors'] as $e) {
        echo 'ERROR: code=' . ($e['code'] ?? '') . ' | message=' . ($e['message'] ?? '') . ' | userMessage=' . ($e['userMessage'] ?? '') . PHP_EOL;
        $printed++;
    }
}
if (is_array($respJson['validation']['errors'] ?? null)) {
    foreach ($respJson['validation']['errors'] as $e) {
        echo 'VALIDATION_ERROR: code=' . ($e['code'] ?? '') . ' | message=' . ($e['message'] ?? '') . ' | userMessage=' . ($e['userMessage'] ?? '') . PHP_EOL;
        $printed++;
    }
}
if ($printed === 0) {
    echo "NO_TOP_LEVEL_ERRORS_PRINTED\n";
}
