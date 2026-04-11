<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/allegro_auth.log';
ob_start();

try {
    $config = require __DIR__ . '/../config.php';
    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';
    require __DIR__ . '/../lib/AllegroApi.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);

    $allegro = new AllegroApi($config['allegro'] ?? []);
    $res = $allegro->deviceAuthStart();

    echo "HTTP: {$res['http_code']}\n";
    echo $res['raw'] . "\n";

    if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
        $data = $res['json'] ?? [];

        // Zapisz device_code + user_code do loga (na chwilê)
        $logger->info('allegro_auth_start', 'Device auth started', $data);

        // I do pliku (¿ebyœ widzia³ link i kod)
        echo "\nWEJDZ NA: " . ($data['verification_uri'] ?? '') . "\n";
        echo "KOD: " . ($data['user_code'] ?? '') . "\n";
        echo "DEVICE_CODE (do kroku finish): " . ($data['device_code'] ?? '') . "\n";
        echo "INTERVAL: " . ($data['interval'] ?? '') . "s\n";
        echo "EXPIRES_IN: " . ($data['expires_in'] ?? '') . "s\n";
    }
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

$out = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $out . "\n\n", FILE_APPEND);
file_put_contents(__DIR__ . '/../logs/allegro_device_code.txt', (string)($data['device_code'] ?? ''));
echo $out;
