<?php
declare(strict_types=1);
/**
 * identity_pdf_dryrun.php — READ-ONLY dry-run ścieżki PDF-FIRST na realnych produktach:
 *   Shoper product-files (GET) -> pliki przypięte do produktu -> pobranie PDF (GET, publiczny storefront)
 *   -> pdftotext -> IdentityCandidateExtractor -> PdfEvidenceAcquirer -> IdentityBatchRunner (outcome).
 *
 * ZAPIS: żadnego. Nie łączy się z bazą (wiersze z plików JSON = eksport SELECT kontem read-only, jak
 * identity_files_probe.php), nie woła publishera ani decision writera, nie akceptuje MPN. Outcome
 * PDF_EXACT_FOUND to FAKT TEKSTOWY (kandydat występuje w PDF), nie decyzja — patrz IdentityBatchRunner.
 *
 * Uruchomienie:
 *   php scripts/manual/identity_pdf_dryrun.php --category=322024 ...                       (PLAN: zero sieci / config)
 *   php scripts/manual/identity_pdf_dryrun.php --confirm-live --category=322024 --pdftotext=<exe>
 *       --storefront-host=<host> --products-rows-file=<json> --raw-rows-file=<json> [--limit=<1..100>]
 *       [--product-ids=<id,id>] [--max-pages=<1..200>] [--save-text-dir=<katalog>]
 *   --storefront-host: host sklepu podany JAWNIE przez operatora (kotwica zaufania); host wyprowadzony
 *       z permalinków RAW musi być z nim identyczny, inaczej STOP (dane dostawcy same nie wyznaczają allowlisty).
 *   --save-text-dir: zapisuje NIEUFNY tekst z PDF (znaki sterujące usunięte) — wskazuj katalog poza repo
 *       (scratchpad sesji) albo .claude/reports/ (gitignored); nazwa pliku = sha256 PDF + .txt.
 *   products-rows-file: `mysqlsh --result-format=json/array` z
 *       SELECT id, shoper_product_id, availability_status, allegro_category_id, raw_json FROM products ORDER BY id
 *   raw-rows-file: jak w identity_files_probe.php (SELECT product_id, data_json FROM src_shoper_products ...).
 *
 * Próbka: produkty kategorii z >= 1 aktywnym PDF w Shoperze, rosnąco po products.id, równomiernie
 * rozłożone (co k-ty) do --limit; albo jawnie --product-ids.
 * Sieć: Shoper API (GET product-files, auth z config.php shoper.*) + storefront z permalinków RAW
 * (jeden host, https) przez PdfHttpFetcher (allowlista = ten host, bez redirectów, limit 20 MB, SSRF).
 * 429 / strona WAF = STOP całego przebiegu (wynik częściowy oznaczony HALTED, exit 3).
 * Wyjście bez sekretów: bez tokenu, client_id, base_url API, hosta sklepu, treści PDF (tekst tylko do --save-text-dir).
 *
 * KODY WYJŚCIA: 0 OK / plan; 1 błąd; 2 argumenty / konfiguracja; 3 przebieg niepełny (discovery fail-closed
 * albo HALTED).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

define('IDENTITY_FILES_PROBE_NO_MAIN', true);
require_once __DIR__ . '/identity_files_probe.php';
require_once __DIR__ . '/../../lib/identity/adapter/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/../../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../../lib/identity/evidence/IdentityBatchRunner.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdfHttpFetcher.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdftotextExtractor.php';
require_once __DIR__ . '/../../lib/identity/evidence/ShoperAttachmentPdfSource.php';

const IDENTITY_PDF_DRYRUN_FLAGS = [
    'confirm-live' => false, 'category' => true, 'limit' => true, 'product-ids' => true, 'max-pages' => true,
    'pdftotext' => true, 'products-rows-file' => true, 'raw-rows-file' => true, 'save-text-dir' => true,
    'storefront-host' => true,
];

/** Kolumny wierszy products wymagane przez adapter (loader probe sprawdza tylko trzy pierwsze). */
const IDENTITY_PDF_DRYRUN_PRODUCT_COLUMNS = ['id', 'shoper_product_id', 'allegro_category_id', 'availability_status', 'raw_json'];

/**
 * @param array<int, string> $argv
 * @return array<string, mixed>
 */
function identity_pdf_dryrun_parse_args(array $argv): array
{
    $o = ['confirm_live' => false, 'category' => null, 'limit' => 10, 'product_ids' => null, 'max_pages' => 10,
        'pdftotext' => null, 'products_rows_file' => null, 'raw_rows_file' => null, 'save_text_dir' => null, 'storefront_host' => null];
    $seen = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!str_starts_with($arg, '--')) {
            throw new InvalidArgumentException("nieoczekiwany argument '{$arg}'");
        }
        $body = substr($arg, 2);
        $eq = strpos($body, '=');
        $name = $eq === false ? $body : substr($body, 0, $eq);
        $value = $eq === false ? null : substr($body, $eq + 1);
        if (!array_key_exists($name, IDENTITY_PDF_DRYRUN_FLAGS)) {
            throw new InvalidArgumentException("nieznana flaga '--{$name}'");
        }
        if (isset($seen[$name])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$name}'");
        }
        $seen[$name] = true;
        if (IDENTITY_PDF_DRYRUN_FLAGS[$name] && ($value === null || $value === '')) {
            throw new InvalidArgumentException("flaga '--{$name}' wymaga wartości");
        }
        if (!IDENTITY_PDF_DRYRUN_FLAGS[$name] && $value !== null) {
            throw new InvalidArgumentException("flaga '--{$name}' nie przyjmuje wartości");
        }
        $key = str_replace('-', '_', $name);
        switch ($name) {
            case 'confirm-live':
                $o[$key] = true;
                break;
            case 'category':
                if (preg_match('/^\d{1,12}\z/', (string) $value) !== 1) {
                    throw new InvalidArgumentException('--category musi być liczbowym allegro_category_id');
                }
                $o[$key] = (string) $value;
                break;
            case 'limit':
                if (preg_match('/^\d{1,3}\z/', (string) $value) !== 1 || (int) $value < 1 || (int) $value > 100) {
                    throw new InvalidArgumentException('--limit musi być liczbą 1..100');
                }
                $o[$key] = (int) $value;
                break;
            case 'max-pages':
                if (preg_match('/^\d{1,3}\z/', (string) $value) !== 1 || (int) $value < 1 || (int) $value > 200) {
                    throw new InvalidArgumentException('--max-pages musi być liczbą 1..200');
                }
                $o[$key] = (int) $value;
                break;
            case 'storefront-host':
                if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+\z/', (string) $value) !== 1) {
                    throw new InvalidArgumentException('--storefront-host musi być pełną nazwą DNS (lowercase, bez schematu i ścieżki)');
                }
                $o[$key] = (string) $value;
                break;
            case 'product-ids':
                if (preg_match('/^\d{1,10}(,\d{1,10}){0,99}\z/', (string) $value) !== 1) {
                    throw new InvalidArgumentException('--product-ids: lista products.id rozdzielona przecinkami (max 100)');
                }
                $o[$key] = array_values(array_unique(array_map('intval', explode(',', (string) $value))));
                break;
            default:
                $o[$key] = (string) $value;
        }
    }
    if ($o['category'] === null) {
        throw new InvalidArgumentException('--category jest wymagane');
    }
    if (($o['products_rows_file'] === null) !== ($o['raw_rows_file'] === null)) {
        throw new InvalidArgumentException('--products-rows-file i --raw-rows-file podaje się razem albo wcale');
    }

    return $o;
}

/**
 * Host storefrontu z permalinków RAW: dokładnie jeden host, https — inaczej STOP (bez zgadywania).
 *
 * @param array<int, array<string, mixed>> $rawRows
 */
function identity_pdf_dryrun_storefront(array $rawRows): string
{
    $hosts = [];
    foreach ($rawRows as $row) {
        $d = is_string($row['data_json'] ?? null) ? json_decode($row['data_json'], true) : ($row['data_json'] ?? null);
        foreach (is_array($d['translations'] ?? null) ? $d['translations'] : [] as $tr) {
            $p = is_array($tr) ? ($tr['permalink'] ?? null) : null;
            if (!is_string($p)) {
                continue;
            }
            $u = parse_url($p);
            if (!is_array($u) || ($u['scheme'] ?? '') !== 'https' || !isset($u['host'])) {
                throw new InvalidArgumentException('permalink RAW nie jest adresem https');
            }
            $hosts[strtolower($u['host'])] = true;
        }
    }
    if (count($hosts) !== 1) {
        throw new InvalidArgumentException('permalinki RAW wskazują ' . count($hosts) . ' hostów (oczekiwany dokładnie 1)');
    }

    return 'https://' . array_key_first($hosts);
}

/**
 * Deterministyczna próbka: produkty kategorii z >= 1 aktywnym PDF, rosnąco po id, co k-ty do $limit.
 *
 * @param array<int, array<string, mixed>> $products
 * @param array<int, array<int, array<string, mixed>>> $byProduct
 * @param array<int, int>|null $ids
 * @return array<int, array<string, mixed>>
 */
function identity_pdf_dryrun_sample(array $products, array $byProduct, string $category, int $limit, ?array $ids): array
{
    $eligible = [];
    foreach ($products as $p) {
        if ((string) ($p['allegro_category_id'] ?? '') !== $category) {
            continue;
        }
        if ($ids !== null) {
            if (in_array((int) $p['id'], $ids, true)) {
                $eligible[] = $p;
            }
            continue;
        }
        $sid = (int) ($p['shoper_product_id'] ?? 0);
        foreach ($byProduct[$sid] ?? [] as $f) {
            if ($f['pdf_class'] === 'PDF' && $f['active'] === 1) {
                $eligible[] = $p;
                break;
            }
        }
    }
    usort($eligible, static fn(array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
    if ($ids !== null || count($eligible) <= $limit) {
        return $eligible;
    }
    $out = [];
    $step = count($eligible) / $limit;
    for ($i = 0; $i < $limit; $i++) {
        $out[] = $eligible[(int) floor($i * $step)];
    }

    return $out;
}

/**
 * Przebieg na wstrzykniętych zależnościach (testowalny bez sieci).
 *
 * @param array<string, mixed> $opts
 * @param array{raw: array, products: array} $rows
 * @param callable(string): array<string, mixed> $apiGet   GET listy product-files (auth w środku)
 * @param callable(string): array<string, mixed> $fetchPdf PdfHttpFetcher::fetch
 * @param callable(string): array{status: string, text: ?string} $extract
 */
function identity_pdf_dryrun_run(array $opts, array $rows, callable $apiGet, string $apiBase, callable $fetchPdf, callable $extract,
    callable $out, callable $sleepMs, string $checkedAt): int
{
    // Kolumny adaptera i kotwica hosta sprawdzane PRZED jakimkolwiek requestem (inaczej: GET do API, potem N x ERROR).
    foreach ($rows['products'] as $i => $p) {
        foreach (IDENTITY_PDF_DRYRUN_PRODUCT_COLUMNS as $col) {
            if (!array_key_exists($col, $p)) {
                $out("STOP: wiersz products [{$i}] bez kolumny '{$col}' (eksport: SELECT " . implode(', ', IDENTITY_PDF_DRYRUN_PRODUCT_COLUMNS) . ' FROM products)');

                return 2;
            }
        }
    }
    $translationMap = ShoperProductFilesDiscovery::translationMap($rows['raw']);
    $storefront = identity_pdf_dryrun_storefront($rows['raw']);
    if (parse_url($storefront, PHP_URL_HOST) !== ($opts['storefront_host'] ?? null)) {
        $out('STOP: host z permalinkow RAW rozny od --storefront-host (albo brak flagi) — pobieranie PDF nie startuje');

        return 2;
    }
    $r = ShoperProductFilesDiscovery::fetchAll($apiGet, $apiBase, (int) $opts['max_pages'], $sleepMs, IDENTITY_FILES_PROBE_THROTTLE_MS);
    $out('discovery fetch_status=' . $r['status'] . ' pages_fetched=' . $r['pages_fetched'] . ' count_reported=' . ($r['count_reported'] ?? 'null'));
    if ($r['status'] !== 'OK') {
        $out('STOP: discovery nierozstrzygniete (fail-closed) — dry-run nie startuje');

        return 3;
    }
    $att = ShoperProductFilesDiscovery::attribute($r['files'], $translationMap);
    $sample = identity_pdf_dryrun_sample($rows['products'], $att['by_product'], (string) $opts['category'], (int) $opts['limit'], $opts['product_ids']);
    $out('sample products=' . count($sample) . ' category=' . $opts['category'] . ' storefront=zgodny_z_kotwica');
    if ($opts['product_ids'] !== null && count($sample) !== count($opts['product_ids'])) {
        $out('WARN: --product-ids pominiete=' . (count($opts['product_ids']) - count($sample)) . ' (spoza kategorii albo nieznane)');
    }
    if ($sample === []) {
        $out('STOP: pusta probka — nic do sprawdzenia');

        return 2;
    }

    $source = new ShoperAttachmentPdfSource($att['by_product'], $storefront, $fetchPdf, $extract, $sleepMs);
    $adapter = new JelonekShoperIdentityAdapter();
    $candidatesOf = static function (array $product) use ($adapter): array {
        return IdentityCandidateExtractor::extract($adapter->identityInput($product)['identity_fields']);
    };
    $run = IdentityBatchRunner::run($sample, $source, $candidatesOf, $checkedAt);

    $nameOf = [];
    foreach ($sample as $p) {
        $raw = is_string($p['raw_json'] ?? null) ? json_decode($p['raw_json'], true) : ($p['raw_json'] ?? null);
        $n = is_array($raw) ? ($raw['translations']['pl_PL']['name'] ?? null) : null;
        $nameOf[(int) $p['id']] = is_string($n) ? mb_substr(preg_replace('/\s+/u', ' ', $n) ?? '', 0, 120) : null;
    }
    $logBy = [];
    foreach ($source->log() as $e) {
        $logBy[$e['product_id']][] = $e;
    }
    foreach ($run['results'] as $res) {
        $out('product id=' . $res['product_id'] . ' shoper=' . $res['shoper_product_id'] . ' outcome=' . $res['outcome']
            . ' proposed=' . $res['proposed_count'] . '/' . $res['candidate_count'] . ' found=' . $res['evidence_found']
            . ' refused=' . $res['evidence_refused'] . ' attempts=' . $res['document_attempts']
            . ' found_keys=' . ($res['found_keys'] === [] ? '-' : implode('|', $res['found_keys']))
            . ($res['error'] !== null ? ' error=' . $res['error'] : '')
            . ' name=' . json_encode($nameOf[$res['product_id']] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        foreach ($logBy[$res['product_id']] ?? [] as $e) {
            $out('  doc file_id=' . $e['file_id'] . ' file_name=' . json_encode($e['file_name'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                . ' fetch=' . $e['fetch'] . ' http=' . ($e['http_code'] ?? 'null') . ' bytes=' . $e['size']
                . ' extract=' . ($e['extract'] ?? '-') . ' text_bytes=' . $e['text_bytes'] . ' sha256=' . ($e['sha256'] ?? '-'));
        }
    }
    $docs = ['total' => 0, 'fetched_ok' => 0, 'with_text' => 0, 'empty_text' => 0, 'failed' => 0];
    foreach ($source->log() as $e) {
        $docs['total']++;
        if ($e['fetch'] === 'OK') {
            $docs['fetched_ok']++;
            if ($e['text_bytes'] > 0) {
                $docs['with_text']++;
            } else {
                $docs['empty_text']++;
            }
        } else {
            $docs['failed']++;
        }
    }
    $line = 'summary';
    foreach ($run['summary'] as $k => $v) {
        $line .= ' ' . $k . '=' . $v;
    }
    foreach ($docs as $k => $v) {
        $line .= ' docs_' . $k . '=' . $v;
    }
    $out($line);
    if ($source->halted() !== null) {
        $out('HALTED: ' . $source->halted() . ' — wynik niepelny, kolejne requesty wstrzymane');

        return 3;
    }
    $out('DRY-RUN ZAKONCZONY. Zaden zapis do bazy ani API; zadna decyzja MPN nie zostala podjeta.');

    return 0;
}

if (defined('IDENTITY_PDF_DRYRUN_NO_MAIN')) {
    return;
}

$echo = static function (string $line): void {
    echo $line, "\n";
};
try {
    $opts = identity_pdf_dryrun_parse_args($argv);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(2);
}
if (!$opts['confirm_live']) {
    $echo('MODE=PLAN (brak --confirm-live): zero config.php, zero sieci');
    $echo('plan: GET product-files (max_pages=' . $opts['max_pages'] . ') -> probka kategorii ' . $opts['category']
        . ' (limit=' . $opts['limit'] . ') -> GET PDF ze storefrontu (throttle 1500 ms) -> pdftotext -> batch dry-run');
    exit(0);
}
if ($opts['products_rows_file'] === null || $opts['pdftotext'] === null || $opts['storefront_host'] === null) {
    fwrite(STDERR, "STOP: tryb LIVE wymaga --products-rows-file, --raw-rows-file, --pdftotext i --storefront-host\n");
    exit(2);
}
try {
    $rows = identity_files_probe_load_rows_files($opts['products_rows_file'], (string) $opts['raw_rows_file']);
    $extractor = new PdftotextExtractor($opts['pdftotext']);
} catch (InvalidArgumentException $e) {
    echo 'STOP: ' . $e->getMessage() . "\n";
    exit(2);
}
$saveDir = $opts['save_text_dir'];
if ($saveDir !== null && !is_dir($saveDir)) {
    echo "STOP: --save-text-dir nie jest katalogiem\n";
    exit(2);
}

$config = require __DIR__ . '/../../config.php';
$c = $config['shoper'] ?? [];
$apiBase = (string) ($c['base_url'] ?? '');
$clientId = (string) ($c['client_id'] ?? '');
$token = (string) ($c['token'] ?? '');
$timeout = max(1, (int) ($c['timeout_sec'] ?? 30));
unset($config, $c); // tylko shoper.* — poświadczenia bazy nie zostają w pamięci (HARD RULE)
foreach (['base_url' => $apiBase, 'client_id' => $clientId, 'token' => $token] as $key => $val) {
    if ($val === '') {
        echo "STOP: brak shoper.{$key} w config.php\n";
        exit(2);
    }
}

require_once __DIR__ . '/../../lib/HttpClient.php';
$http = new HttpClient();
$apiGet = identity_files_probe_http_get([$http, 'request'], $token, $clientId, $timeout);
$sleep = static function (int $ms): void {
    usleep($ms * 1000);
};
$saveFailed = 0;
try {
    // allowlista = WYŁĄCZNIE kotwica operatora; run() i tak odmówi, gdy RAW wskazuje inny host
    $fetcher = new PdfHttpFetcher([(string) $opts['storefront_host']]);
    $extract = static function (string $bytes) use ($extractor, $saveDir, &$saveFailed): array {
        $x = $extractor->extract($bytes);
        if ($saveDir !== null && is_string($x['text'])) {
            // tekst nieufny: bez znaków sterujących (poza \t \n \r); błąd zapisu bez ścieżki w wyjściu
            $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $x['text']);
            if (@file_put_contents($saveDir . DIRECTORY_SEPARATOR . hash('sha256', $bytes) . '.txt', $clean) === false) {
                $saveFailed++;
            }
        }

        return $x;
    };
    $code = identity_pdf_dryrun_run($opts, $rows, $apiGet, $apiBase, [$fetcher, 'fetch'], $extract, $echo, $sleep, date('Y-m-d H:i:s'));
    if ($saveFailed > 0) {
        echo "WARN: SAVE_TEXT_FAILED count={$saveFailed}\n";
    }
} catch (Throwable $e) {
    echo 'ERROR: ' . identity_files_probe_safe_exception($e) . "\n";
    $code = 1;
}
exit($code);
