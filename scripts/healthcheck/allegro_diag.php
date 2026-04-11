<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/allegro_diag.log';
ob_start();

try {
    $config = require __DIR__ . '/../config.php';

    $cid = (string)(($config['allegro']['client_id'] ?? ''));
    $cs  = (string)(($config['allegro']['client_secret'] ?? ''));

    echo "client_id_len=" . strlen($cid) . PHP_EOL;
    echo "client_secret_len=" . strlen($cs) . PHP_EOL;
    echo "client_id_prefix=" . substr($cid, 0, 6) . PHP_EOL;

    if ($cid === '' || $cs === '') {
        echo "ERROR: brak client_id albo client_secret w config.php" . PHP_EOL;
    } else {
        echo "OK: config ma oba pola" . PHP_EOL;
    }
} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}

$out = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $out . "\n\n", FILE_APPEND);
echo $out;
