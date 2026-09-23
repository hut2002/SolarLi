<?php
declare(strict_types=1);

// --- Bramka CLI ---------------------------------------------------------
// Katalog aplikacji bywa osiągalny po HTTP: wywołanie z przeglądarki uruchomiłoby zapis do bazy i requesty
// wychodzące. Bramka stoi PRZED jakimkolwiek odczytem konfiguracji. Nie przesuwać niżej.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

/**
 * identity_mpn_run.php — production runner workflow tożsamości / MPN (bez AI, bez AutoAccept).
 *
 *   php82 cron/identity_mpn_run.php                                   DRY-RUN (domyślnie): zero zapisu do bazy, bez blokady
 *   php82 cron/identity_mpn_run.php --apply [--limit=100]             zapis przez istniejące writery (bramka §8 przy
 *                                                                     uruchomieniu przez sesję/operatora)
 *   php82 cron/identity_mpn_run.php --maintenance=reverify --product-ids=<id,id> [--apply]
 *                                                                     JAWNY tryb maintenance (REVERIFY/CHANGED) — NIGDY weekly
 *   --profile=jelonek_pv (domyślny i jedyny dziś profil; zakres: Allegro 322024)
 *
 * Weekly: scripts/cron/identity_mpn_weekly_apply.sh (--apply --limit=100 --profile=jelonek_pv) — WYŁĄCZNIE produkty NEW.
 *
 * KONFIGURACJA (config['identity']): pdftotext_bin (ścieżka binarki), storefront_host (kotwica hosta sklepu dostawcy
 * dla załączników PDF — podana przez operatora; host z RAW musi być identyczny). Brak = STOP (exit 2), bez pracy.
 * Z config['shoper'] wyłącznie base_url / client_id / token / timeout_sec (listing product-files, GET).
 * Mapa producentów: logs/shoper_producers_map.json (odczyt pod flock LOCK_SH; zapisuje ją shoper_fetch_producers).
 *
 * KODY WYJŚCIA: 0 OK / LOCKED; 1 błąd; 2 argumenty / konfiguracja; 3 przebieg niepełny (retry przejściowe); 7 nie-CLI.
 * Wyjście bez sekretów: bez tokenu, client_id, base_url API, poświadczeń bazy i treści PDF.
 */

require_once __DIR__ . '/../lib/identity/runner/IdentityMpnRunner.php';
require_once __DIR__ . '/../lib/identity/adapter/JelonekPvIdentityProfile.php';
require_once __DIR__ . '/../lib/identity/evidence/ManufacturerRegistry.php';
require_once __DIR__ . '/../lib/identity/evidence/OfficialManufacturerPdfSource.php';
require_once __DIR__ . '/../lib/identity/evidence/PdfHttpFetcher.php';
require_once __DIR__ . '/../lib/identity/evidence/PdftotextExtractor.php';

const IDENTITY_MPN_EXIT_ARGS = 2;
const IDENTITY_MPN_PROFILES = [JelonekPvIdentityProfile::PROFILE_ID];
const IDENTITY_MPN_MAP_MAX_BYTES = 4 * 1024 * 1024;
const IDENTITY_MPN_REGISTRY_FILE = __DIR__ . '/../lib/identity/data/manufacturer_sources.json';
/** wait_timeout sesji runnera (s) — zapas ponad najgorszą fazę sieciową jednego produktu. */
const IDENTITY_MPN_SESSION_WAIT_TIMEOUT = 7200;

/**
 * @param array<int, string> $argv
 * @return array{apply: bool, limit: int, profile: string, maintenance: ?string, product_ids: ?array<int, int>}
 */
function identity_mpn_parse_args(array $argv): array
{
    $o = ['apply' => false, 'limit' => IdentityMpnRunner::DEFAULT_LIMIT, 'profile' => JelonekPvIdentityProfile::PROFILE_ID,
        'maintenance' => null, 'product_ids' => null];
    $seen = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--([a-z-]+)(=(.*))?\z/s', $arg, $m) !== 1) {
            throw new InvalidArgumentException("nieoczekiwany argument '{$arg}'");
        }
        $name = $m[1];
        $value = isset($m[2]) && $m[2] !== '' ? $m[3] : null;
        if (isset($seen[$name])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$name}'");
        }
        $seen[$name] = true;
        switch ($name) {
            case 'apply':
                if ($value !== null) {
                    throw new InvalidArgumentException("flaga '--apply' nie przyjmuje wartości");
                }
                $o['apply'] = true;
                break;
            case 'limit':
                if ($value === null || preg_match('/^\d{1,4}\z/', $value) !== 1 || (int) $value < 1 || (int) $value > IdentityMpnRunner::MAX_LIMIT) {
                    throw new InvalidArgumentException('--limit musi być liczbą 1..' . IdentityMpnRunner::MAX_LIMIT);
                }
                $o['limit'] = (int) $value;
                break;
            case 'profile':
                if ($value === null || !in_array($value, IDENTITY_MPN_PROFILES, true)) {
                    throw new InvalidArgumentException('--profile: dozwolone ' . implode('|', IDENTITY_MPN_PROFILES));
                }
                $o['profile'] = $value;
                break;
            case 'maintenance':
                if ($value !== IdentityMpnRunner::MAINTENANCE_REVERIFY) {
                    throw new InvalidArgumentException('--maintenance: dozwolone wyłącznie ' . IdentityMpnRunner::MAINTENANCE_REVERIFY);
                }
                $o['maintenance'] = $value;
                break;
            case 'product-ids':
                if ($value === null || preg_match('/^\d{1,10}(,\d{1,10}){0,99}\z/', $value) !== 1) {
                    throw new InvalidArgumentException('--product-ids: lista products.id rozdzielona przecinkami (max 100)');
                }
                $o['product_ids'] = array_values(array_unique(array_map('intval', explode(',', $value))));
                break;
            default:
                throw new InvalidArgumentException("nieznana flaga '--{$name}'");
        }
    }
    if (($o['maintenance'] === null) !== ($o['product_ids'] === null)) {
        throw new InvalidArgumentException('--maintenance=reverify wymaga --product-ids (i odwrotnie)');
    }

    return $o;
}

/**
 * Mapa producentów dostawcy pod blokadą współdzieloną (shoper_fetch_producers pisze ją z LOCK_EX) — fail-closed.
 *
 * @return array<string, string>
 */
function identity_mpn_load_producers(string $path): array
{
    $fh = @fopen($path, 'rb');
    if ($fh === false) {
        throw new RuntimeException('PRODUCERS_MAP_UNREADABLE');
    }
    try {
        if (!flock($fh, LOCK_SH)) {
            throw new RuntimeException('PRODUCERS_MAP_LOCK_FAILED');
        }
        $raw = stream_get_contents($fh, IDENTITY_MPN_MAP_MAX_BYTES + 1);
        flock($fh, LOCK_UN);
    } finally {
        fclose($fh);
    }
    if (!is_string($raw) || $raw === '' || strlen($raw) > IDENTITY_MPN_MAP_MAX_BYTES) {
        throw new RuntimeException('PRODUCERS_MAP_SIZE');
    }
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        $raw = substr($raw, 3);
    }

    return JelonekPvIdentityProfile::producersFromMap(json_decode($raw, true));
}

if (defined('IDENTITY_MPN_RUN_NO_MAIN')) {
    return;
}

$logFile = __DIR__ . '/../logs/identity_mpn_run.log';
$out = static function (string $line) use ($logFile): void {
    echo $line, "\n";
    @file_put_contents($logFile, '[' . date('Y-m-d H:i:s') . '] ' . $line . "\n", FILE_APPEND | LOCK_EX);
};

try {
    $opts = identity_mpn_parse_args($argv);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(IDENTITY_MPN_EXIT_ARGS);
}

$config = require __DIR__ . '/../config.php';
$idc = is_array($config['identity'] ?? null) ? $config['identity'] : [];
$sc = is_array($config['shoper'] ?? null) ? $config['shoper'] : [];
$dbConfig = $config['db'] ?? [];
unset($config);
$pdftotextBin = (string) ($idc['pdftotext_bin'] ?? '');
$storefrontHost = strtolower((string) ($idc['storefront_host'] ?? ''));
$apiBase = (string) ($sc['base_url'] ?? '');
$clientId = (string) ($sc['client_id'] ?? '');
$token = (string) ($sc['token'] ?? '');
$apiTimeout = max(1, (int) ($sc['timeout_sec'] ?? 30));
unset($sc, $idc);
if ($pdftotextBin === '' || !is_file($pdftotextBin)) {
    $out('STOP: identity.pdftotext_bin nie wskazuje pliku — konfiguracja niekompletna');
    exit(IDENTITY_MPN_EXIT_ARGS);
}
if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/', $storefrontHost) !== 1) {
    $out('STOP: identity.storefront_host nie jest pełną nazwą DNS — konfiguracja niekompletna');
    exit(IDENTITY_MPN_EXIT_ARGS);
}
foreach (['base_url' => $apiBase, 'client_id' => $clientId, 'token' => $token] as $k => $v) {
    if ($v === '') {
        $out("STOP: brak shoper.{$k} — konfiguracja niekompletna");
        exit(IDENTITY_MPN_EXIT_ARGS);
    }
}

require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/CronLock.php';
require_once __DIR__ . '/../lib/HttpClient.php';

$exitCode = 1;
try {
    $pdo = (new Db($dbConfig))->pdo();
    unset($dbConfig);
    // Faza sieciowa jednego produktu (do 5 PDF dostawcy + datasheety producenta, timeouty 60-90 s + pdftotext 60 s) może
    // przekroczyć serwerowe wait_timeout (LIVE: 600 s) między dwoma zapisami — połączenie (i GET_LOCK) by przepadło.
    // Zmienna SESYJNA, bez uprawnień globalnych; runner i tak przerywa paczkę przy utracie połączenia (review db B+C, R1).
    $pdo->exec('SET SESSION wait_timeout = ' . IDENTITY_MPN_SESSION_WAIT_TIMEOUT);
    $lock = new CronLock($pdo);
    $logger = new Logger($pdo);

    $regRaw = @file_get_contents(IDENTITY_MPN_REGISTRY_FILE);
    if (!is_string($regRaw) || $regRaw === '') {
        throw new RuntimeException('MANUFACTURER_REGISTRY_UNREADABLE'); // bez ścieżki absolutnej w wyjściu
    }
    $regData = json_decode($regRaw, true);
    $registry = ManufacturerRegistry::fromArray(is_array($regData) ? $regData : []);
    $producers = identity_mpn_load_producers(__DIR__ . '/../logs/shoper_producers_map.json');
    $extractor = new PdftotextExtractor($pdftotextBin, 60, 5_000_000, true);
    $extract = [$extractor, 'extract'];
    $sleep = static function (int $ms): void {
        usleep($ms * 1000);
    };
    $mfrFetcher = new PdfHttpFetcher($registry->allHosts(), 25 * 1024 * 1024, 10, 90);
    $manufacturerSource = new OfficialManufacturerPdfSource($registry, [$mfrFetcher, 'fetch'], $extract, $sleep);

    $http = new HttpClient();
    $apiGet = static function (string $url) use ($http, $token, $clientId, $apiTimeout): array {
        return $http->request('GET', $url, ['Authorization: Bearer ' . $token, 'X-Client-Id: ' . $clientId, 'Accept: application/json'], null, $apiTimeout);
    };
    $rawRowsLoader = static function (array $shoperIds) use ($pdo): array {
        if ($shoperIds === []) {
            return [];
        }
        $in = implode(', ', array_fill(0, count($shoperIds), '?'));
        $stmt = $pdo->prepare("SELECT product_id, data_json FROM src_shoper_products WHERE product_id IN ({$in}) ORDER BY product_id");
        $stmt->execute(array_values($shoperIds));

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    };
    $attFetcher = new PdfHttpFetcher([$storefrontHost]);
    $attachments = JelonekPvIdentityProfile::attachmentSourceFactory($rawRowsLoader, $apiGet, $apiBase, $storefrontHost,
        [$attFetcher, 'fetch'], $extract, $sleep);
    $profile = new JelonekPvIdentityProfile($registry, $producers, $manufacturerSource, $attachments);

    $runner = new IdentityMpnRunner(
        $pdo,
        $profile,
        static fn(): bool => $lock->acquire(IdentityMpnRunner::LOCK_NAME, 0),
        static fn(): string => date('Y-m-d H:i:s'),
        $out,
        static function (string $level, string $message, array $meta) use ($logger): void {
            $logger->{$level}('identity_mpn_run', $message, $meta);
        }
    );
    $result = $runner->run($opts);
    $exitCode = $result['exit_code'];
    $lock->release();
} catch (Throwable $e) {
    $out('ERROR: ' . IdentityMpnRunner::safeException($e));
    $exitCode = 1;
}
exit($exitCode);
