<?php
declare(strict_types=1);

/**
 * Cron: allegro_fetch_category_parameters.php
 *
 * U¿ycie:
 *   php83 cron/allegro_fetch_category_parameters.php 323228
 *
 * Dzia³anie:
 * - bierze category_id z CLI
 * - odœwie¿a access token przez refresh_token z alg_accounts.id = 1
 * - pobiera GET /sale/categories/{categoryId}/parameters
 * - zapisuje/aktualizuje rekordy w alg_category_parameters
 */

$startedAt = microtime(true);
ob_start();
$exitCode = 0;

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/AllegroApi.php';

try {
    if (!isset($argv[1]) || trim((string) $argv[1]) === '') {
        throw new InvalidArgumentException("Usage: php83 cron/allegro_fetch_category_parameters.php CATEGORY_ID");
    }

    $categoryId = trim((string) $argv[1]);

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);

    $account = loadAllegroAccountForRefresh($pdo, 1);
    $tokenData = refreshAccessToken($pdo, $config, $account);

    $allegro = new AllegroApi($config['allegro'] ?? []);
    $res = $allegro->apiGet($tokenData['access_token'], '/sale/categories/' . rawurlencode($categoryId) . '/parameters');

    $httpCode = (int) ($res['http_code'] ?? 0);
    $json = $res['json'] ?? null;
    $raw = (string) ($res['raw'] ?? '');

    if ($httpCode < 200 || $httpCode >= 300) {
        throw new RuntimeException("Allegro parameters fetch failed. HTTP={$httpCode} RAW=" . substr($raw, 0, 1000));
    }

    if (!is_array($json) || !isset($json['parameters']) || !is_array($json['parameters'])) {
        throw new RuntimeException('Invalid Allegro response: missing parameters array');
    }

    $parameters = $json['parameters'];
    $saved = 0;

    $stmt = $pdo->prepare("
        INSERT INTO alg_category_parameters (
            category_id,
            parameter_id,
            name,
            scope,
            type,
            required,
            required_for_product,
            describes_product,
            custom_values_enabled,
            required_if_json,
            displayed_if_json,
            restrictions_json,
            dictionary_json,
            raw_json,
            created_at,
            updated_at
        ) VALUES (
            :category_id,
            :parameter_id,
            :name,
            :scope,
            :type,
            :required,
            :required_for_product,
            :describes_product,
            :custom_values_enabled,
            :required_if_json,
            :displayed_if_json,
            :restrictions_json,
            :dictionary_json,
            :raw_json,
            NOW(),
            NOW()
        )
        ON DUPLICATE KEY UPDATE
            name = VALUES(name),
            scope = VALUES(scope),
            type = VALUES(type),
            required = VALUES(required),
            required_for_product = VALUES(required_for_product),
            describes_product = VALUES(describes_product),
            custom_values_enabled = VALUES(custom_values_enabled),
            required_if_json = VALUES(required_if_json),
            displayed_if_json = VALUES(displayed_if_json),
            restrictions_json = VALUES(restrictions_json),
            dictionary_json = VALUES(dictionary_json),
            raw_json = VALUES(raw_json),
            updated_at = NOW()
    ");

    foreach ($parameters as $param) {
        if (!is_array($param)) {
            continue;
        }

        $parameterId = trim((string) ($param['id'] ?? ''));
        if ($parameterId === '') {
            continue;
        }

        $requiredIf = $param['requiredIf'] ?? null;
        $displayedIf = $param['displayedIf'] ?? null;
        $restrictions = $param['restrictions'] ?? null;
        $dictionaryValues = $param['dictionary']['values'] ?? null;

        $stmt->execute([
            ':category_id' => $categoryId,
            ':parameter_id' => $parameterId,
            ':name' => (string) ($param['name'] ?? ''),
            ':scope' => resolveScopeFromParameter($param),
            ':type' => normalizeNullableString($param['type'] ?? null),
            ':required' => toTinyInt($param['required'] ?? false),
            ':required_for_product' => toTinyInt($param['requiredForProduct'] ?? false),
            ':describes_product' => toTinyInt($param['options']['describesProduct'] ?? false),
            ':custom_values_enabled' => toTinyInt($param['options']['customValuesEnabled'] ?? false),
            ':required_if_json' => jsonOrNull($requiredIf),
            ':displayed_if_json' => jsonOrNull($displayedIf),
            ':restrictions_json' => jsonOrNull($restrictions),
            ':dictionary_json' => jsonOrNull($dictionaryValues),
            ':raw_json' => jsonOrThrow($param),
        ]);

        $saved++;
    }

    $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

    $logger->info('allegro_fetch_category_parameters', 'OK', [
        'category_id' => $categoryId,
        'http_code' => $httpCode,
        'saved_count' => $saved,
    ], $durationMs);

    echo "OK\n";
    echo "CATEGORY_ID: {$categoryId}\n";
    echo "HTTP_CODE: {$httpCode}\n";
    echo "PARAMETERS_FOUND: " . count($parameters) . "\n";
    echo "PARAMETERS_SAVED: {$saved}\n";
    echo "DURATION_MS: {$durationMs}\n";

} catch (Throwable $e) {
    $exitCode = 1;
    $durationMs = (int) round((microtime(true) - $startedAt) * 1000);

    echo "ERROR: " . $e->getMessage() . PHP_EOL;
    echo "FILE: " . $e->getFile() . PHP_EOL;
    echo "LINE: " . $e->getLine() . PHP_EOL;
    echo "DURATION_MS: " . $durationMs . PHP_EOL;
}

$output = ob_get_clean();
echo $output;
exit($exitCode);

/**
 * --------------------------------------------------------------------------
 * Helpers
 * --------------------------------------------------------------------------
 */

function loadAllegroAccountForRefresh(PDO $pdo, int $accountId): array
{
    $stmt = $pdo->prepare("
        SELECT id, refresh_token
        FROM alg_accounts
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $accountId]);

    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$row) {
        throw new RuntimeException("alg_accounts record not found for id={$accountId}");
    }

    $refreshToken = trim((string) ($row['refresh_token'] ?? ''));
    if ($refreshToken === '') {
        throw new RuntimeException("Missing refresh_token in alg_accounts for id={$accountId}");
    }

    return [
        'id' => (int) $row['id'],
        'refresh_token' => $refreshToken,
    ];
}

function refreshAccessToken(PDO $pdo, array $config, array $auth): array
{
    $allegro = new AllegroApi($config['allegro'] ?? []);
    $tokenRes = $allegro->refresh((string) $auth['refresh_token']);

    $httpCode = (int) ($tokenRes['http_code'] ?? 0);
    if ($httpCode < 200 || $httpCode >= 300) {
        $rawShort = substr((string) ($tokenRes['raw'] ?? ''), 0, 1000);
        throw new RuntimeException("Refresh token failed. HTTP={$httpCode} RAW={$rawShort}");
    }

    $json = $tokenRes['json'] ?? null;
    if (!is_array($json)) {
        throw new RuntimeException('Invalid refresh token response JSON');
    }

    $accessToken = trim((string) ($json['access_token'] ?? ''));
    if ($accessToken === '') {
        throw new RuntimeException('Missing access_token in refresh response');
    }

    $newRefresh = trim((string) ($json['refresh_token'] ?? ''));
    if ($newRefresh !== '' && $newRefresh !== (string) $auth['refresh_token']) {
        $stmt = $pdo->prepare("
            UPDATE alg_accounts
            SET refresh_token = :refresh_token
            WHERE id = :id
            LIMIT 1
        ");
        $stmt->execute([
            ':refresh_token' => $newRefresh,
            ':id' => (int) $auth['id'],
        ]);
        $auth['refresh_token'] = $newRefresh;
    }

    return [
        'access_token' => $accessToken,
        'refresh_token' => (string) $auth['refresh_token'],
    ];
}

function resolveScopeFromParameter(array $param): ?string
{
    $scope = normalizeNullableString($param['scope'] ?? null);
    if ($scope !== null) {
        return $scope;
    }

    $describesProduct = (bool) ($param['options']['describesProduct'] ?? false);
    $requiredForProduct = (bool) ($param['requiredForProduct'] ?? false);

    if ($describesProduct || $requiredForProduct) {
        return 'product';
    }

    return 'offer';
}

function normalizeNullableString($value): ?string
{
    if ($value === null) {
        return null;
    }

    $value = trim((string) $value);
    return $value === '' ? null : $value;
}

function toTinyInt($value): int
{
    return $value ? 1 : 0;
}

function jsonOrNull($value): ?string
{
    if ($value === null) {
        return null;
    }

    return jsonOrThrow($value);
}

function jsonOrThrow($value): string
{
    $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    if ($json === false) {
        throw new RuntimeException('JSON encode failed: ' . json_last_error_msg());
    }
    return $json;
}