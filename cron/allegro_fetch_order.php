<?php
declare(strict_types=1);

$logFile = __DIR__ . '/../logs/allegro_fetch_orders.log';
ob_start();
$startedAt = microtime(true);

// LOCK: nie pozwól uruchomiæ 2x tego samego crona równolegle
$lockPath = __DIR__ . '/../logs/lock_allegro_fetch_orders.lock';
$lockFp = fopen($lockPath, 'c');
if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    echo "LOCKED: another instance is running\n";
    $out = ob_get_clean();
    file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $out . "\n\n", FILE_APPEND);
    exit;
}

try {
    $config = require __DIR__ . '/../config.php';
    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';
    require __DIR__ . '/../lib/AllegroApi.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);

    // 1) Pobierz allegro_account_id + refresh_token dla konto1
    $stmt = $pdo->prepare("SELECT id, refresh_token FROM alg_accounts WHERE code = :code LIMIT 1");
    $stmt->execute([':code' => 'konto1']);
    $acc = $stmt->fetch();

    $accountId = (int)($acc['id'] ?? 0);
    $refreshToken = (string)($acc['refresh_token'] ?? '');

    if ($accountId <= 0) {
        throw new RuntimeException('Brak konta konto1 w tabeli alg_accounts.');
    }
    if ($refreshToken === '') {
        throw new RuntimeException('Brak refresh_token w bazie dla konto1.');
    }

    // 2) Refresh -> access_token
    $allegro = new AllegroApi($config['allegro'] ?? []);
    $tokenRes = $allegro->refresh($refreshToken);

    if (($tokenRes['http_code'] ?? 0) < 200 || ($tokenRes['http_code'] ?? 0) >= 300) {
        throw new RuntimeException("Refresh token failed. HTTP={$tokenRes['http_code']} RAW={$tokenRes['raw']}");
    }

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

    // 3) Pobierz checkout-forms (zamówienia)
    // Na start bierzemy ma³¹ paczkê, ¿eby nie zalaæ logów
    $ordersRes = $allegro->apiGet($accessToken, '/order/checkout-forms', [
        'limit' => 10,
        'offset' => 0,
    ]);

    echo "TOKEN HTTP: " . ($tokenRes['http_code'] ?? '') . PHP_EOL;
    echo "ORDERS HTTP: " . ($ordersRes['http_code'] ?? '') . PHP_EOL;

    if (($ordersRes['http_code'] ?? 0) < 200 || ($ordersRes['http_code'] ?? 0) >= 300) {
        throw new RuntimeException("Orders fetch failed. HTTP={$ordersRes['http_code']} RAW={$ordersRes['raw']}");
    }

    $data = $ordersRes['json'] ?? [];
    $checkoutForms = $data['checkoutForms'] ?? null;

    if (!is_array($checkoutForms)) {
        throw new RuntimeException('Brak checkoutForms w odpowiedzi.');
    }

    $inserted = 0;
    $updated = 0;

    // Przygotuj statement "upsert" (bez duplikatów)
    // UNIQUE: (allegro_order_id, allegro_account_id)
    $sql = "
        INSERT INTO alg_orders (allegro_order_id, allegro_account_id, buyer_email, status, raw_json, created_at)
        VALUES (:oid, :aid, :email, 'new', :raw, NOW())
        ON DUPLICATE KEY UPDATE
          buyer_email = VALUES(buyer_email),
          raw_json = VALUES(raw_json),
          updated_at = NOW()
    ";
    $upsert = $pdo->prepare($sql);

    foreach ($checkoutForms as $cf) {
        if (!is_array($cf)) {
            continue;
        }

        $oid = (string)($cf['id'] ?? '');
        if ($oid === '') {
            continue;
        }

        // buyer.email bywa w strukturze buyer -> email
        $email = null;
        if (isset($cf['buyer']) && is_array($cf['buyer'])) {
            $emailVal = $cf['buyer']['email'] ?? null;
            if (is_string($emailVal) && $emailVal !== '') {
                $email = $emailVal;
            }
        }

        $raw = json_encode($cf, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($raw === false) {
            $raw = '{}';
        }

        // sprawdŸ czy ju¿ istnieje (¿eby policzyæ inserted/updated)
        $check = $pdo->prepare("SELECT id FROM alg_orders WHERE allegro_order_id = :oid AND allegro_account_id = :aid LIMIT 1");
        $check->execute([':oid' => $oid, ':aid' => $accountId]);
        $exists = (bool)$check->fetch();

        $upsert->execute([
            ':oid' => $oid,
            ':aid' => $accountId,
            ':email' => $email,
            ':raw' => $raw,
        ]);

        if ($exists) {
            $updated++;
        } else {
            $inserted++;
        }
    }

    $logger->info('allegro_fetch_orders', 'Fetched and saved checkout-forms', [
        'account' => 'konto1',
        'orders_http' => $ordersRes['http_code'] ?? null,
        'count_received' => count($checkoutForms),
        'inserted' => $inserted,
        'updated' => $updated,
    ]);

    echo "RECEIVED: " . count($checkoutForms) . PHP_EOL;
    echo "INSERTED: " . $inserted . PHP_EOL;
    echo "UPDATED: " . $updated . PHP_EOL;

} catch (Throwable $e) {
    echo "ERROR: " . $e->getMessage() . PHP_EOL;
}

$durationMs = (int) round((microtime(true) - $startedAt) * 1000);
echo "DURATION_MS: {$durationMs}\n";
$out = ob_get_clean();
file_put_contents($logFile, "[" . date('Y-m-d H:i:s') . "]\n" . $out . "\n\n", FILE_APPEND);
echo $out;
