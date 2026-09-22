<?php
declare(strict_types=1);
/**
 * Testy CLI scripts/manual/identity_files_probe.php (READ-ONLY probe plików produktów w Shoperze).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_files_probe_cli_test.php
 *
 * ZERO sieci / produkcyjnej bazy / config: plik CLI dołączony z IDENTITY_FILES_PROBE_NO_MAIN, HTTP = fake
 * callable, wiersze bazy podawane wprost, odczyt SELECT sprawdzany na PDO SQLite :memory:. Tryb PLAN
 * uruchamiany jako podproces (bez --confirm-live skrypt nie czyta config.php i nie wysyła requestów).
 * Wartości tokenu / client_id to atrapy do testu redakcji.
 */

define('IDENTITY_FILES_PROBE_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_files_probe.php';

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

const FAKE_TOKEN = 'FAKE-TOKEN-0123456789abcdef';
const FAKE_CLIENT = 'FAKE-CLIENT-ID-987654';
const BASE = 'https://sklep.example.test';

function odrzuca(array $argv): string
{
    try {
        identity_files_probe_parse_args(array_merge(['identity_files_probe.php'], $argv));
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
}

function plik(string $fileId, string $translationId, string $name, string $active = '1', string $type = '0'): array
{
    return ['active' => $active, 'add_date' => '2024-01-15 12:34:56', 'description' => '', 'file_id' => $fileId,
        'file_name' => 'f' . $fileId, 'file_size' => '1000', 'name' => $name, 'order' => '1', 'translation_id' => $translationId, 'type' => $type];
}

function strona(array $list, int $page, int $pages, int $count): array
{
    return ['http_code' => 200, 'content_type' => 'application/json; charset=utf-8', 'curl_error' => null, 'json' => null,
        'raw' => json_encode(['count' => (string) $count, 'pages' => $pages, 'page' => $page, 'list' => $list])];
}

function rawRow(int $shoperId, int $translationId): array
{
    return ['product_id' => (string) $shoperId,
        'data_json' => json_encode(['translations' => ['pl_PL' => ['translation_id' => (string) $translationId, 'product_id' => (string) $shoperId]]])];
}

/** Uruchom orkiestrator z fake HTTP; zwraca [exit, output, liczba requestów, przerwy]. */
function uruchom(array $argv, array $responses, array $rows): array
{
    $opts = identity_files_probe_parse_args(array_merge(['identity_files_probe.php'], $argv));
    $calls = 0;
    $httpGet = static function (string $url) use (&$responses, &$calls): array {
        $calls++;
        $r = array_shift($responses);
        if ($r === null) {
            throw new RuntimeException('fake HTTP: nadmiarowy request');
        }

        return $r;
    };
    $sleeps = [];
    $lines = [];
    $exit = identity_files_probe_run($opts, $httpGet, BASE, $rows, static function (string $l) use (&$lines): void {
        $lines[] = $l;
    }, static function (int $ms) use (&$sleeps): void {
        $sleeps[] = $ms;
    });

    return [$exit, implode("\n", $lines), $calls, $sleeps];
}

function wartosc(string $out, string $scope, string $key): ?int
{
    foreach (explode("\n", $out) as $line) {
        if (str_starts_with($line, 'scope=' . $scope . ' ') && preg_match('/ ' . preg_quote($key, '/') . '=(\d+)/', $line, $m) === 1) {
            return (int) $m[1];
        }
    }

    return null;
}

echo "== parser argumentów\n";
$d = identity_files_probe_parse_args(['x']);
sprawdz('A1 domyślnie: bez live, bez kategorii, max_pages=40, bez list, bez plików wierszy', $d === ['confirm_live' => false, 'category' => null,
    'max_pages' => 40, 'list' => false, 'products_rows_file' => null, 'raw_rows_file' => null]);
$d = identity_files_probe_parse_args(['x', '--confirm-live', '--category=322024', '--max-pages=5', '--list']);
sprawdz('A2 pełny zestaw flag', $d === ['confirm_live' => true, 'category' => '322024', 'max_pages' => 5, 'list' => true,
    'products_rows_file' => null, 'raw_rows_file' => null]);
$d = identity_files_probe_parse_args(['x', '--confirm-live', '--products-rows-file=p.json', '--raw-rows-file=r.json']);
sprawdz('A4 para plików wierszy przyjęta', $d['products_rows_file'] === 'p.json' && $d['raw_rows_file'] === 'r.json');
sprawdz('A5 odmowa: sam --products-rows-file (para wymagana)', str_contains(odrzuca(['--products-rows-file=p.json']), 'razem'));
sprawdz('A6 odmowa: sam --raw-rows-file (para wymagana)', str_contains(odrzuca(['--raw-rows-file=r.json']), 'razem'));
sprawdz('A7 odmowa: --raw-rows-file bez wartości', odrzuca(['--products-rows-file=p.json', '--raw-rows-file=']) !== '');
$planLines = [];
identity_files_probe_print_plan(identity_files_probe_parse_args(['x', '--products-rows-file=p.json', '--raw-rows-file=r.json']),
    static function (string $l) use (&$planLines): void {
        $planLines[] = $l;
    });
$planText = implode("\n", $planLines);
sprawdz('A8 PLAN z plikami wierszy deklaruje brak połączenia z bazą', str_contains($planText, 'BEZ polaczenia z baza') && !str_contains($planText, 'plan: SELECT'), $planText);
foreach ([
    'nieznana flaga' => ['--apply'], 'duplikat' => ['--list', '--list'], 'argument pozycyjny' => ['live'],
    'confirm-live z wartością' => ['--confirm-live=1'], 'category nieliczbowa' => ['--category=abc'], 'category pusta' => ['--category='],
    'max-pages 0' => ['--max-pages=0'], 'max-pages 201' => ['--max-pages=201'], 'max-pages ujemna' => ['--max-pages=-1'],
] as $opis => $argv) {
    sprawdz("A3 odmowa: {$opis}", odrzuca($argv) !== '');
}

echo "== tryb PLAN (podproces pod twardym bezpiecznikiem): zero config / DB / sieci\n";
$php = PHP_BINARY;
$script = __DIR__ . '/../scripts/manual/identity_files_probe.php';

/**
 * REQUIRED-6 (review): podproces NIE MOŻE fizycznie wyjść do sieci ani poza katalogi skryptu i modułu —
 * niezależnie od tego, czy brama PLAN w kodzie działa. allow_url_fopen=0 jest konieczne: disable_functions
 * nie blokuje wrappera https:// w file_get_contents (sprawdzone na PHP 8.2 CLI / Windows).
 * disable_classes: w PHP 8.2 konstruktor PDO/mysqli jest podmieniany (ostrzeżenie, brak połączenia).
 */
function bezpiecznikPodprocesu(): string
{
    $dirs = [realpath(__DIR__ . '/../scripts/manual'), realpath(__DIR__ . '/../lib/identity/evidence')];
    if (in_array(false, $dirs, true)) {
        throw new RuntimeException('bezpiecznik: nie ustalono katalogów open_basedir');
    }

    // Wartość open_basedir w cudzysłowie INI: nieujęty ';' (PATH_SEPARATOR na Windows) parser INI traktuje jako
    // komentarz i ucina drugi katalog. escapeshellarg nie nadaje się tu na Windows (zamienia '"' na spację).
    return ' -d allow_url_fopen=0'
        . ' -d ' . escapeshellarg('disable_functions=curl_init,curl_exec,curl_multi_exec,fsockopen,pfsockopen,stream_socket_client,socket_create,socket_connect,mysqli_connect,mysqli_real_connect')
        . ' -d ' . escapeshellarg('disable_classes=PDO,mysqli')
        . ' -d "open_basedir=\\"' . implode(PATH_SEPARATOR, $dirs) . '\\""';
}

// Canary: ten sam bezpiecznik musi realnie blokować (inaczej B1-B4 niczego nie dowodzą). Kod bez '!', '%' i '"',
// bo escapeshellarg na Windows zamienia je na spacje. Każda pozycja $b = true oznacza „zablokowane".
$docsFile = str_replace('\\', '/', (string) realpath(__DIR__ . '/../docs/00_CURRENT_STATE.md'));
$modFile = str_replace('\\', '/', (string) realpath(__DIR__ . '/../lib/identity/evidence/ShoperProductFilesDiscovery.php'));
$canaryCode = '$b = [function_exists(\'curl_init\') === false, function_exists(\'fsockopen\') === false,'
    . ' function_exists(\'stream_socket_client\') === false, (bool) ini_get(\'allow_url_fopen\') === false,'
    . ' @file_get_contents(\'' . $docsFile . '\') === false, @file_get_contents(\'https://solarli-probe-guard.invalid/\') === false];'
    . ' @new PDO(\'sqlite::memory:\'); $b[] = str_contains((string) (error_get_last()[\'message\'] ?? \'\'), \'disabled\');'
    . ' $b[] = is_string(@file_get_contents(\'' . $modFile . '\'));'
    . ' echo in_array(false, $b, true) ? \'GUARD_BROKEN \' . json_encode($b) : \'GUARD_OK\';';
exec(escapeshellarg($php) . bezpiecznikPodprocesu() . ' -r ' . escapeshellarg($canaryCode) . ' 2>&1', $canaryOut, $canaryExit);
$canaryText = implode("\n", $canaryOut);
$guardOk = $docsFile !== '' && $modFile !== '' && str_contains($canaryText, 'GUARD_OK');
sprawdz('B0 canary: bezpiecznik blokuje curl, gniazda, wrapper https, PDO i odczyt spoza katalogów', $guardOk, $canaryText);

if (!$guardOk) {
    // Bez działającego bezpiecznika skrypt NIE jest uruchamiany w podprocesie (mógłby sięgnąć do config/API).
    sprawdz('B1-B4 pominięte: bezpiecznik nie działa w tym środowisku', false);
} else {
    $cmd = escapeshellarg($php) . ' -d extension=intl' . bezpiecznikPodprocesu() . ' ' . escapeshellarg($script) . ' --category=322024 2>&1';
    exec($cmd, $planOut, $planExit);
    $planText = implode("\n", $planOut);
    sprawdz('B1 plan: exit 0 (także pod bezpiecznikiem)', $planExit === 0, (string) $planExit . ' ' . $planText);
    sprawdz('B2 plan: MODE=PLAN + ścieżka endpointu + limit=50', str_contains($planText, 'MODE=PLAN') && str_contains($planText, '/webapi/rest/product-files?limit=50'), $planText);
    sprawdz('B3 plan: brak wyniku fetch (żadnego requestu)', !str_contains($planText, 'fetch_status='));
    exec(escapeshellarg($php) . bezpiecznikPodprocesu() . ' ' . escapeshellarg($script) . ' --bogus 2>&1', $argOut, $argExit);
    sprawdz('B4 zła flaga: exit 2 przed czymkolwiek', $argExit === 2, (string) $argExit);
}
$src = (string) file_get_contents($script);
$posPlanExit = strpos($src, "if (!\$opts['confirm_live'])");
$posConfig = strpos($src, "require __DIR__ . '/../../config.php'");
$posDb = strpos($src, 'new Db(');
$posHttp = strpos($src, 'new HttpClient(');
sprawdz('B5 kod: wyjście PLAN przed config.php, Db i HttpClient', $posPlanExit !== false && $posConfig !== false && $posPlanExit < $posConfig && $posConfig < $posDb && $posDb < $posHttp);
// Tryb plików wierszy nie dotyka bazy: jedyne `new Db(` i `lib/Db.php` leżą w gałęzi else po odczycie plików,
// a poświadczenia bazy są zdejmowane z pamięci przed odczytem (main nietestowalny bez config.php — asercja statyczna).
$posRowsBranch = strpos($src, "if (\$rowsFromFiles) {");
$posLoadFiles = strpos($src, 'identity_files_probe_load_rows_files($opts');
$posElse = $posRowsBranch === false ? false : strpos($src, '} else {', $posRowsBranch);
$posDbRequire = strpos($src, "require_once __DIR__ . '/../../lib/Db.php'");
$posUnset = strpos($src, 'unset($config, $c);');
sprawdz('B7 kod: tryb plików bez Db (Db tylko w else po odczycie plików; config zdjęty przed odczytem)', $posRowsBranch !== false
    && $posLoadFiles > $posRowsBranch && $posElse > $posLoadFiles && $posDbRequire > $posElse && $posDb > $posElse
    && substr_count($src, 'new Db(') === 1 && substr_count($src, "lib/Db.php'") === 1 && $posUnset !== false && $posUnset < $posRowsBranch
    && str_contains($src, '$dbConfig = $rowsFromFiles ? null :'));
sprawdz('B6 kod: brak zapisów SQL / metod zmieniających stan', preg_match('/\b(INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE)\b/', $src) !== 1
    && preg_match("/request\\(\\s*['\"](POST|PUT|PATCH|DELETE)['\"]/i", $src) !== 1
    && preg_match_all("/\\\$request\\(\\s*['\"]GET['\"]/", $src) === 1, 'znaleziono zapis albo != 1 wywołanie GET');

echo "== REQUIRED-2: realna ścieżka budowy requestu (identity_files_probe_http_get) na fake HttpClient\n";
$recorded = [];
$fakeRequest = static function (string $method, string $url, array $headers = [], ?string $body = null, int $timeout = 30) use (&$recorded): array {
    $recorded[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body, 'timeout' => $timeout];

    return strona([plik('11', '9001', 'a.pdf')], 1, 1, 1);
};
$get = identity_files_probe_http_get($fakeRequest, FAKE_TOKEN, FAKE_CLIENT, 17);
$get(ShoperProductFilesDiscovery::pageUrl(BASE, 1));
$h = $recorded[0] ?? [];
sprawdz('H1 metoda = GET, body = null', ($h['method'] ?? null) === 'GET' && array_key_exists('body', $h) && $h['body'] === null, json_encode($h['method'] ?? null));
sprawdz('H2 endpoint product-files z limit=50&page=1', ($h['url'] ?? '') === BASE . '/webapi/rest/product-files?limit=50&page=1', (string) ($h['url'] ?? ''));
sprawdz('H3 nagłówki: dokładnie Bearer + X-Client-Id + Accept json', ($h['headers'] ?? null) === [
    'Authorization: Bearer ' . FAKE_TOKEN, 'X-Client-Id: ' . FAKE_CLIENT, 'Accept: application/json',
]);
sprawdz('H4 timeout z konfiguracji przekazany', ($h['timeout'] ?? null) === 17);
$recorded = [];
$outLines = [];
$exitH = identity_files_probe_run(identity_files_probe_parse_args(['x', '--confirm-live']), $get, BASE,
    ['raw' => [rawRow(6867, 9001)], 'products' => [['id' => 5320, 'shoper_product_id' => 6867, 'allegro_category_id' => '322024']]],
    static function (string $l) use (&$outLines): void {
        $outLines[] = $l;
    }, static fn(int $ms) => null);
sprawdz('H5 pełny przebieg run() przez http_get: exit 0, wszystkie requesty = GET bez body', $exitH === 0 && $recorded !== []
    && array_unique(array_column($recorded, 'method')) === ['GET'] && array_unique(array_column($recorded, 'body')) === [null]);
sprawdz('H6 wyjście run() bez tokenu i client_id', !str_contains(implode("\n", $outLines), FAKE_TOKEN) && !str_contains(implode("\n", $outLines), FAKE_CLIENT));

echo "== LIVE-ścieżka na fake HTTP: agregaty\n";
$rows = [
    'raw' => [rawRow(6867, 9001), rawRow(6509, 9002), rawRow(7000, 9003), rawRow(7100, 9004)],
    'products' => [
        ['id' => 5320, 'shoper_product_id' => 6867, 'allegro_category_id' => '322024'],
        ['id' => 3478, 'shoper_product_id' => 6509, 'allegro_category_id' => '322024'],
        ['id' => 4000, 'shoper_product_id' => 7000, 'allegro_category_id' => '121600'],
        ['id' => 4100, 'shoper_product_id' => 7100, 'allegro_category_id' => '322024'],
        ['id' => 4200, 'shoper_product_id' => 7200, 'allegro_category_id' => '322024'], // brak w RAW
    ],
];
$responses = [
    strona([plik('11', '9001', 'GoodWe-GW12K-ET-20.pdf'), plik('12', '9001', 'Instrukcja.PDF'), plik('13', '9003', 'foto.jpg')], 1, 2, 5),
    strona([plik('14', '9004', 'stara.pdf', '0'), plik('15', '8888', 'sierota.pdf')], 2, 2, 5),
];
[$exit, $out, $calls, $sleeps] = uruchom(['--confirm-live', '--category=322024', '--list'], $responses, $rows);
sprawdz('C1 exit 0 i 2 requesty', $exit === 0 && $calls === 2, "exit={$exit} calls={$calls}\n{$out}");
sprawdz('C2 przerwa 1500 ms między stronami', $sleeps === [1500], json_encode($sleeps));
sprawdz('C3 fetch_status=OK pages=2 count_reported=5', str_contains($out, 'fetch_status=OK pages=2 pages_fetched=2 count_reported=5'), $out);
sprawdz('C4 files_unmapped_translation=1', str_contains($out, 'files_unmapped_translation=1'));
sprawdz('C5 all: checked=5, with_pdf=2, with_active_pdf=1', wartosc($out, 'all', 'products_checked') === 5 && wartosc($out, 'all', 'products_with_pdf') === 2 && wartosc($out, 'all', 'products_with_active_pdf') === 1, $out);
sprawdz('C6 category: checked=4 (bez 121600), with_pdf=2, pdf_files=3, without_raw=1', wartosc($out, 'category=322024', 'products_checked') === 4
    && wartosc($out, 'category=322024', 'products_with_pdf') === 2 && wartosc($out, 'category=322024', 'pdf_files') === 3
    && wartosc($out, 'category=322024', 'products_without_raw_translation') === 1, $out);
sprawdz('C7 all: not_pdf_files=1 (jpg), products_pdf_2=1', wartosc($out, 'all', 'not_pdf_files') === 1 && wartosc($out, 'all', 'products_pdf_2') === 1);
$fileLines = array_values(array_filter(explode("\n", $out), static fn(string $l) => str_starts_with($l, 'file ')));
sprawdz('C8 --list: 4 przypisane pliki, kolejność shoper_product_id, file_id', count($fileLines) === 4
    && str_contains($fileLines[0], 'shoper_product_id=6867 file_id=11') && str_contains($fileLines[1], 'file_id=12')
    && str_contains($fileLines[2], 'shoper_product_id=7000 file_id=13') && str_contains($fileLines[3], 'shoper_product_id=7100 file_id=14'), implode(' | ', $fileLines));
sprawdz('C9 --list: products.id obok shoper_product_id', str_contains($fileLines[0], 'product_id=5320 shoper_product_id=6867'));
sprawdz('C10 końcowa linia: zero zapisu, zero pobrania treści', str_contains($out, 'Zaden zapis do bazy ani API nie zostal wykonany'));
[, $out2] = uruchom(['--confirm-live', '--category=322024', '--list'], [
    strona([plik('11', '9001', 'GoodWe-GW12K-ET-20.pdf'), plik('12', '9001', 'Instrukcja.PDF'), plik('13', '9003', 'foto.jpg')], 1, 2, 5),
    strona([plik('14', '9004', 'stara.pdf', '0'), plik('15', '8888', 'sierota.pdf')], 2, 2, 5),
], ['raw' => array_reverse($rows['raw']), 'products' => array_reverse($rows['products'])]);
sprawdz('C11 determinizm: odwrócona kolejność wierszy bazy -> identyczne wyjście', $out2 === $out);

echo "== REQUIRED-4: --max-pages w CLI\n";
[$exit, $out, $calls] = uruchom(['--confirm-live', '--category=322024', '--max-pages=1'], [
    strona([plik('11', '9001', 'a.pdf')], 1, 2, 2),
    strona([plik('12', '9002', 'b.pdf')], 2, 2, 2),
], $rows);
sprawdz('M1 --max-pages=1 przy pages=2: dokładnie 1 request', $calls === 1, (string) $calls);
sprawdz('M2 HARD_CAP, exit 3 (nierozstrzygnięte), fail_page=2', $exit === 3 && str_contains($out, 'fetch_status=HARD_CAP') && str_contains($out, 'fail_page=2'), $out);
sprawdz('M3 brak liczb pokrycia (nie udaje pełnego wyniku)', !str_contains($out, 'scope=') && !str_contains($out, 'PROBE ZAKONCZONY') && str_contains($out, 'NIE sa raportowane'), $out);

echo "== REQUIRED-5: plik produktu obecnego w RAW, ale nieobecnego w products\n";
$rowsAbsent = [
    'raw' => [rawRow(6867, 9001), rawRow(7300, 9006)], // 7300 jest w RAW (Shoper), brak w products
    'products' => [['id' => 5320, 'shoper_product_id' => 6867, 'allegro_category_id' => '322024']],
];
[$exit, $out] = uruchom(['--confirm-live', '--category=322024', '--list'], [
    strona([plik('11', '9001', 'a.pdf'), plik('21', '9006', 'poza-products.pdf')], 1, 1, 2),
], $rowsAbsent);
sprawdz('N1 exit 0', $exit === 0, $out);
sprawdz('N2 files_on_shoper_products_absent_in_products=1, files_unmapped_translation=0',
    str_contains($out, 'files_unmapped_translation=0 files_on_shoper_products_absent_in_products=1'), $out);
sprawdz('N3 wynik katalogu nie sfałszowany: all i category = 1 produkt, 1 PDF (plik 7300 poza statystyką)',
    wartosc($out, 'all', 'products_checked') === 1 && wartosc($out, 'all', 'products_with_pdf') === 1 && wartosc($out, 'all', 'pdf_files') === 1
    && wartosc($out, 'category=322024', 'products_checked') === 1 && wartosc($out, 'category=322024', 'pdf_files') === 1, $out);
sprawdz('N4 --list: plik 7300 wypisany z product_id=null (brak w products), nie przypisany do innego produktu',
    str_contains($out, 'file product_id=null shoper_product_id=7300 file_id=21') && str_contains($out, 'file product_id=5320 shoper_product_id=6867 file_id=11'), $out);

echo "== fail-closed: brak liczb, brak sekretów\n";
$echo401 = ['http_code' => 401, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null,
    'raw' => json_encode(['error' => 'bad token Bearer ' . FAKE_TOKEN . ' client ' . FAKE_CLIENT])];
[$exit, $out, $calls] = uruchom(['--confirm-live', '--category=322024'], [$echo401], $rows);
sprawdz('D1 401 -> exit 3, 1 request', $exit === 3 && $calls === 1, "exit={$exit}");
sprawdz('D2 401 -> kod HTTP_NOT_200 + http_code=401 + fail_page=1', str_contains($out, 'fetch_status=HTTP_NOT_200') && str_contains($out, 'http_code=401') && str_contains($out, 'fail_page=1'), $out);
sprawdz('D3 401 -> żadnych liczb pokrycia', !str_contains($out, 'scope=') && str_contains($out, 'NIE sa raportowane'));
sprawdz('D4 401 -> brak tokenu, client_id, hosta i surowej odpowiedzi w wyjściu', !str_contains($out, FAKE_TOKEN) && !str_contains($out, FAKE_CLIENT)
    && !str_contains($out, 'sklep.example') && !str_contains($out, 'bad token'), $out);
[$exit, $out] = uruchom(['--confirm-live'], [strona([plik('11', '9001', 'a.pdf') + ['url' => 'https://x/a.pdf']], 1, 1, 1)], $rows);
sprawdz('D5 nieznane pole w odpowiedzi -> SHAPE_INVALID, exit 3', $exit === 3 && str_contains($out, 'SHAPE_INVALID') && str_contains($out, "nieznane pole 'url'"), $out);
[$exit, $out] = uruchom(['--confirm-live'], [['http_code' => 429, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null, 'raw' => '{}']], $rows);
sprawdz('D6 429 -> RATE_LIMITED, exit 3, bez ponawiania', $exit === 3 && str_contains($out, 'fetch_status=RATE_LIMITED'), $out);

$calls = 0;
$bad = ['raw' => [rawRow(1, 5), ['product_id' => '2', 'data_json' => json_encode(['translations' => ['pl_PL' => ['translation_id' => '5', 'product_id' => '2']]])]], 'products' => []];
$m = '';
try {
    uruchom(['--confirm-live'], [strona([plik('1', '5', 'a.pdf')], 1, 1, 1)], $bad);
} catch (ShoperProductFilesShapeException $e) {
    $m = $e->getMessage();
}
sprawdz('D7 niespójne RAW -> wyjątek PRZED pierwszym requestem', $m !== '' && str_contains($m, 'dwóch produktów'), $m);
$called = false;
try {
    identity_files_probe_run(identity_files_probe_parse_args(['x', '--confirm-live']), static function (string $u) use (&$called): array {
        $called = true;

        return [];
    }, BASE, $bad, static fn(string $l) => null, static fn(int $ms) => null);
} catch (ShoperProductFilesShapeException) {
}
sprawdz('D8 niespójne RAW -> zero requestów', $called === false);
$m = '';
try {
    identity_files_probe_run(identity_files_probe_parse_args(['x', '--confirm-live']), static fn(string $u): array => [], 'http://sklep.example.test', $rows,
        static fn(string $l) => null, static fn(int $ms) => null);
} catch (InvalidArgumentException $e) {
    $m = identity_files_probe_safe_exception($e);
}
sprawdz('D9 base_url http -> odmowa bez ujawnienia hosta', $m !== '' && !str_contains($m, 'sklep.example'), $m);
$pdoEx = new PDOException('SQLSTATE[HY000] [1045] Access denied for user app_user@host (using password: YES)');
$safe = identity_files_probe_safe_exception($pdoEx);
sprawdz('D10 wyjątek nie-domenowy -> klasa + plik:linia, bez komunikatu', str_starts_with($safe, 'PDOException w ') && !str_contains($safe, 'app_user') && !str_contains($safe, 'Access'), $safe);

echo "== odczyt z bazy: wyłącznie SELECT (SQLite :memory:)\n";
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('CREATE TABLE src_shoper_products (product_id INTEGER PRIMARY KEY, data_json TEXT NOT NULL, source_state TEXT)');
$pdo->exec('CREATE TABLE products (id INTEGER PRIMARY KEY, shoper_product_id INTEGER, allegro_category_id TEXT, raw_json TEXT)');
$ins = $pdo->prepare('INSERT INTO src_shoper_products (product_id, data_json, source_state) VALUES (?, ?, ?)');
$ins->execute([6867, rawRow(6867, 9001)['data_json'], 'present']);
$ins->execute([6509, rawRow(6509, 9002)['data_json'], 'present']);
$pdo->exec("INSERT INTO products (id, shoper_product_id, allegro_category_id) VALUES (5320, 6867, '322024'), (3478, 6509, '322024')");
$before = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
$loaded = identity_files_probe_load_rows($pdo);
$after = (int) $pdo->query('SELECT total_changes()')->fetchColumn();
sprawdz('E1 wiersze RAW i products wczytane rosnąco', array_column($loaded['raw'], 'product_id') === [6509, 6867] && array_column($loaded['products'], 'id') === [3478, 5320]);
sprawdz('E2 odczyt nie zmienił bazy (total_changes bez zmian)', $before === $after, "{$before} -> {$after}");
sprawdz('E3 mapa z wczytanych wierszy', ShoperProductFilesDiscovery::translationMap($loaded['raw']) === [9001 => 6867, 9002 => 6509]);

echo "== wiersze z plików JSON (eksport mysqlsh json/array; HARD RULE: sesja AI bez konta aplikacyjnego)\n";
$tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'idfp_' . bin2hex(random_bytes(4));
mkdir($tmp);
$pf = $tmp . DIRECTORY_SEPARATOR . 'products.json';
$rf = $tmp . DIRECTORY_SEPARATOR . 'raw.json';
// kształt jak `mysqlsh --result-format=json/array`: liczby jako int, data_json jako string
file_put_contents($pf, "[\n" . json_encode(['id' => 5320, 'shoper_product_id' => 6867, 'allegro_category_id' => '322024']) . ",\n"
    . json_encode(['id' => 3478, 'shoper_product_id' => 6509, 'allegro_category_id' => '322024']) . "\n]\n");
file_put_contents($rf, "\xEF\xBB\xBF" . json_encode([['product_id' => 6509, 'data_json' => rawRow(6509, 9002)['data_json']],
    ['product_id' => 6867, 'data_json' => rawRow(6867, 9001)['data_json']]]));
$fromFiles = ['products' => [], 'raw' => []];
$m = '';
try {
    $fromFiles = identity_files_probe_load_rows_files($pf, $rf);
} catch (InvalidArgumentException $e) {
    $m = $e->getMessage();
}
sprawdz('R1 pliki wczytane (products 2, raw 2; BOM w raw tolerowany)', $m === '' && count($fromFiles['products']) === 2 && count($fromFiles['raw']) === 2, $m);
sprawdz('R2 mapa z plików = mapa z bazy (E3)', ShoperProductFilesDiscovery::translationMap($fromFiles['raw']) === [9001 => 6867, 9002 => 6509]);
[$ex, $o] = uruchom(['--confirm-live', '--category=322024'], [strona([plik('1', '9001', 'karta.pdf')], 1, 1, 1)], $fromFiles);
sprawdz('R3 przebieg na wierszach z plików: exit 0, 322024 products_checked=2, products_with_pdf=1', $ex === 0
    && wartosc($o, 'category=322024', 'products_checked') === 2 && wartosc($o, 'category=322024', 'products_with_pdf') === 1, $o);
$rfErr = static function (string $p, string $r): string {
    try {
        identity_files_probe_load_rows_files($p, $r);
    } catch (InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
};
$bad = $tmp . DIRECTORY_SEPARATOR . 'bad.json';
foreach ([
    'brak pliku' => [null, '--raw-rows-file'],
    'nie JSON' => ['{nie json', 'tablica JSON'],
    'obiekt zamiast tablicy' => ['{"a":1}', 'tablica JSON'],
    'pusty plik' => ['', 'rozmiar pliku'],
    'pusta tablica' => ['[]', 'tablica JSON'],
    'pusta tablica ze spacją' => ['[ ]', 'tablica JSON'],
    'wiersz nie obiekt' => ['[[1,2]]', 'nie jest obiektem'],
    'brak kolumny data_json' => ['[{"product_id":1}]', "kolumny 'data_json'"],
] as $opis => [$content, $expect]) {
    @unlink($bad);
    if ($content !== null) {
        file_put_contents($bad, $content);
    }
    $m = $rfErr($pf, $bad);
    sprawdz("R4 odmowa raw: {$opis}", str_contains($m, $expect) && !str_contains($m, $tmp), $m);
}
file_put_contents($bad, '[{"id":1,"shoper_product_id":2}]');
$m = $rfErr($bad, $rf);
sprawdz('R5 odmowa products: brak kolumny allegro_category_id (flaga w komunikacie, bez ścieżki)', str_contains($m, '--products-rows-file')
    && str_contains($m, "kolumny 'allegro_category_id'") && !str_contains($m, $tmp), $m);
foreach ([$pf, $rf, $bad] as $f) {
    @unlink($f);
}
@rmdir($tmp);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
