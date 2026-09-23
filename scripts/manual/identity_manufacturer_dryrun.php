<?php
declare(strict_types=1);
/**
 * identity_manufacturer_dryrun.php — READ-ONLY dry-run fallbacku MPN z OFICJALNYCH dokumentów producenta:
 *   products (eksport JSON) -> zestaw? -> producent (ManufacturerRegistry: etykieta dostawcy / token marki)
 *   -> oficjalne datasheety ze zweryfikowanych domen (PdfHttpFetcher + pdftotext z komórkami, pdfnorm-v2)
 *   -> IdentityCandidateExtractor (bez kandydatów-odwołań kompatybilności) -> IdentityBatchRunner.
 *
 * ZAPIS: żadnego. Bez bazy (wiersze z pliku = eksport SELECT kontem read-only), bez config.php, bez API Shopera,
 * bez publishera / decision writera. PDF_EXACT_FOUND = FAKT TEKSTOWY: pełny kod z nazwy produktu występuje jako
 * ograniczony ciąg (nie seria, nie akcesorium) w oficjalnym dokumencie producenta rozpoznanego dla produktu.
 * To NIE jest akceptacja (akceptacja = decyzja pod bramką).
 *
 * Uruchomienie:
 *   php scripts/manual/identity_manufacturer_dryrun.php --category=322024 ...        (PLAN: zero sieci)
 *   php scripts/manual/identity_manufacturer_dryrun.php --confirm-live --category=322024 --pdftotext=<exe>
 *       --products-rows-file=<json> --producers-map-file=<json> [--registry-file=<json>]
 *       [--limit=<1..600>] [--product-ids=<id,id>] [--save-text-dir=<katalog>]
 *   products-rows-file: `mysqlsh --result-format=json/array` z
 *       SELECT id, shoper_product_id, availability_status, allegro_category_id, raw_json FROM products ORDER BY id
 *   producers-map-file: mapa producer_id -> nazwa z fetchera producentów (logs/shoper_producers_map.json).
 *   registry-file: domyślnie lib/identity/data/manufacturer_sources.json = allowlista hostów; inny plik jest
 *       zgłaszany w nagłówku przebiegu (sha256), bo zmienia listę hostów, do których idą requesty.
 *   --save-text-dir: NIEUFNY tekst PDF — wskazuj katalog poza repo (scratchpad) albo .claude/reports/.
 *   --evidence-out: plik JSON z wierszami FOUND (produkt, kod, URL, sha256) — wejście identity_closure_queue.php.
 *
 * KLASY (każdy produkt kategorii, bez sieci): BUSINESS_DECISION_REQUIRED (zestaw), NO_MANUFACTURER (brak /
 * konflikt / niejednoznaczny producent), NOT_IN_REGISTRY, NO_OFFICIAL_DOCUMENT, BATCH (idzie do dry-run).
 * Próbka sieciowa: klasa BATCH, rosnąco po id, co k-ty do --limit (albo jawne --product-ids).
 * Host zatrzymany (429 / WAF / 403 / 3 błędy z rzędu) = przebieg niepełny, exit 3.
 * KODY WYJŚCIA: 0 OK / plan; 1 błąd; 2 argumenty / pliki; 3 przebieg niepełny.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

require_once __DIR__ . '/../../lib/identity/adapter/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/../../lib/identity/IdentityCandidateExtractor.php';
require_once __DIR__ . '/../../lib/identity/IdentityNameGuards.php';
require_once __DIR__ . '/../../lib/identity/evidence/IdentityBatchRunner.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdfEvidenceAcquirer.php';
require_once __DIR__ . '/../../lib/identity/evidence/ManufacturerRegistry.php';
require_once __DIR__ . '/../../lib/identity/evidence/OfficialManufacturerPdfSource.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdfHttpFetcher.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdftotextExtractor.php';

const IDENTITY_MFR_FLAGS = [
    'confirm-live' => false, 'category' => true, 'limit' => true, 'product-ids' => true, 'pdftotext' => true,
    'products-rows-file' => true, 'producers-map-file' => true, 'registry-file' => true, 'save-text-dir' => true,
    'evidence-out' => true,
];
const IDENTITY_MFR_MAX_FILE_BYTES = 16 * 1024 * 1024;
const IDENTITY_MFR_PRODUCT_COLUMNS = ['id', 'shoper_product_id', 'allegro_category_id', 'availability_status', 'raw_json'];

/** @return array<string, mixed> */
function identity_mfr_parse_args(array $argv): array
{
    $o = ['confirm_live' => false, 'category' => null, 'limit' => 50, 'product_ids' => null, 'pdftotext' => null,
        'products_rows_file' => null, 'producers_map_file' => null, 'registry_file' => null, 'save_text_dir' => null,
        'evidence_out' => null];
    $seen = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (!str_starts_with($arg, '--')) {
            throw new InvalidArgumentException("nieoczekiwany argument '{$arg}'");
        }
        $body = substr($arg, 2);
        $eq = strpos($body, '=');
        $name = $eq === false ? $body : substr($body, 0, $eq);
        $value = $eq === false ? null : substr($body, $eq + 1);
        if (!array_key_exists($name, IDENTITY_MFR_FLAGS)) {
            throw new InvalidArgumentException("nieznana flaga '--{$name}'");
        }
        if (isset($seen[$name])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$name}'");
        }
        $seen[$name] = true;
        if (IDENTITY_MFR_FLAGS[$name] && ($value === null || $value === '')) {
            throw new InvalidArgumentException("flaga '--{$name}' wymaga wartości");
        }
        if (!IDENTITY_MFR_FLAGS[$name] && $value !== null) {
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
                if (preg_match('/^\d{1,3}\z/', (string) $value) !== 1 || (int) $value < 1 || (int) $value > 600) {
                    throw new InvalidArgumentException('--limit musi być liczbą 1..600');
                }
                $o[$key] = (int) $value;
                break;
            case 'product-ids':
                if (preg_match('/^\d{1,10}(,\d{1,10}){0,599}\z/', (string) $value) !== 1) {
                    throw new InvalidArgumentException('--product-ids: lista products.id rozdzielona przecinkami');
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

    return $o;
}

/**
 * Plik JSON (limit rozmiaru, BOM tolerowany) -> zdekodowana wartość. Komunikaty bez ścieżek.
 */
function identity_mfr_read_json(string $path, string $flag): mixed
{
    if (!is_file($path) || !is_readable($path)) {
        throw new InvalidArgumentException("--{$flag}: plik nie istnieje albo nie jest czytelny");
    }
    $size = @filesize($path);
    if ($size === false || $size < 2 || $size > IDENTITY_MFR_MAX_FILE_BYTES) {
        throw new InvalidArgumentException("--{$flag}: rozmiar pliku poza zakresem");
    }
    $raw = @file_get_contents($path);
    if ($raw === false) {
        throw new InvalidArgumentException("--{$flag}: odczyt pliku nie powiódł się");
    }
    if (str_starts_with($raw, "\xEF\xBB\xBF")) {
        $raw = substr($raw, 3);
    }
    $v = json_decode($raw, true);
    if ($v === null) {
        throw new InvalidArgumentException("--{$flag}: niepoprawny JSON");
    }

    return $v;
}

/** @return array<int, array<string, mixed>> */
function identity_mfr_load_products(string $path): array
{
    $rows = identity_mfr_read_json($path, 'products-rows-file');
    if (!is_array($rows) || !array_is_list($rows) || $rows === []) {
        throw new InvalidArgumentException('--products-rows-file: oczekiwana niepusta tablica JSON wierszy');
    }
    foreach ($rows as $i => $r) {
        if (!is_array($r) || array_is_list($r)) {
            throw new InvalidArgumentException("--products-rows-file: wiersz [{$i}] nie jest obiektem");
        }
        foreach (IDENTITY_MFR_PRODUCT_COLUMNS as $c) {
            if (!array_key_exists($c, $r)) {
                throw new InvalidArgumentException("--products-rows-file: wiersz [{$i}] bez kolumny '{$c}'");
            }
        }
    }

    return $rows;
}

/** @return array<string, string> producer_id -> nazwa */
function identity_mfr_load_producers(string $path): array
{
    $v = identity_mfr_read_json($path, 'producers-map-file');
    $map = is_array($v) ? ($v['map'] ?? null) : null;
    if (!is_array($map) || $map === [] || array_is_list($map)) {
        throw new InvalidArgumentException("--producers-map-file: brak obiektu 'map'");
    }
    $out = [];
    foreach ($map as $id => $name) {
        if (is_array($name)) {
            $name = $name['name'] ?? null;
        }
        if (preg_match('/^\d{1,10}\z/', (string) $id) === 1 && is_string($name) && trim($name) !== '') {
            $out[(string) $id] = $name;
        }
    }

    return $out;
}

/**
 * Klasyfikacja jednego produktu bez sieci.
 *
 * @param array<string, mixed> $row
 * @param array<string, string> $producers
 * @return array{class: string, name: string, label: ?string, key: ?string, via: ?string, reason: ?string}
 */
function identity_mfr_classify(array $row, array $producers, ManufacturerRegistry $reg): array
{
    $raw = is_string($row['raw_json'] ?? null) ? json_decode($row['raw_json'], true) : ($row['raw_json'] ?? null);
    $name = is_array($raw) ? (string) ($raw['translations']['pl_PL']['name'] ?? '') : '';
    $pid = is_array($raw) ? (string) ($raw['producer_id'] ?? '') : '';
    $label = $producers[$pid] ?? null;
    $base = ['name' => $name, 'label' => $label, 'key' => null, 'via' => null, 'reason' => null];
    if (IdentityNameGuards::isKit($name)) {
        return ['class' => 'BUSINESS_DECISION_REQUIRED'] + $base;
    }
    $res = $reg->resolve($label, $name);
    if ($res['key'] === null) {
        return ['class' => $res['reason'] === 'NOT_IN_REGISTRY' ? 'NOT_IN_REGISTRY' : 'NO_MANUFACTURER', 'reason' => $res['reason']] + $base;
    }
    if ($reg->documents($res['key']) === []) {
        return ['class' => 'NO_OFFICIAL_DOCUMENT', 'key' => $res['key'], 'via' => $res['via']] + $base;
    }

    return ['class' => 'BATCH', 'key' => $res['key'], 'via' => $res['via']] + $base;
}

/**
 * @param array<string, mixed> $opts
 * @param array<int, array<string, mixed>> $products
 * @param array<string, string> $producers
 * @param callable(string): array<string, mixed> $fetch
 * @param callable(string): array{status: string, text: ?string, joined?: int} $extract
 */
function identity_mfr_run(array $opts, array $products, array $producers, ManufacturerRegistry $reg, callable $fetch, callable $extract,
    callable $out, callable $sleepMs, string $checkedAt): int
{
    $inCat = array_values(array_filter($products, static fn(array $p): bool => (string) $p['allegro_category_id'] === (string) $opts['category']));
    usort($inCat, static fn(array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
    $classes = [];
    $batch = [];
    $info = [];
    foreach ($inCat as $p) {
        $c = identity_mfr_classify($p, $producers, $reg);
        $info[(int) $p['id']] = $c;
        $classes[$c['class']] = ($classes[$c['class']] ?? 0) + 1;
        if ($c['class'] === 'BATCH') {
            $batch[] = ['manufacturer_key' => $c['key']] + $p; // klucz z resolve() wygrywa z kolumną pliku (review NB-6)
        }
    }
    ksort($classes);
    $line = 'classes category=' . $opts['category'] . ' products=' . count($inCat);
    foreach ($classes as $k => $v) {
        $line .= ' ' . $k . '=' . $v;
    }
    $out($line);

    if ($opts['product_ids'] !== null) {
        $ids = array_fill_keys($opts['product_ids'], true);
        $sample = array_values(array_filter($batch, static fn(array $p): bool => isset($ids[(int) $p['id']])));
        if (count($sample) !== count($opts['product_ids'])) {
            $out('WARN: --product-ids poza klasa BATCH albo nieznane=' . (count($opts['product_ids']) - count($sample)));
        }
    } elseif (count($batch) <= (int) $opts['limit']) {
        $sample = $batch;
    } else {
        $sample = [];
        $step = count($batch) / (int) $opts['limit'];
        for ($i = 0; $i < (int) $opts['limit']; $i++) {
            $sample[] = $batch[(int) floor($i * $step)];
        }
    }
    $out('sample products=' . count($sample) . ' (klasa BATCH=' . count($batch) . ')');
    if ($sample === []) {
        $out('STOP: pusta probka — nic do sprawdzenia w sieci');

        return 2;
    }

    $source = new OfficialManufacturerPdfSource($reg, $fetch, $extract, $sleepMs);
    $adapter = new JelonekShoperIdentityAdapter();
    $compatDropped = [];
    $candidatesOf = static function (array $product) use ($adapter, $info, &$compatDropped): array {
        $cands = IdentityCandidateExtractor::extract($adapter->identityInput($product)['identity_fields']);
        $name = $info[(int) $product['id']]['name'];
        // odwołania kompatybilności + końcówki kodów ze spacją (np. `D5.0-10` z `LX D5.0-10`) nie mogą być FOUND
        $drop = array_fill_keys(array_merge(IdentityNameGuards::compatReferenced($name, $cands),
            IdentityNameGuards::partialSpacedCodes($name, $cands)), true);
        if ($drop !== []) {
            $compatDropped[(int) $product['id']] = array_keys($drop);
        }

        return array_values(array_filter($cands, static fn(array $c): bool => !isset($drop[$c['candidate_key']]) || $c['candidate_source'] !== 'name_token'));
    };
    $run = IdentityBatchRunner::run($sample, $source, $candidatesOf, $checkedAt);

    $evidenceRows = [];
    $byId = [];
    foreach ($sample as $p) {
        $byId[(int) $p['id']] = $p;
    }
    foreach ($run['results'] as $res) {
        $pid = (int) $res['product_id'];
        $c = $info[$pid];
        $line = 'product id=' . $pid . ' outcome=' . $res['outcome'] . ' manufacturer=' . $c['key'] . ' via=' . $c['via']
            . ' proposed=' . $res['proposed_count'] . '/' . $res['candidate_count'] . ' found=' . $res['evidence_found']
            . ' refused=' . $res['evidence_refused'] . ' attempts=' . $res['document_attempts']
            . ' found_keys=' . ($res['found_keys'] === [] ? '-' : implode('|', $res['found_keys']))
            . (isset($compatDropped[$pid]) ? ' guard_dropped=' . implode('|', $compatDropped[$pid]) : '')
            . ($res['error'] !== null ? ' error=' . $res['error'] : '')
            . ' name=' . json_encode(mb_substr($c['name'], 0, 110), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $out($line);
        if ($res['outcome'] === IdentityBatchRunner::OUTCOME_PDF_EXACT_FOUND) {
            // provenance FOUND: dokumenty są w cache źródła — zero dodatkowych requestów
            foreach (PdfEvidenceAcquirer::acquire($byId[$pid], $candidatesOf($byId[$pid]), $source, $checkedAt) as $e) {
                if (($e['result'] ?? null) === 'FOUND' && ($e['polarity'] ?? null) === 'FOR') {
                    $evidenceRows[] = ['product_id' => $pid, 'shoper_product_id' => (int) $byId[$pid]['shoper_product_id'],
                        'manufacturer' => $c['key'], 'code' => $e['extracted_string'], 'candidate_key' => $e['candidate_ref']['candidate_key'],
                        'source_type' => $e['source_type'], 'source_url' => $e['source_url'], 'document_hash' => $e['document_hash'],
                        'tier' => $e['tier'], 'is_official_source' => $e['is_official_source'], 'extraction_method' => $e['extraction_method'],
                        'checked_at' => $checkedAt];
                    $out('  evidence code=' . $e['extracted_string'] . ' source=' . $e['source_url'] . ' sha256=' . $e['document_hash']
                        . ' type=' . $e['source_type'] . ' tier=' . $e['tier'] . ' official=' . $e['is_official_source']
                        . ' method=' . $e['extraction_method']);
                }
            }
        }
    }
    foreach ($source->log() as $e) {
        $out('doc host=' . $e['host'] . ' fetch=' . $e['fetch'] . ' http=' . ($e['http_code'] ?? 'null') . ' bytes=' . $e['size']
            . ' extract=' . ($e['extract'] ?? '-') . ' joined=' . $e['joined'] . ' text_bytes=' . $e['text_bytes']
            . ' sha256=' . ($e['sha256'] ?? '-') . ' url=' . $e['url']);
    }
    $line = 'summary';
    foreach ($run['summary'] as $k => $v) {
        $line .= ' ' . $k . '=' . $v;
    }
    $out($line . ' guard_dropped_products=' . count($compatDropped));
    if (($opts['evidence_out'] ?? null) !== null && $source->haltedHosts() !== []) {
        // przebieg ucięty (429/403/WAF): częściowe evidence nie może zasilić raportu zamknięcia jako pełne (review kodu NB7)
        $out('WARN: EVIDENCE_OUT_SKIPPED_HALTED');
    } elseif (($opts['evidence_out'] ?? null) !== null) {
        // jeden wiersz na (produkt, dokument, kandydat) FOUND — wejście raportu zamknięcia; bez treści PDF
        if (@file_put_contents((string) $opts['evidence_out'], json_encode($evidenceRows, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
            $out('WARN: EVIDENCE_OUT_FAILED');
        } else {
            $out('evidence_out rows=' . count($evidenceRows));
        }
    }
    if ($source->haltedHosts() !== []) {
        foreach ($source->haltedHosts() as $h => $why) {
            $out('HALTED host=' . $h . ' reason=' . $why);
        }

        return 3;
    }
    $out('DRY-RUN ZAKONCZONY. Zaden zapis do bazy ani API; zadna decyzja MPN nie zostala podjeta.');

    return 0;
}

if (defined('IDENTITY_MFR_DRYRUN_NO_MAIN')) {
    return;
}

$echo = static function (string $line): void {
    echo $line, "\n";
};
try {
    $opts = identity_mfr_parse_args($argv);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(2);
}
if (!$opts['confirm_live']) {
    $echo('MODE=PLAN (brak --confirm-live): zero sieci, zero bazy, zero config.php');
    $echo('plan: klasyfikacja produktow kategorii ' . $opts['category'] . ' -> GET oficjalnych datasheetow z hostow rejestru (throttle 2000 ms)'
        . ' -> pdftotext (+komorki) -> batch dry-run (limit=' . $opts['limit'] . ')');
    exit(0);
}
if ($opts['products_rows_file'] === null || $opts['producers_map_file'] === null || $opts['pdftotext'] === null) {
    fwrite(STDERR, "STOP: tryb LIVE wymaga --products-rows-file, --producers-map-file i --pdftotext\n");
    exit(2);
}
try {
    $products = identity_mfr_load_products($opts['products_rows_file']);
    $producers = identity_mfr_load_producers($opts['producers_map_file']);
    $regData = identity_mfr_read_json($opts['registry_file'] ?? (__DIR__ . '/../../lib/identity/data/manufacturer_sources.json'), 'registry-file');
    $reg = ManufacturerRegistry::fromArray(is_array($regData) ? $regData : []);
    $extractor = new PdftotextExtractor($opts['pdftotext'], 60, 5_000_000, true);
} catch (InvalidArgumentException $e) {
    echo 'STOP: ' . $e->getMessage() . "\n";
    exit(2);
}
$regPath = $opts['registry_file'] ?? (__DIR__ . '/../../lib/identity/data/manufacturer_sources.json');
echo 'registry=' . ($opts['registry_file'] === null ? 'default' : 'CUSTOM') . ' sha256=' . hash_file('sha256', $regPath)
    . ' hosts=' . implode(',', $reg->allHosts()) . "\n";
foreach ($reg->rejected() as $rj) {
    echo 'WARN: rejestr odrzucil ' . $rj['reason'] . ' manufacturer=' . $rj['manufacturer'] . "\n";
}
$saveDir = $opts['save_text_dir'];
if ($saveDir !== null && !is_dir($saveDir)) {
    echo "STOP: --save-text-dir nie jest katalogiem\n";
    exit(2);
}
$saveFailed = 0;
try {
    $fetcher = new PdfHttpFetcher($reg->allHosts(), 25 * 1024 * 1024, 10, 90);
    $extract = static function (string $bytes) use ($extractor, $saveDir, &$saveFailed): array {
        $x = $extractor->extract($bytes);
        if ($saveDir !== null && is_string($x['text'])) {
            $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $x['text']);
            if (@file_put_contents($saveDir . DIRECTORY_SEPARATOR . hash('sha256', $bytes) . '.txt', $clean) === false) {
                $saveFailed++;
            }
        }

        return $x;
    };
    $code = identity_mfr_run($opts, $products, $producers, $reg, [$fetcher, 'fetch'], $extract, $echo, static function (int $ms): void {
        usleep($ms * 1000);
    }, date('Y-m-d H:i:s'));
    if ($saveFailed > 0) {
        echo "WARN: SAVE_TEXT_FAILED count={$saveFailed}\n";
    }
} catch (Throwable $e) {
    echo 'ERROR: ' . get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    $code = 1;
}
exit($code);
