<?php
declare(strict_types=1);
$logFile = __DIR__ . '/../logs/cron_test_woo.log';
ob_start();

$config = require __DIR__ . '/../config.php';
require __DIR__ . '/../lib/WooApi.php';

$api = new WooApi(
    (string) $config['woo_base_url'],
    (string) $config['woo_consumer_key'],
    (string) $config['woo_consumer_secret']
);

$result = $api->get('/wp-json/wc/v3/orders', [
    'per_page' => 1,
]);

echo "HTTP: " . $result['http_code'] . PHP_EOL;

if ($result['http_code'] >= 200 && $result['http_code'] < 300) {
    echo "OK: Woo REST dziala." . PHP_EOL;
} else {
    echo "ERROR: Woo REST nie dziala (brak 2xx)." . PHP_EOL;
}

echo $result['raw'] . PHP_EOL;

$output = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $output . "\n\n", FILE_APPEND);
echo $output;
