<?php
declare(strict_types=1);
/**
 * identity_files_probe.php — READ-ONLY probe pokrycia PDF-ów przypiętych do produktów w Shoperze
 * (zasób REST product-files). Odpowiada na pytanie: ile produktów ma >= 1 PDF w Shoperze.
 * Cienki orkiestrator: cała logika w lib/identity/evidence/ShoperProductFilesDiscovery.php.
 *
 * Uruchomienie:
 *   php83 scripts/manual/identity_files_probe.php                                  (PLAN: zero config / DB / sieci)
 *   php83 scripts/manual/identity_files_probe.php --confirm-live [--category=<allegro_category_id>]
 *                                                 [--max-pages=<1..200>] [--list]
 *                                                 [--products-rows-file=<json> --raw-rows-file=<json>]
 *
 * --confirm-live = jawna zgoda operatora na requesty GET do API Shopera (bramka 8 CLAUDE.md: żądanie
 * wychodzące). Bez niej skrypt NIE czyta config.php, NIE łączy się z bazą i NIE wysyła żadnego requestu.
 *
 * ZAPIS: żadnego. Baza wyłącznie SELECT (products, src_shoper_products), API wyłącznie GET listy plików.
 * WIERSZE Z PLIKÓW (sesja AI): HARD RULE CLAUDE.md zabrania sesji AI łączenia się z bazą kontem aplikacyjnym
 * z config.php. Z parą --products-rows-file / --raw-rows-file skrypt NIE łączy się z bazą, tylko czyta
 * tablice JSON w formacie `mysqlsh --result-format=json/array` z tych samych SELECT-ów co
 * identity_files_probe_load_rows (wykonanych kontem read-only). config.php nadal daje wyłącznie shoper.*.
 * Zawartość plików NIE jest pobierana. Brak CronLock / sys_sync_runs / sys_logs — to nie jest job.
 * AUTH/HTTP: ta sama architektura co fetchery cron/shoper_fetch_*.php — config.php['shoper'] (base_url,
 * client_id, token, timeout_sec), lib/HttpClient.php, nagłówki Bearer + X-Client-Id, przerwa 1.5 s między
 * stronami (jak sweepy images/stocks), 429 = stop bez ponawiania.
 *
 * WYJŚCIE: agregaty (key=value) dla zakresu `all` (wszystkie wiersze products) i opcjonalnie `category`;
 * --list dodaje wiersze produkt -> plik (products.id, shoper_product_id, file_id, klasa, name).
 * BEZ SEKRETÓW: nigdy token, client_id, base_url (host), surowa odpowiedź ani nagłówki. Błąd = kod
 * (np. HTTP_NOT_200, SHAPE_INVALID) + http_code + strona; wyjątki nie-domenowe = klasa + plik:linia.
 *
 * KODY WYJŚCIA: 0 OK / plan; 1 błąd; 2 argumenty albo brak konfiguracji; 3 wynik nierozstrzygnięty
 * (fail-closed na stronie / kształcie / paginacji — liczby NIE są raportowane).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

require_once __DIR__ . '/../../lib/identity/evidence/ShoperProductFilesDiscovery.php';

const IDENTITY_FILES_PROBE_EXIT_OK = 0;
const IDENTITY_FILES_PROBE_EXIT_ERROR = 1;
const IDENTITY_FILES_PROBE_EXIT_ARGS = 2;
const IDENTITY_FILES_PROBE_EXIT_INCONCLUSIVE = 3;

const IDENTITY_FILES_PROBE_DEFAULT_MAX_PAGES = 40;
const IDENTITY_FILES_PROBE_MAX_PAGES_CEILING = 200;
const IDENTITY_FILES_PROBE_THROTTLE_MS = 1500;

/** Flagi: nazwa => wymaga wartości (true) / boolean (false). */
const IDENTITY_FILES_PROBE_FLAGS = [
    'confirm-live' => false, 'category' => true, 'max-pages' => true, 'list' => false,
    'products-rows-file' => true, 'raw-rows-file' => true,
];

/** Górny limit rozmiaru pliku wierszy (eksport RAW 2026-09-22 ~6 MB; json_decode mieści się w domyślnym memory_limit). */
const IDENTITY_FILES_PROBE_ROWS_FILE_MAX_BYTES = 16 * 1024 * 1024;

/**
 * Czysty parser argumentów — fail-closed (nieznana / zduplikowana flaga, zła wartość).
 *
 * @param array<int, string> $argv pełne argv (argv[0] = skrypt)
 * @return array{confirm_live: bool, category: ?string, max_pages: int, list: bool,
 *               products_rows_file: ?string, raw_rows_file: ?string}
 */
function identity_files_probe_parse_args(array $argv): array
{
    $opts = ['confirm_live' => false, 'category' => null, 'max_pages' => IDENTITY_FILES_PROBE_DEFAULT_MAX_PAGES, 'list' => false,
        'products_rows_file' => null, 'raw_rows_file' => null];
    $seen = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!str_starts_with($arg, '--')) {
            throw new InvalidArgumentException("nieoczekiwany argument '{$arg}'");
        }
        $body = substr($arg, 2);
        $eq = strpos($body, '=');
        $name = $eq === false ? $body : substr($body, 0, $eq);
        $value = $eq === false ? null : substr($body, $eq + 1);
        if (!array_key_exists($name, IDENTITY_FILES_PROBE_FLAGS)) {
            throw new InvalidArgumentException("nieznana flaga '--{$name}'");
        }
        if (isset($seen[$name])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$name}'");
        }
        $seen[$name] = true;
        $needsValue = IDENTITY_FILES_PROBE_FLAGS[$name];
        if ($needsValue && ($value === null || $value === '')) {
            throw new InvalidArgumentException("flaga '--{$name}' wymaga wartości");
        }
        if (!$needsValue && $value !== null) {
            throw new InvalidArgumentException("flaga '--{$name}' nie przyjmuje wartości");
        }
        if ($name === 'category') {
            if (preg_match('/^\d{1,12}\z/', (string) $value) !== 1) {
                throw new InvalidArgumentException('--category musi być liczbowym allegro_category_id');
            }
            $opts['category'] = (string) $value;
        } elseif ($name === 'max-pages') {
            if (preg_match('/^\d{1,3}\z/', (string) $value) !== 1 || (int) $value < 1 || (int) $value > IDENTITY_FILES_PROBE_MAX_PAGES_CEILING) {
                throw new InvalidArgumentException('--max-pages musi być liczbą 1..' . IDENTITY_FILES_PROBE_MAX_PAGES_CEILING);
            }
            $opts['max_pages'] = (int) $value;
        } elseif ($name === 'products-rows-file' || $name === 'raw-rows-file') {
            $opts[str_replace('-', '_', $name)] = (string) $value;
        } else {
            $opts[str_replace('-', '_', $name)] = true;
        }
    }
    if (($opts['products_rows_file'] === null) !== ($opts['raw_rows_file'] === null)) {
        throw new InvalidArgumentException('--products-rows-file i --raw-rows-file podaje się razem albo wcale');
    }

    return $opts;
}

/** Plan bez config / DB / sieci (domyślny tryb). */
function identity_files_probe_print_plan(array $opts, callable $out): void
{
    $out('MODE=PLAN (brak --confirm-live): zero config.php, zero bazy, zero requestow');
    $out('plan: GET ' . ShoperProductFilesDiscovery::ENDPOINT_PATH . '?limit=' . ShoperProductFilesDiscovery::PAGE_LIMIT
        . '&page=1..pages (max_pages=' . $opts['max_pages'] . ', przerwa ' . IDENTITY_FILES_PROBE_THROTTLE_MS . ' ms)');
    $out($opts['products_rows_file'] !== null
        ? 'plan: wiersze z plikow JSON (products, src_shoper_products) — BEZ polaczenia z baza'
        : 'plan: SELECT products (id, shoper_product_id, allegro_category_id), src_shoper_products (product_id, data_json)');
    $out('plan: zakresy: all' . ($opts['category'] !== null ? ', category=' . $opts['category'] : ''));
    $out('Aby wykonac: dodaj --confirm-live (bramka 8: zadanie wychodzace do API Shopera).');
}

/**
 * Odczyt wejść z bazy — WYŁĄCZNIE SELECT.
 *
 * @return array{raw: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>}
 */
function identity_files_probe_load_rows(PDO $pdo): array
{
    $raw = $pdo->query('SELECT product_id, data_json FROM src_shoper_products ORDER BY product_id')->fetchAll(PDO::FETCH_ASSOC);
    $products = $pdo->query('SELECT id, shoper_product_id, allegro_category_id FROM products ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);

    return ['raw' => $raw, 'products' => $products];
}

/**
 * Wiersze z pary plików JSON (eksport SELECT-ów identity_files_probe_load_rows kontem read-only) — ten sam
 * kształt co identity_files_probe_load_rows. Fail-closed na pliku / JSON / kształcie; komunikaty bez wartości
 * i bez ścieżek (nazwa flagi + indeks wiersza).
 *
 * @return array{raw: array<int, array<string, mixed>>, products: array<int, array<string, mixed>>}
 */
function identity_files_probe_load_rows_files(string $productsFile, string $rawFile): array
{
    $read = static function (string $path, string $flag, array $requiredKeys): array {
        if (!is_file($path) || !is_readable($path)) {
            throw new InvalidArgumentException("--{$flag}: plik nie istnieje albo nie jest czytelny");
        }
        $size = @filesize($path); // @: ostrzeżenie PHP niosłoby ścieżkę; błąd -> wyjątek bez ścieżki
        if ($size === false || $size < 2 || $size > IDENTITY_FILES_PROBE_ROWS_FILE_MAX_BYTES) {
            throw new InvalidArgumentException("--{$flag}: rozmiar pliku poza zakresem 2.." . IDENTITY_FILES_PROBE_ROWS_FILE_MAX_BYTES . ' B');
        }
        $raw = @file_get_contents($path);
        if ($raw === false) {
            throw new InvalidArgumentException("--{$flag}: odczyt pliku nie powiódł się");
        }
        if (str_starts_with($raw, "\xEF\xBB\xBF")) {
            $raw = substr($raw, 3); // BOM (Out-File w Windows PowerShell 5.1)
        }
        $rows = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($rows) || !array_is_list($rows) || $rows === []) {
            throw new InvalidArgumentException("--{$flag}: oczekiwana niepusta tablica JSON wierszy");
        }
        foreach ($rows as $i => $row) {
            if (!is_array($row) || array_is_list($row)) {
                throw new InvalidArgumentException("--{$flag}: wiersz [{$i}] nie jest obiektem");
            }
            foreach ($requiredKeys as $k) {
                if (!array_key_exists($k, $row)) {
                    throw new InvalidArgumentException("--{$flag}: wiersz [{$i}] bez kolumny '{$k}'");
                }
            }
        }

        return $rows;
    };

    return [
        'raw' => $read($rawFile, 'raw-rows-file', ['product_id', 'data_json']),
        'products' => $read($productsFile, 'products-rows-file', ['id', 'shoper_product_id', 'allegro_category_id']),
    ];
}

/**
 * Jedyne miejsce budowy requestu do API: zawsze GET, bez body, nagłówki auth jak w fetcherach
 * (cron/shoper_fetch_product_images.php). $request ma sygnaturę HttpClient::request.
 *
 * @param callable(string, string, array<int, string>, ?string, int): array<string, mixed> $request
 * @return callable(string): array<string, mixed>
 */
function identity_files_probe_http_get(callable $request, string $token, string $clientId, int $timeout): callable
{
    return static function (string $url) use ($request, $token, $clientId, $timeout): array {
        return $request('GET', $url, [
            'Authorization: Bearer ' . $token,
            'X-Client-Id: ' . $clientId,
            'Accept: application/json',
        ], null, $timeout);
    };
}

/** Wyjątek -> bezpieczny tekst: domenowy z komunikatem (nazwy pól/ID), reszta klasa + plik:linia. */
function identity_files_probe_safe_exception(Throwable $e): string
{
    if ($e instanceof ShoperProductFilesShapeException || $e instanceof InvalidArgumentException) {
        return get_class($e) . ': ' . $e->getMessage();
    }

    return get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine();
}

/**
 * Orkiestrator trybu LIVE (testowalny: HTTP, sleep i wiersze bazy wstrzykiwane).
 *
 * @param array<string, mixed>                  $opts
 * @param callable(string): array<string,mixed> $httpGet
 * @param array{raw: array, products: array}   $rows
 * @param callable(int): void                   $sleepMs
 */
function identity_files_probe_run(array $opts, callable $httpGet, string $baseUrl, array $rows, callable $out, callable $sleepMs): int
{
    // Mapa RAW przed pierwszym requestem: niespójne RAW = STOP bez ruchu sieciowego.
    $translationMap = ShoperProductFilesDiscovery::translationMap($rows['raw']);

    $allIds = [];
    $categoryIds = [];
    foreach ($rows['products'] as $p) {
        $sid = (int) ($p['shoper_product_id'] ?? 0);
        if ($sid < 1) {
            continue;
        }
        $allIds[] = $sid;
        if ($opts['category'] !== null && (string) ($p['allegro_category_id'] ?? '') === $opts['category']) {
            $categoryIds[] = $sid;
        }
    }
    $rawIds = array_fill_keys(array_values(array_unique($translationMap)), true);

    $r = ShoperProductFilesDiscovery::fetchAll($httpGet, $baseUrl, (int) $opts['max_pages'], $sleepMs, IDENTITY_FILES_PROBE_THROTTLE_MS);
    $out('fetch_status=' . $r['status'] . ' pages=' . ($r['pages'] ?? 'null') . ' pages_fetched=' . $r['pages_fetched']
        . ' count_reported=' . ($r['count_reported'] ?? 'null'));
    if ($r['status'] !== 'OK') {
        $out('STOP: wynik nierozstrzygniety (fail-closed) fail_page=' . ($r['fail_page'] ?? 'null') . ' http_code=' . ($r['http_code'] ?? 'null')
            . ($r['detail'] !== null ? ' detail=' . $r['detail'] : ''));
        $out('Liczby pokrycia NIE sa raportowane.');

        return IDENTITY_FILES_PROBE_EXIT_INCONCLUSIVE;
    }

    $att = ShoperProductFilesDiscovery::attribute($r['files'], $translationMap);
    $inProducts = array_fill_keys($allIds, true);
    $mappedOutsideProducts = 0;
    foreach ($att['by_product'] as $sid => $files) {
        if (!isset($inProducts[$sid])) {
            $mappedOutsideProducts += count($files);
        }
    }
    $out('files_listed=' . count($r['files']) . ' files_unmapped_translation=' . count($att['unmapped'])
        . ' files_on_shoper_products_absent_in_products=' . $mappedOutsideProducts);

    $scopes = ['all' => $allIds];
    if ($opts['category'] !== null) {
        $scopes['category=' . $opts['category']] = $categoryIds;
    }
    foreach ($scopes as $label => $ids) {
        $withoutRaw = count(array_filter(array_unique($ids), static fn(int $sid): bool => !isset($rawIds[$sid])));
        $s = ShoperProductFilesDiscovery::summarize($att['by_product'], $ids);
        $line = 'scope=' . $label . ' products_without_raw_translation=' . $withoutRaw;
        foreach ($s as $k => $v) {
            $line .= ' ' . $k . '=' . $v;
        }
        $out($line);
    }

    if ($opts['list']) {
        $productIdByShoper = [];
        foreach ($rows['products'] as $p) {
            $productIdByShoper[(int) ($p['shoper_product_id'] ?? 0)] = (int) ($p['id'] ?? 0);
        }
        foreach ($att['by_product'] as $sid => $files) {
            foreach ($files as $f) {
                $out('file product_id=' . ($productIdByShoper[$sid] ?? 'null') . ' shoper_product_id=' . $sid . ' file_id=' . $f['file_id']
                    . ' class=' . $f['pdf_class'] . ' active=' . ($f['active'] ?? 'null') . ' type=' . ($f['type'] ?? 'null')
                    . ' name=' . json_encode($f['name'] ?? $f['file_name'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
            }
        }
    }
    $out('PROBE ZAKONCZONY. Zaden zapis do bazy ani API nie zostal wykonany; zawartosc plikow nie byla pobierana.');

    return IDENTITY_FILES_PROBE_EXIT_OK;
}

// Plik dołączony przez test: udostępnij funkcje, nie uruchamiaj main.
if (defined('IDENTITY_FILES_PROBE_NO_MAIN')) {
    return;
}

$echo = static function (string $line): void {
    echo $line, "\n";
};

try {
    $opts = identity_files_probe_parse_args($argv);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(IDENTITY_FILES_PROBE_EXIT_ARGS);
}
if (!$opts['confirm_live']) {
    identity_files_probe_print_plan($opts, $echo);
    exit(IDENTITY_FILES_PROBE_EXIT_OK);
}

// scripts/manual/ leży dwa poziomy pod rootem aplikacji (docs/06 poz. 13).
$config = require __DIR__ . '/../../config.php';
$c = $config['shoper'] ?? [];
$baseUrl = (string) ($c['base_url'] ?? '');
$clientId = (string) ($c['client_id'] ?? '');
$token = (string) ($c['token'] ?? '');
$timeout = (int) ($c['timeout_sec'] ?? 30);
if ($timeout <= 0) {
    $timeout = 30;
}
foreach (['base_url' => $baseUrl, 'client_id' => $clientId, 'token' => $token] as $key => $val) {
    if ($val === '') {
        echo "STOP: brak shoper.{$key} w config.php\n";
        exit(IDENTITY_FILES_PROBE_EXIT_ARGS);
    }
}
// Tryb plików: poświadczenia bazy nie zostają w pamięci procesu (HARD RULE — sesja AI nie używa konta aplikacyjnego).
$rowsFromFiles = $opts['products_rows_file'] !== null;
$dbConfig = $rowsFromFiles ? null : ($config['db'] ?? []);
unset($config, $c);

require_once __DIR__ . '/../../lib/HttpClient.php';
try {
    if ($rowsFromFiles) {
        $rows = identity_files_probe_load_rows_files($opts['products_rows_file'], (string) $opts['raw_rows_file']);
        $echo('rows_source=files products_rows=' . count($rows['products']) . ' raw_rows=' . count($rows['raw']));
    } else {
        require_once __DIR__ . '/../../lib/Db.php';
        $pdo = (new Db($dbConfig))->pdo();
        $rows = identity_files_probe_load_rows($pdo);
    }
} catch (InvalidArgumentException $e) {
    echo 'STOP: ' . $e->getMessage() . "\n";
    exit(IDENTITY_FILES_PROBE_EXIT_ARGS);
} catch (Throwable $e) {
    echo 'ERROR: odczyt ' . ($rowsFromFiles ? 'plikow wierszy' : 'z bazy') . ' nie powiodl sie ('
        . get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine() . ")\n";
    exit(IDENTITY_FILES_PROBE_EXIT_ERROR);
}

$http = new HttpClient();
$httpGet = identity_files_probe_http_get([$http, 'request'], $token, $clientId, $timeout);

try {
    $exitCode = identity_files_probe_run($opts, $httpGet, $baseUrl, $rows, $echo, static function (int $ms): void {
        usleep($ms * 1000);
    });
} catch (Throwable $e) {
    echo 'ERROR: ' . identity_files_probe_safe_exception($e) . "\n";
    $exitCode = IDENTITY_FILES_PROBE_EXIT_ERROR;
}
exit($exitCode);
