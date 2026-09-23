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
require_once __DIR__ . '/../../lib/identity/IdentityClosureClassifier.php';
require_once __DIR__ . '/../../lib/identity/evidence/PdfCodeMatcher.php';

const IDENTITY_CLOSURE_FLAGS = ['category' => true, 'products-rows-file' => true, 'producers-map-file' => true,
    'evidence-file' => true, 'registry-file' => true, 'out-dir' => true];

/** Nazwy dostawcy, które nie są marką urządzenia (słownik marek je pomija). */
const IDENTITY_CLOSURE_NOT_BRANDS = ['sklep jelonek-dystrybutor', 'db invest energy'];

/**
 * Tokeny SPECYFIKACJI, nie kody katalogowe (heurystyka kolejki, wyprowadzona z nazw LIVE 322024): wymiar klucz=wartość
 * (`L=50MM`, `H-40MM`), liczba z jednostką (`6MM2`, `2MPPT`, `15STOPNI`, `3-FAZOWY`), wymiary (`40X40X3-`, `L59X59X3`,
 * `C140X70X3`, `40CMX40CM`), stopień ochrony (`IP65`), chemia (`LIFEPO4`), normy kabli (`H1Z2Z2`, `H1Z2Z2-K`, `H07V-K`).
 * Forma z myślnikiem wymaga >= 2 cyfr, a normy kabli są wymienione wprost — kody `T-1`, `B-4`, `H5G`, `H3PRO` zostają
 * kodami (review kodu NB2).
 */
const IDENTITY_CLOSURE_SPEC_TOKEN = '/^([LHTWDB]\s?=\s?\d.*|[LHTWDB]\s?-\s?\d{2,}([.,\/]\d+)*(MM|CM|M)?|\d+([.,\/]\d+)?-?(MM2?|CM|M|KG|KWH|KWP|KW|WP|W|V|A|AH|MPPT|STOPNI|FAZOWY|FAZ|WARSTW|LAYERS|MB|SZT)|[A-Z]?\d+(MM|CM)?(X\d+([.,]\d+)?(MM|CM)?)+-?|IP\d{2}|LIFEP[O0]4|H07[A-Z]{1,3}-[KRU]|H1Z2Z2(-K)?)\z/u';

/**
 * Marki widoczne w nazwach 322024 BEZ etykiety producenta w mapie dostawcy (obserwacja LIVE 2026-09-23) — tylko
 * po to, by produkt marki nie trafił do NO_MPN_CANDIDATE / UNKNOWN; nie weryfikuje producenta ani domeny.
 */
const IDENTITY_CLOSURE_EXTRA_BRANDS = ['kstar', 'stäubli', 'staubli', 'tongwei', 'gcl', 'qn-solar', 'ecobss', 'chisage', 'hanover',
    'sunova', 'thurnova', 'ampere', 'anglo', 'ulica', 'solaredge', 'elpar'];

/** Prefiksy linii montażowych dostawcy w nazwie (pierwszy token, także po `NOWY - ` i w `[...]`; LIVE 322024). */
const IDENTITY_CLOSURE_SUPPLIER_LINE_PREFIXES = ['EMS', 'AERO', 'KG', 'KG-DPH', 'KG-DPV', 'KG_JPV', 'PROD', 'BG', 'CARPORT'];

/** Słowa zbyt ogólne, by pierwszy wyraz nazwy producenta był tokenem marki. */
const IDENTITY_CLOSURE_GENERIC_WORDS = ['solar', 'energy', 'power', 'sklep', 'invest'];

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
 * Słownik tokenów marek z nazw producentów dostawcy (pełna fraza + pierwszy wyraz >= 3 znaki, nie ogólny).
 *
 * @param array<string, string> $producers
 * @return array<int, string>
 */
function identity_closure_brand_words(array $producers): array
{
    $w = [];
    foreach ($producers as $name) {
        $n = mb_strtolower(trim($name), 'UTF-8');
        if ($n === '' || in_array($n, IDENTITY_CLOSURE_NOT_BRANDS, true)) {
            continue;
        }
        $w[$n] = true;
        $first = (string) (preg_split('/\s+/u', $n)[0] ?? '');
        if (mb_strlen($first, 'UTF-8') >= 3 && !in_array($first, IDENTITY_CLOSURE_GENERIC_WORDS, true)) {
            $w[$first] = true;
        }
    }
    foreach (IDENTITY_CLOSURE_EXTRA_BRANDS as $b) {
        $w[$b] = true;
    }
    $out = array_keys($w);
    sort($out, SORT_STRING);

    return $out;
}

/** Etykieta producenta dostawcy to dystrybutor / linia montażowa, nie marka urządzenia (wejście klasyfikatora). */
function identity_closure_is_distributor(?string $label): bool
{
    return $label !== null && in_array(mb_strtolower(trim($label), 'UTF-8'), IDENTITY_CLOSURE_NOT_BRANDS, true);
}

function identity_closure_supplier_line(string $name): bool
{
    $n = preg_replace('/^\s*(NOWY\s*-\s*)?\[?/iu', '', $name) ?? $name;
    $first = strtoupper((string) (preg_split('/[\s\]"]+/u', trim($n))[0] ?? ''));

    return in_array($first, IDENTITY_CLOSURE_SUPPLIER_LINE_PREFIXES, true);
}

/** @param array<int, string> $brandWords */
function identity_closure_brand_hit(string $name, array $brandWords): bool
{
    $n = mb_strtolower($name, 'UTF-8');
    foreach ($brandWords as $b) {
        if (preg_match('/(?<![\p{L}\p{N}])' . preg_quote($b, '/') . '(?![\p{L}\p{N}])/u', $n) === 1) {
            return true;
        }
    }

    return false;
}

/**
 * Kody-kandydaci z NAZWY (name_token): dopasowywalne, nie wymiar, nie token specyfikacji, bez odwołań kompatybilności
 * i końcówek kodów ze spacją — ta sama dyscyplina co dry-run producenta. SKU dostawcy (local_sku) NIE jest tu liczony:
 * SKU dostawcy to kandydat jak każdy inny, ale nie przesądza klasy (podawany osobno jako supplier_sku).
 *
 * @param array<int, array<string, mixed>> $cands
 * @return array<int, string>
 */
function identity_closure_codes(string $name, array $cands): array
{
    $drop = array_fill_keys(array_merge(IdentityNameGuards::compatReferenced($name, $cands), IdentityNameGuards::partialSpacedCodes($name, $cands)), true);
    $out = [];
    foreach ($cands as $c) {
        $k = (string) $c['candidate_key'];
        if ($c['candidate_source'] !== 'name_token' || $c['rejection_reason'] !== null || !PdfCodeMatcher::isMatchableKey($k)
            || isset($drop[$k]) || preg_match(IDENTITY_CLOSURE_SPEC_TOKEN, $k) === 1) {
            continue;
        }
        $out[$k] = true;
    }

    return array_keys($out);
}

/**
 * Klucze kandydatów, z którymi może się wiązać evidence: wszystkie źródła poza name_token odrzuconymi przez strażników
 * nazwy — ten sam filtr co `$candidatesOf` w dry-run producenta.
 *
 * @param array<int, array<string, mixed>> $cands
 * @return array<int, string>
 */
function identity_closure_bindable_keys(string $name, array $cands): array
{
    $drop = array_fill_keys(array_merge(IdentityNameGuards::compatReferenced($name, $cands), IdentityNameGuards::partialSpacedCodes($name, $cands)), true);
    $out = [];
    foreach ($cands as $c) {
        if ($c['candidate_source'] !== 'name_token' || !isset($drop[$c['candidate_key']])) {
            $out[] = (string) $c['candidate_key'];
        }
    }

    return $out;
}

/** @param array<int, array<string, mixed>> $cands */
function identity_closure_supplier_sku(array $cands): ?string
{
    foreach ($cands as $c) {
        if ($c['candidate_source'] === 'local_sku') {
            return (string) $c['candidate_code'];
        }
    }

    return null;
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
