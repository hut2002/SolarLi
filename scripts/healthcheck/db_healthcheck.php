<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/cron_db_health.log';
ob_start();

try {
    $config = require __DIR__ . '/../config.php';
    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();

    // 1) Prosty test SQL
    $row = $pdo->query("SELECT NOW() AS now_time")->fetch();

    // 2) Zapis loga do bazy
    $logger = new Logger($pdo);
    $logger->info('db_healthcheck', 'DB OK', ['now' => $row['now_time'] ?? null]);

    // 3) Odczyt ostatniego loga
    $last = $pdo->query("SELECT id, level, context, message, created_at FROM sys_logs ORDER BY id DESC LIMIT 1")->fetch();

    echo "DB OK: " . ($row['now_time'] ?? '') . PHP_EOL;
    echo "LAST LOG: #" . ($last['id'] ?? '') . " [" . ($last['level'] ?? '') . "] " . ($last['context'] ?? '') . " - " . ($last['message'] ?? '') . " @ " . ($last['created_at'] ?? '') . PHP_EOL;

} catch (Throwable $e) {
    echo "DB ERROR: " . $e->getMessage() . PHP_EOL;
}

$output = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $output . "\n\n", FILE_APPEND);
echo $output;
