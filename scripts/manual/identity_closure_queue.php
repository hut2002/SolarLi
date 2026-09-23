<?php
declare(strict_types=1);
/**
 * identity_closure_queue.php — raport ZAMKNIĘCIA kategorii: każdy produkt dostaje dokładnie jedną klasę
 * (IdentityClosureClassifier) i jedną sugerowaną akcję operatora. Wynik = kolejka decyzji operatora (CSV + JSON).
 *
 * OFFLINE i READ-ONLY: zero sieci, zero bazy, zero config.php. Wejścia to pliki:
 *   --products-rows-file  eksport `mysqlsh --result-format=json/array` (jak identity_manufacturer_dryrun.php)
 *   --producers-map-file  mapa producer_id -> nazwa (logs/shoper_producers_map.json)
 *   --evidence-file       wynik `identity_manufacturer_dryrun.php --evidence-out` (wiersze FOUND z oficjalnych
 *                         dokumentów); produkt z wierszem = VERIFIED_MANUFACTURER_MPN
 *   [--registry-file]     domyślnie lib/identity/data/manufacturer_sources.json
 *   --out-dir             katalog wyjścia (wskazuj poza repo albo .claude/reports/): closure_<kat>.csv / .json
 *
 * NIE nadaje kodów, NIE ustawia NO_MPN, NIE akceptuje MPN — tylko klasyfikuje i proponuje akcję.
 * KODY WYJŚCIA: 0 OK / plan; 2 argumenty / pliki; 1 błąd.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

define('IDENTITY_MFR_DRYRUN_NO_MAIN', true);
require_once __DIR__ . '/identity_manufacturer_dryrun.php';
require_once __DIR__ . '/../../lib/identity/adapter/IdentityClosureClassifier.php';
require_once __DIR__ . '/../../lib/identity/adapter/JelonekPvIdentityProfile.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdfCodeMatcher.php';

const IDENTITY_CLOSURE_FLAGS = ['category' => true, 'products-rows-file' => true, 'producers-map-file' => true,
    'evidence-file' => true, 'registry-file' => true, 'out-dir' => true];

/** @return array<string, ?string> */
function identity_closure_parse_args(array $argv): array
{
    $o = ['category' => null, 'products_rows_file' => null, 'producers_map_file' => null, 'evidence_file' => null,
        'registry_file' => null, 'out_dir' => null];
    $seen = [];
    foreach (array_slice($argv, 1) as $arg) {
        if (preg_match('/^--([a-z-]+)=(.+)\z/s', $arg, $m) !== 1 || !array_key_exists($m[1], IDENTITY_CLOSURE_FLAGS)) {
            throw new InvalidArgumentException("nieznany albo niepełny argument '{$arg}'");
        }
        if (isset($seen[$m[1]])) {
            throw new InvalidArgumentException("zduplikowana flaga '--{$m[1]}'");
        }
        $seen[$m[1]] = true;
        $o[str_replace('-', '_', $m[1])] = $m[2];
    }
    if ($o['category'] === null || preg_match('/^\d{1,12}\z/', $o['category']) !== 1) {
        throw new InvalidArgumentException('--category (liczbowe allegro_category_id) jest wymagane');
    }

    return $o;
}

/**
 * Reguły dostawcy (etykiety dystrybutorów, tokeny specyfikacji, marki spoza mapy, prefiksy linii) żyją WYŁĄCZNIE
 * w JelonekPvIdentityProfile (run B+C: jedno źródło reguł produkcyjnych). Funkcje niżej to cienkie delegacje
 * zachowujące interfejs tego raportu offline.
 */
const IDENTITY_CLOSURE_SPEC_TOKEN = JelonekPvIdentityProfile::SPEC_TOKEN;

/**
 * @param array<string, string> $producers
 * @return array<int, string>
 */
function identity_closure_brand_words(array $producers): array
{
    return JelonekPvIdentityProfile::brandWords($producers);
}

function identity_closure_is_distributor(?string $label): bool
{
    return JelonekPvIdentityProfile::isDistributor($label);
}

function identity_closure_supplier_line(string $name): bool
{
    return JelonekPvIdentityProfile::supplierLine($name);
}

/** @param array<int, string> $brandWords */
function identity_closure_brand_hit(string $name, array $brandWords): bool
{
    return JelonekPvIdentityProfile::brandHit($name, $brandWords);
}

/**
 * @param array<int, array<string, mixed>> $cands
 * @return array<int, string>
 */
function identity_closure_codes(string $name, array $cands): array
{
    return JelonekPvIdentityProfile::codes($name, $cands);
}

/**
 * @param array<int, array<string, mixed>> $cands
 * @return array<int, string>
 */
function identity_closure_bindable_keys(string $name, array $cands): array
{
    return JelonekPvIdentityProfile::bindableKeys($name, $cands);
}

/** @param array<int, array<string, mixed>> $cands */
function identity_closure_supplier_sku(array $cands): ?string
{
    return JelonekPvIdentityProfile::supplierSku($cands);
}

/**
 * @param array<int, array<string, mixed>> $products
 * @param array<string, string>            $producers
 * @param array<int, array<string, mixed>> $evidence  wiersze --evidence-out
 * @return array{rows: array<int, array<string, mixed>>, counts: array<string, int>, actions: array<string, int>,
 *                no_producer_groups: array<string, array<string, int>>}  grupa A-F produktu bez producenta -> klasa -> liczba
 */
function identity_closure_run(string $category, array $products, array $producers, ManufacturerRegistry $reg, array $evidence): array
{
    $byProduct = [];
    foreach ($evidence as $e) {
        $pid = (int) ($e['product_id'] ?? 0);
        // tylko kompletne wiersze z OFICJALNEGO źródła tier A; inne (ręcznie edytowane, niepełne) nie dają VERIFIED
        $ok = is_string($e['code'] ?? null) && $e['code'] !== '' && is_string($e['source_url'] ?? null)
            && is_string($e['document_hash'] ?? null) && (int) ($e['is_official_source'] ?? 0) === 1 && ($e['tier'] ?? null) === 'A';
        if ($pid > 0 && $ok) {
            $byProduct[$pid][] = $e;
        }
    }
    $brandWords = identity_closure_brand_words($producers);
    $adapter = new JelonekShoperIdentityAdapter();
    $rows = [];
    $counts = array_fill_keys(IdentityClosureClassifier::CLASSES, 0);
    $actions = [];
    $groups = [];
    $inCat = array_values(array_filter($products, static fn(array $p): bool => (string) $p['allegro_category_id'] === $category));
    usort($inCat, static fn(array $a, array $b): int => (int) $a['id'] <=> (int) $b['id']);
    foreach ($inCat as $p) {
        $c = identity_mfr_classify($p, $producers, $reg);
        $cands = IdentityCandidateExtractor::extract($adapter->identityInput($p)['identity_fields']);
        $codes = identity_closure_codes($c['name'], $cands);
        // evidence wiąże się z BIEŻĄCYM kandydatem (po strażnikach): wiersz z innego przebiegu / starszych reguł
        // (np. `SE-F5` z „SE-F5 Pro-C" sprzed strażnika wariantu) nie daje VERIFIED (review kodu NB1)
        $bindable = identity_closure_bindable_keys($c['name'], $cands);
        $ev = null;
        foreach ($byProduct[(int) $p['id']] ?? [] as $e) {
            if (in_array((string) ($e['candidate_key'] ?? ''), $bindable, true)) {
                $ev = $e;
                break;
            }
        }
        $in = [
            'name' => $c['name'], 'label' => $c['label'], 'mfr_class' => $c['class'], 'manufacturer_key' => $c['key'],
            'verified_code' => $ev !== null ? (string) $ev['code'] : null, 'candidate_codes' => $codes,
            'brand_hit' => identity_closure_brand_hit($c['name'], $brandWords), 'distributor_label' => identity_closure_is_distributor($c['label']),
            'supplier_line' => identity_closure_supplier_line($c['name']),
        ];
        $r = IdentityClosureClassifier::classify($in);
        $group = IdentityClosureClassifier::noProducerGroup($in);
        $counts[$r['class']]++;
        if ($r['action'] !== null) {
            $actions[$r['action']] = ($actions[$r['action']] ?? 0) + 1;
        }
        if ($group !== null) {
            $groups[$group][$r['class']] = ($groups[$group][$r['class']] ?? 0) + 1;
        }
        $rows[] = [
            'product_id' => (int) $p['id'], 'shoper_product_id' => (int) $p['shoper_product_id'], 'product_name' => $c['name'],
            'supplier_producer_label' => $c['label'], 'manufacturer' => $c['key'] !== null ? $reg->canonicalName($c['key']) : null,
            'manufacturer_resolution' => $c['key'] !== null ? $c['via'] : ($c['reason'] ?? $c['class']),
            'classification' => $r['class'], 'suggested_operator_action' => $r['action'], 'reason' => $r['reason'],
            'candidate_codes' => $codes, 'supplier_sku' => identity_closure_supplier_sku($cands), 'verified_code' => $ev['code'] ?? null,
            'evidence_source' => $ev !== null ? $ev['source_url'] . ' sha256=' . $ev['document_hash'] : null,
            'no_producer_group' => $group,
        ];
    }
    ksort($actions);
    ksort($groups);

    return ['rows' => $rows, 'counts' => $counts, 'actions' => $actions, 'no_producer_groups' => $groups];
}

if (defined('IDENTITY_CLOSURE_NO_MAIN')) {
    return;
}

try {
    $o = identity_closure_parse_args($argv);
    foreach (['products_rows_file', 'producers_map_file', 'evidence_file', 'out_dir'] as $req) {
        if ($o[$req] === null) {
            throw new InvalidArgumentException('--' . str_replace('_', '-', $req) . ' jest wymagane');
        }
    }
    if (!is_dir((string) $o['out_dir'])) {
        throw new InvalidArgumentException('--out-dir nie jest katalogiem');
    }
    $products = identity_mfr_load_products((string) $o['products_rows_file']);
    $producers = identity_mfr_load_producers((string) $o['producers_map_file']);
    $evidence = identity_mfr_read_json((string) $o['evidence_file'], 'evidence-file');
    if (!is_array($evidence) || !array_is_list($evidence)) {
        throw new InvalidArgumentException('--evidence-file: oczekiwana tablica JSON');
    }
    $regData = identity_mfr_read_json($o['registry_file'] ?? (__DIR__ . '/../../lib/identity/data/manufacturer_sources.json'), 'registry-file');
    $reg = ManufacturerRegistry::fromArray(is_array($regData) ? $regData : []);
} catch (InvalidArgumentException $e) {
    fwrite(STDERR, 'STOP: ' . $e->getMessage() . "\n");
    exit(2);
}
$res = identity_closure_run((string) $o['category'], $products, $producers, $reg, $evidence);
$base = rtrim((string) $o['out_dir'], '/\\') . DIRECTORY_SEPARATOR . 'closure_' . $o['category'];
$fh = @fopen($base . '.csv', 'wb');
if ($fh === false) {
    echo "ERROR: zapis CSV nie powiodl sie\n";
    exit(1);
}
fwrite($fh, "\xEF\xBB\xBF");
fputcsv($fh, array_keys($res['rows'][0] ?? ['product_id' => null]), ';');
foreach ($res['rows'] as $row) {
    $row['candidate_codes'] = implode('|', $row['candidate_codes']);
    fputcsv($fh, $row, ';');
}
fclose($fh);
if (@file_put_contents($base . '.json', json_encode($res, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)) === false) {
    echo "ERROR: zapis JSON nie powiodl sie\n";
    exit(1);
}
$total = array_sum($res['counts']);
$line = 'closure category=' . $o['category'] . ' products=' . count($res['rows']);
foreach ($res['counts'] as $k => $v) {
    $line .= ' ' . $k . '=' . $v;
}
echo $line, ' SUM=', $total, "\n";
$line = 'actions';
foreach ($res['actions'] as $k => $v) {
    $line .= ' ' . $k . '=' . $v;
}
echo $line, "\n";
$line = 'no_producer_groups total=' . array_sum(array_map('array_sum', $res['no_producer_groups']));
foreach ($res['no_producer_groups'] as $g => $byClass) {
    $line .= ' ' . $g . '=' . array_sum($byClass);
}
echo $line, "\n", 'out=closure_' . $o['category'] . '.csv/.json', "\n";
exit($total === count($res['rows']) ? 0 : 1);
