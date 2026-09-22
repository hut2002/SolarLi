<?php
declare(strict_types=1);
/**
 * Testy CLI scripts/manual/identity_pdf_dryrun.php (READ-ONLY dry-run PDF-FIRST).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_pdf_dryrun_cli_test.php
 * ZERO sieci / bazy / config: skrypt dołączony z IDENTITY_PDF_DRYRUN_NO_MAIN, API / pobieranie PDF / ekstrakcja
 * wstrzyknięte jako fake callable. Tryb PLAN uruchamiany jako podproces (wychodzi przed config.php).
 */

define('IDENTITY_PDF_DRYRUN_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_pdf_dryrun.php';

$zaliczone = 0;
$bledy = [];

function sprawdz(string $nazwa, bool $warunek, string $szczegol = ''): void
{
    global $zaliczone, $bledy;
    if ($warunek) {
        $zaliczone++;
        echo "  PASS  {$nazwa}\n";
    } else {
        $bledy[] = $nazwa . ($szczegol !== '' ? " — {$szczegol}" : '');
        echo "  FAIL  {$nazwa}" . ($szczegol !== '' ? " — {$szczegol}" : '') . "\n";
    }
}

function odrzuca(array $argv): string
{
    try {
        identity_pdf_dryrun_parse_args(array_merge(['x'], $argv));
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
}

const API = 'https://api.sklep.example';
const SHOP = 'https://www.sklep.example';
const HASH_A = 'f49c63064aa75f96ebea9b01a44bacba';
const HASH_B = 'ad5ac7a8e8b388b0b71825f4d607a4c4';

function rawRow(int $sid, int $trId, string $host = 'www.sklep.example'): array
{
    return ['product_id' => $sid, 'data_json' => json_encode(['translations' => ['pl_PL' => [
        'translation_id' => (string) $trId, 'product_id' => (string) $sid, 'permalink' => "https://{$host}/pl/p/x/{$sid}"]]])];
}

function productRow(int $id, int $sid, string $name, string $cat = '322024'): array
{
    return ['id' => $id, 'shoper_product_id' => $sid, 'availability_status' => 'available', 'allegro_category_id' => $cat,
        'raw_json' => json_encode(['product_id' => $sid, 'code' => 'SKU-' . $sid, 'translations' => ['pl_PL' => ['name' => $name]]])];
}

function apiFile(int $fileId, int $trId, string $fileName, int $size): array
{
    return ['active' => '1', 'date_add' => '2025-01-01 10:00:00', 'description' => '', 'file_id' => (string) $fileId,
        'file_name' => $fileName, 'file_size' => (string) $size, 'name' => 'karta.pdf', 'order' => '1',
        'translation_id' => (string) $trId, 'type' => '0'];
}

function apiPage(array $list): array
{
    return ['http_code' => 200, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null,
        'raw' => json_encode(['count' => (string) count($list), 'pages' => 1, 'page' => 1, 'list' => $list])];
}

echo "== parser argumentów\n";
$o = identity_pdf_dryrun_parse_args(['x', '--category=322024']);
sprawdz('A1 domyślnie: bez live, limit 10, max_pages 10', $o['confirm_live'] === false && $o['limit'] === 10 && $o['max_pages'] === 10 && $o['product_ids'] === null);
$o = identity_pdf_dryrun_parse_args(['x', '--category=322024', '--product-ids=5,3,5', '--limit=50']);
sprawdz('A2 product-ids zdeduplikowane', $o['product_ids'] === [5, 3] && $o['limit'] === 50);
foreach ([
    'brak category' => [], 'limit 0' => ['--category=1', '--limit=0'], 'limit 101' => ['--category=1', '--limit=101'],
    'product-ids zła lista' => ['--category=1', '--product-ids=1,,2'], 'nieznana flaga' => ['--category=1', '--apply'],
    'storefront-host ze schematem' => ['--category=1', '--storefront-host=https://www.sklep.example'],
    'storefront-host wielkie litery' => ['--category=1', '--storefront-host=WWW.Sklep.example'],
    'storefront-host bez kropki' => ['--category=1', '--storefront-host=localhost'],
    'storefront-host ze ścieżką' => ['--category=1', '--storefront-host=www.sklep.example/x'],
    'duplikat' => ['--category=1', '--category=2'], 'tylko jeden plik wierszy' => ['--category=1', '--raw-rows-file=r.json'],
    'confirm-live z wartością' => ['--category=1', '--confirm-live=1'], 'pdftotext pusty' => ['--category=1', '--pdftotext='],
] as $opis => $argv) {
    sprawdz("A3 odmowa: {$opis}", odrzuca($argv) !== '');
}

echo "== storefront z permalinków RAW\n";
sprawdz('S1 jeden host https -> https://host', identity_pdf_dryrun_storefront([rawRow(1, 11), rawRow(2, 12)]) === SHOP);
foreach (['dwa hosty' => [rawRow(1, 11), rawRow(2, 12, 'inny.example')], 'brak permalinków' => [['product_id' => 1, 'data_json' => '{}']]] as $opis => $rows) {
    $m = '';
    try {
        identity_pdf_dryrun_storefront($rows);
    } catch (InvalidArgumentException $e) {
        $m = $e->getMessage();
    }
    sprawdz("S2 odmowa: {$opis}", $m !== '');
}
$http = rawRow(1, 11);
$http['data_json'] = str_replace('https:', 'http:', $http['data_json']);
$m = '';
try {
    identity_pdf_dryrun_storefront([$http]);
} catch (InvalidArgumentException $e) {
    $m = $e->getMessage();
}
sprawdz('S3 permalink http -> odmowa', $m !== '');

echo "== próbka\n";
$products = [];
$byProduct = [];
for ($i = 1; $i <= 20; $i++) {
    $products[] = productRow($i, 1000 + $i, 'P' . $i, $i === 20 ? '46107' : '322024');
    if ($i % 2 === 0) {
        $byProduct[1000 + $i] = [['pdf_class' => 'PDF', 'active' => 1]];
    }
}
$byProduct[1003] = [['pdf_class' => 'PDF', 'active' => 0]];
$byProduct[1005] = [['pdf_class' => 'NOT_PDF', 'active' => 1]];
$s = identity_pdf_dryrun_sample($products, $byProduct, '322024', 100, null);
sprawdz('P1 tylko kategoria + aktywny PDF (parzyste 2..18; 20 = inna kategoria; nieaktywny/nie-PDF pominięte)',
    array_column($s, 'id') === [2, 4, 6, 8, 10, 12, 14, 16, 18], json_encode(array_column($s, 'id')));
$s = identity_pdf_dryrun_sample($products, $byProduct, '322024', 3, null);
sprawdz('P2 limit: równomiernie co k-ty, deterministycznie', array_column($s, 'id') === [2, 8, 14], json_encode(array_column($s, 'id')));
$s = identity_pdf_dryrun_sample(array_reverse($products), $byProduct, '322024', 3, null);
sprawdz('P3 niezależne od kolejności wejścia', array_column($s, 'id') === [2, 8, 14]);
$s = identity_pdf_dryrun_sample($products, $byProduct, '322024', 3, [3, 1, 20]);
sprawdz('P4 jawne product-ids (także bez PDF), tylko z kategorii', array_column($s, 'id') === [1, 3], json_encode(array_column($s, 'id')));

echo "== przebieg na fake API / fetch / extract\n";
$rows = [
    'raw' => [rawRow(6867, 501), rawRow(6509, 502), rawRow(7000, 503)],
    'products' => [productRow(5320, 6867, 'Falownik GoodWe GW12K-ET-20 G2 AFCI'), productRow(3478, 6509, 'Panel Jinko 570W'),
        productRow(9000, 7000, 'Bez pliku')],
];
$pdfA = '%PDF-1.4 ' . str_repeat('a', 91);
$pdfB = '%PDF-1.4 ' . str_repeat('b', 91);
$apiCalls = [];
$apiGet = static function (string $url) use (&$apiCalls): array {
    $apiCalls[] = $url;

    return apiPage([apiFile(69, 501, HASH_A, 100), apiFile(48, 502, HASH_B, 100)]);
};
$fetchCalls = [];
$fetch = static function (string $url) use (&$fetchCalls, $pdfA, $pdfB): array {
    $fetchCalls[] = $url;
    $b = str_contains($url, HASH_A) ? $pdfA : $pdfB;

    return ['status' => 'OK', 'http_code' => 200, 'bytes' => $b, 'sha256' => hash('sha256', $b), 'size' => strlen($b), 'content_type' => 'application/pdf'];
};
$texts = [$pdfA => 'Karta GoodWe GW12K-ET-20 falownik', $pdfB => 'JKM570N-72HL4-BDV'];
$extract = static fn(string $b): array => ['status' => 'OK', 'text' => $texts[$b]];
$lines = [];
$out = static function (string $l) use (&$lines): void {
    $lines[] = $l;
};
$opts = identity_pdf_dryrun_parse_args(['x', '--confirm-live', '--category=322024', '--limit=10', '--storefront-host=www.sklep.example']);
$code = identity_pdf_dryrun_run($opts, $rows, $apiGet, API, $fetch, $extract, $out, static function (int $ms): void {
}, '2026-09-22 23:00:00');
$txt = implode("\n", $lines);
sprawdz('R1 exit 0', $code === 0, $txt);
sprawdz('R2 próbka: 2 produkty z PDF (bez produktu bez pliku)', str_contains($txt, 'sample products=2 ') && !str_contains($txt, 'product id=9000'), $txt);
sprawdz('R3 GoodWe -> PDF_EXACT_FOUND z name_token:GW12K-ET-20', preg_match('/product id=5320 .*outcome=PDF_EXACT_FOUND .*found_keys=name_token:GW12K-ET-20/', $txt) === 1, $txt);
sprawdz('R4 Jinko bez kodu w nazwie -> REVIEW (kod tylko w PDF nie jest kandydatem)', preg_match('/product id=3478 .*outcome=(REVIEW|UNKNOWN) /', $txt) === 1, $txt);
sprawdz('R5 URL-e storefrontu z file_name, host z permalinków', $fetchCalls === [SHOP . '/pl/p/file/' . HASH_B . '/' . HASH_B . '.pdf', SHOP . '/pl/p/file/' . HASH_A . '/' . HASH_A . '.pdf'],
    json_encode($fetchCalls));
sprawdz('R6 wyjście bez treści PDF, bez hosta API i hosta sklepu', !str_contains($txt, 'falownik') && !str_contains($txt, 'sklep.example'), $txt);
sprawdz('R7 summary z licznikami dokumentów', str_contains($txt, 'summary PDF_EXACT_FOUND=1') && str_contains($txt, 'docs_fetched_ok=2') && str_contains($txt, 'docs_with_text=2'), $txt);

$lines = [];
$fetchCalls = [];
$halt = static function (string $url) use (&$fetchCalls): array {
    $fetchCalls[] = $url;

    return ['status' => 'RATE_LIMITED', 'http_code' => 429, 'bytes' => null, 'sha256' => null, 'size' => 0];
};
$code = identity_pdf_dryrun_run($opts, $rows, $apiGet, API, $halt, $extract, $out, static function (int $ms): void {
}, '2026-09-22 23:00:00');
$txt = implode("\n", $lines);
sprawdz('R8 429 przy PDF -> HALTED, exit 3, jeden request', $code === 3 && str_contains($txt, 'HALTED: RATE_LIMITED') && count($fetchCalls) === 1, $txt);

$lines = [];
$fetchCalls = [];
$bad = static fn(string $u): array => ['http_code' => 500, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null, 'raw' => '{}'];
$code = identity_pdf_dryrun_run($opts, $rows, $bad, API, $fetch, $extract, $out, static function (int $ms): void {
}, '2026-09-22 23:00:00');
sprawdz('R9 discovery nie-OK -> exit 3, zero pobrań PDF', $code === 3 && $fetchCalls === [] && str_contains(implode("\n", $lines), 'STOP: discovery'));

echo "== bramki przed requestem (review: kotwica hosta, kolumny, product-ids)\n";
$gate = static function (array $o, array $r) use ($apiGet, $fetch, $extract, &$apiCalls, &$fetchCalls): array {
    $apiCalls = [];
    $fetchCalls = [];
    $ls = [];
    $c = identity_pdf_dryrun_run($o, $r, $apiGet, API, $fetch, $extract, static function (string $l) use (&$ls): void {
        $ls[] = $l;
    }, static function (int $ms): void {
    }, '2026-09-22 23:00:00');

    return [$c, implode("\n", $ls), count($apiCalls), count($fetchCalls)];
};
[$c, $t, $api, $pdf] = $gate(identity_pdf_dryrun_parse_args(['x', '--confirm-live', '--category=322024', '--storefront-host=www.inny.example']), $rows);
sprawdz('G1 host RAW != --storefront-host -> STOP exit 2, zero requestów (API i PDF)', $c === 2 && $api === 0 && $pdf === 0 && str_contains($t, 'STOP: host'), $t);
[$c, $t, $api, $pdf] = $gate(identity_pdf_dryrun_parse_args(['x', '--confirm-live', '--category=322024']), $rows);
sprawdz('G2 brak --storefront-host w run() -> STOP exit 2, zero requestów', $c === 2 && $api === 0 && $pdf === 0, $t);
$noRaw = $rows;
unset($noRaw['products'][1]['raw_json']);
[$c, $t, $api, $pdf] = $gate($opts, $noRaw);
sprawdz('G3 wiersz products bez raw_json -> STOP exit 2 przed requestem do API', $c === 2 && $api === 0 && $pdf === 0 && str_contains($t, "kolumny 'raw_json'"), $t);
[$c, $t, $api, $pdf] = $gate(identity_pdf_dryrun_parse_args(['x', '--confirm-live', '--category=322024', '--storefront-host=www.sklep.example',
    '--product-ids=5320,777777']), $rows);
sprawdz('G4 product-ids częściowo nieznane -> WARN pominiete=1, przebieg dla znanych', $c === 0 && str_contains($t, 'WARN: --product-ids pominiete=1') && $pdf === 1, $t);
[$c, $t, $api, $pdf] = $gate(identity_pdf_dryrun_parse_args(['x', '--confirm-live', '--category=322024', '--storefront-host=www.sklep.example',
    '--product-ids=777777']), $rows);
sprawdz('G5 product-ids wyłącznie nieznane -> STOP exit 2, zero pobrań PDF', $c === 2 && $pdf === 0 && str_contains($t, 'STOP: pusta probka'), $t);

echo "== tryb PLAN i kolejność kodu\n";
$script = __DIR__ . '/../scripts/manual/identity_pdf_dryrun.php';
exec(escapeshellarg(PHP_BINARY) . ' -d extension=intl ' . escapeshellarg($script) . ' --category=322024 2>&1', $planOut, $planExit);
sprawdz('C1 PLAN: exit 0, MODE=PLAN', $planExit === 0 && str_contains(implode("\n", $planOut), 'MODE=PLAN'), implode("\n", $planOut));
$src = (string) file_get_contents($script);
$posPlan = strpos($src, "if (!\$opts['confirm_live'])");
$posConfig = strpos($src, "require __DIR__ . '/../../config.php'");
$posUnset = strpos($src, 'unset($config, $c);');
sprawdz('C2 wyjście PLAN przed config.php; config zdjęty zaraz po shoper.*', $posPlan !== false && $posConfig !== false && $posPlan < $posConfig
    && $posUnset !== false && $posUnset > $posConfig && !str_contains($src, 'new Db(') && !str_contains($src, "lib/Db.php"));
sprawdz('C3 brak zapisów SQL / publishera / decision writera', preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/', $src) !== 1
    && !str_contains($src, 'SqlIdentityEvaluationPublisher') && !str_contains($src, 'SqlIdentityDecisionWriter'));

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
