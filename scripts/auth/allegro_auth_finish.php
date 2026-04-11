<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/allegro_auth.log';
ob_start();

try {
    // konto do zapisania refresh_token (na start: konto1)
    $accountCode = 'konto1';

    // device_code bierzemy z pliku
    $deviceCode = trim((string)@file_get_contents(__DIR__ . '/../logs/allegro_device_code.txt'));
    if ($deviceCode === '') {
        throw new RuntimeException("Brak device_code. Wpisz go do: logs/allegro_device_code.txt");
    }

    $config = require __DIR__ . '/../config.php';
    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';
    require __DIR__ . '/../lib/AllegroApi.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);

    $allegro = new AllegroApi($config['allegro'] ?? []);
    $res = $allegro->deviceAuthToken($deviceCode);

    echo "HTTP: {$res['http_code']}\n";
    echo $res['raw'] . "\n";

    if ($res['http_code'] >= 200 && $res['http_code'] < 300) {
        $data = $res['json'] ?? [];
        $refresh = (string)($data['refresh_token'] ?? '');

        if ($refresh === '') {
            throw new RuntimeException('Brak refresh_token w odpowiedzi.');
        }

        $stmt = $pdo->prepare("UPDATE alg_accounts SET refresh_token = :rt WHERE code = :code LIMIT 1");
        $stmt->execute([':rt' => $refresh, ':code' => $accountCode]);

        $logger->info('allegro_auth_finish', 'Refresh token saved', ['account' => $accountCode]);

        echo "\nOK: refresh_token zapisany do bazy dla konta: {$accountCode}\n";
        @unlink(__DIR__ . '/../logs/allegro_device_code.txt');
        echo "Device code file cleared.\n";
    } else {
        // np. authorization_pending dopóki nie zatwierdzisz w przegl¹darce
        $logger->warn('allegro_auth_finish', 'Token not ready', $res['json'] ?? null);
    }

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}

$out = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $out . "\n\n", FILE_APPEND);
echo $out;
