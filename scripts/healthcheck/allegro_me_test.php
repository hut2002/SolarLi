<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/allegro_me_test.log';
ob_start();

try {
    $config = require __DIR__ . '/../config.php';
    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';
    require __DIR__ . '/../lib/AllegroApi.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);

    // 1) Pobierz id + refresh_token z bazy dla konto1
    $stmt = $pdo->prepare("SELECT id, refresh_token FROM alg_accounts WHERE code = :code LIMIT 1");
    $stmt->execute([':code' => 'konto1']);
    $row = $stmt->fetch();

    if (!$row) {
        throw new RuntimeException('Brak rekordu konto1 w tabeli alg_accounts.');
    }

    $accountId = (int)($row['id'] ?? 0);
    $refreshToken = (string)($row['refresh_token'] ?? '');

    if ($accountId <= 0) {
        throw new RuntimeException('Brak poprawnego ID konta dla konto1.');
    }
    if ($refreshToken === '') {
        throw new RuntimeException('Brak refresh_token w bazie dla konto1.');
    }

    // 2) Odœwie¿ access_token
    $allegro = new AllegroApi($config['allegro'] ?? []);
    $tokenRes = $allegro->refresh($refreshToken);

    if (($tokenRes['http_code'] ?? 0) < 200 || ($tokenRes['http_code'] ?? 0) >= 300) {
        $rawShort = substr((string)($tokenRes['raw'] ?? ''), 0, 200);
        throw new RuntimeException("Refresh token failed. HTTP={$tokenRes['http_code']} RAW(first200)={$rawShort}");
    }

    // RUCH 2: Allegro mo¿e zwróciæ NOWY refresh_token — zapisujemy go do DB
    $newRefresh = (string)($tokenRes['json']['refresh_token'] ?? '');
    if ($newRefresh !== '' && $newRefresh !== $refreshToken) {
        $stmtUp = $pdo->prepare("UPDATE alg_accounts SET refresh_token = :rt WHERE id = :id LIMIT 1");
        $stmtUp->execute([':rt' => $newRefresh, ':id' => $accountId]);
        $refreshToken = $newRefresh;
    }

    $accessToken = (string)($tokenRes['json']['access_token'] ?? '');
    if ($accessToken === '') {
        throw new RuntimeException('Brak access_token w odpowiedzi refresh().');
    }

    // 3) Testowy endpoint: /me (profil)
    $meRes = $allegro->apiGet($accessToken, '/me');

    echo "TOKEN HTTP: " . ($tokenRes['http_code'] ?? '') . PHP_EOL;
    echo "ME HTTP: " . ($meRes['http_code'] ?? '') . PHP_EOL;

    // Log do DB (bez tokenów)
    $logger->info('allegro_me_test', 'Allegro /me called', [
        'account' => 'konto1',
        'me_http' => $meRes['http_code'] ?? null,
        'me_json_keys' => is_array($meRes['json'] ?? null) ? array_keys($meRes['json']) : null,
    ]);

    // Log do pliku (bez tokenów)
    echo "ME RAW (first 300 chars): " . substr((string)($meRes['raw'] ?? ''), 0, 300) . PHP_EOL;

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}

$out = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $out . "\n\n", FILE_APPEND);
echo $out;
