<?php
declare(strict_types=1);
/**
 * Testy lib/identity/evidence/ShoperProductFilesDiscovery.php (discovery plików produktu w Shoperze).
 *
 * Uruchomienie:  php -d extension=intl tests/identity_shoper_product_files_discovery_test.php
 *
 * ZERO sieci / bazy / config: HTTP podawany jako fake callable. Fixtures są SYNTETYCZNE, w kształcie
 * ze specyfikacji OpenAPI Shopera (listProductFiles / ProductFile, zweryfikowane 2026-09-22);
 * nie zawierają danych z produkcji ani sekretów. Wartość tokenu niżej to atrapa do testu redakcji.
 */

require_once __DIR__ . '/../lib/identity/evidence/ShoperProductFilesDiscovery.php';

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

/** ProductFile w kształcie ze specyfikacji (wszystkie pola jako string). */
function plik(array $over = [], array $drop = []): array
{
    $f = array_merge([
        'active' => '1', 'add_date' => '2024-01-15 12:34:56', 'description' => '', 'file_id' => '11',
        'file_name' => 'ad5ac7a8e8b388b0b71825f4d607a4c4.pdf', 'file_size' => '402472', 'name' => 'Karta-katalogowa.pdf',
        'order' => '1', 'translation_id' => '501', 'type' => '0',
    ], $over);
    foreach ($drop as $k) {
        unset($f[$k]);
    }

    return $f;
}

/** Wynik HttpClient::request dla strony listy. */
function strona(array $list, int $page, int $pages, int $count, array $envOver = []): array
{
    $env = array_merge(['count' => (string) $count, 'pages' => $pages, 'page' => $page, 'list' => $list], $envOver);

    return ['http_code' => 200, 'content_type' => 'application/json', 'raw' => json_encode($env), 'json' => null, 'curl_error' => null];
}

function odmowa(callable $fn): string
{
    try {
        $fn();
    } catch (ShoperProductFilesShapeException | InvalidArgumentException $e) {
        return $e->getMessage();
    }

    return '';
}

/** Fake HTTP: odpowiedzi po kolei, zapis URL-i. */
function fakeHttp(array $responses, array &$urls): callable
{
    return static function (string $url) use (&$responses, &$urls): array {
        $urls[] = $url;
        $r = array_shift($responses);
        if ($r === null) {
            throw new RuntimeException('fake HTTP: brak kolejnej odpowiedzi (nadmiarowy request)');
        }

        return $r;
    };
}

echo "== parseFile: poprawny plik PDF\n";
$f = ShoperProductFilesDiscovery::parseFile(plik());
sprawdz('P1 file_id int', $f['file_id'] === 11);
sprawdz('P2 translation_id int', $f['translation_id'] === 501);
sprawdz('P3 name/file_name zachowane', $f['name'] === 'Karta-katalogowa.pdf' && $f['file_name'] === 'ad5ac7a8e8b388b0b71825f4d607a4c4.pdf');
sprawdz('P4 active=1 type=0 file_size=402472', $f['active'] === 1 && $f['type'] === 0 && $f['file_size'] === 402472);
sprawdz('P5 pdf_class PDF', $f['pdf_class'] === ShoperProductFilesDiscovery::PDF);
sprawdz('P6 metadane bez description/add_date/order', !array_key_exists('description', $f) && !array_key_exists('add_date', $f) && !array_key_exists('order', $f));
$fi = ShoperProductFilesDiscovery::parseFile(plik(['file_id' => 12, 'translation_id' => 502, 'active' => 0, 'type' => 1, 'file_size' => 0]));
sprawdz('P7 liczby jako int też przyjęte (active 0, type 1)', $fi['file_id'] === 12 && $fi['active'] === 0 && $fi['type'] === 1 && $fi['file_size'] === 0);
$fo = ShoperProductFilesDiscovery::parseFile(plik([], ['active', 'type', 'file_size', 'name', 'add_date', 'description', 'order']));
sprawdz('P8 pola opcjonalne nieobecne -> null, klasa z file_name', $fo['active'] === null && $fo['type'] === null && $fo['name'] === null && $fo['pdf_class'] === 'PDF');

echo "== klasyfikacja PDF (konserwatywna)\n";
sprawdz('C1 .PDF wielkie litery -> PDF', ShoperProductFilesDiscovery::classifyPdf('KARTA.PDF', 'abc') === 'PDF');
sprawdz('C2 name .pdf, file_name bez rozszerzenia -> PDF', ShoperProductFilesDiscovery::classifyPdf('x.pdf', 'ad5ac7a8') === 'PDF');
sprawdz('C3 .jpg -> NOT_PDF', ShoperProductFilesDiscovery::classifyPdf('foto.jpg', 'h.jpg') === 'NOT_PDF');
sprawdz('C4 .docx -> NOT_PDF', ShoperProductFilesDiscovery::classifyPdf('instrukcja.docx', 'h') === 'NOT_PDF');
sprawdz('C5 brak rozszerzeń -> UNKNOWN', ShoperProductFilesDiscovery::classifyPdf('karta', 'ad5ac7a8') === 'UNKNOWN');
sprawdz('C6 konflikt pdf vs docx -> UNKNOWN (nie PDF)', ShoperProductFilesDiscovery::classifyPdf('karta.pdf', 'h.docx') === 'UNKNOWN');
sprawdz('C7 „pdf" w środku nazwy -> NOT_PDF', ShoperProductFilesDiscovery::classifyPdf('karta.pdf.zip', 'h') === 'NOT_PDF');
sprawdz('C8 samo „.pdf" (bez nazwy) -> UNKNOWN', ShoperProductFilesDiscovery::classifyPdf('.pdf', 'h') === 'UNKNOWN');
sprawdz('C9 „karta pdf" bez kropki -> UNKNOWN', ShoperProductFilesDiscovery::classifyPdf('karta pdf', 'h') === 'UNKNOWN');
sprawdz('C10 name null + file_name .pdf -> PDF', ShoperProductFilesDiscovery::classifyPdf(null, 'h.pdf') === 'PDF');
sprawdz('C11 parseFile nie-PDF -> NOT_PDF', ShoperProductFilesDiscovery::parseFile(plik(['name' => 'zdjecie.png', 'file_name' => 'h.png']))['pdf_class'] === 'NOT_PDF');
// REQUIRED-3 (review): numer wersji w nazwie wyświetlanej to nie rozszerzenie pliku.
sprawdz('C12 „Karta v1.2" bez rozszerzenia -> UNKNOWN (nie NOT_PDF)', ShoperProductFilesDiscovery::classifyPdf('Karta v1.2', 'ad5ac7a8') === 'UNKNOWN');
sprawdz('C13 „Karta v1.2" + file_name .pdf -> PDF', ShoperProductFilesDiscovery::classifyPdf('Karta v1.2', 'x.pdf') === 'PDF');
sprawdz('C14 „GW12K-ET 2.0" + file_name .pdf -> PDF', ShoperProductFilesDiscovery::classifyPdf('GoodWe GW12K-ET 2.0', 'x.pdf') === 'PDF');
sprawdz('C15 „Instrukcja rev.3" + file_name .docx -> NOT_PDF (docx nadal rozpoznany)', ShoperProductFilesDiscovery::classifyPdf('Instrukcja rev.3', 'x.docx') === 'NOT_PDF');
sprawdz('C16 „karta.v2" (litera+cyfra) nadal traktowane jak rozszerzenie -> NOT_PDF', ShoperProductFilesDiscovery::classifyPdf('karta.v2', 'h') === 'NOT_PDF');

echo "== parseFile: fail-closed na brakujących / nieznanych / złych polach\n";
foreach (ShoperProductFilesDiscovery::REQUIRED_FIELDS as $req) {
    $m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik([], [$req])));
    sprawdz("F1 brak '{$req}' -> odmowa", str_contains($m, "brak wymaganego pola '{$req}'"), $m);
}
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik(['product_id' => '5'])));
sprawdz('F2 nieznane pole product_id -> odmowa (spec nie ma product_id)', str_contains($m, "nieznane pole 'product_id'"), $m);
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik(['url' => 'https://x/y.pdf'])));
sprawdz('F3 nieznane pole url -> odmowa', str_contains($m, "nieznane pole 'url'"), $m);
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik(["zł\nklucz" => 1])));
sprawdz('F4 niedrukowalny klucz nie trafia do komunikatu', str_contains($m, '<niedrukowalny>') && !str_contains($m, "\n"), $m);
// LIVE 2026-09-22 (pierwszy request operatora, HTTP 200): list[0] niesie `date_add` zamiast `add_date` ze spec.
$live = plik([], ['add_date']);
$live['date_add'] = '2025-03-10 09:15:00';
$fl = ['file_id' => null, 'pdf_class' => null];
$m = odmowa(static function () use ($live, &$fl): void {
    $fl = ShoperProductFilesDiscovery::parseFile($live);
});
sprawdz('L1 LIVE kształt z date_add (bez add_date) -> przyjęty, PDF', $m === '' && $fl['file_id'] === 11 && $fl['pdf_class'] === 'PDF'
    && !array_key_exists('date_add', $fl), $m);
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik()));
sprawdz('L2 kształt ze spec (add_date) nadal przyjęty', $m === '', $m);
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(array_merge($live, ['foo' => 'SEKRET-1', 'bar_x' => 'SEKRET-2'])));
sprawdz('L3 wiele nieznanych pól -> wszystkie nazwy w jednym komunikacie, bez wartości', str_contains($m, "nieznane pola 'foo', 'bar_x'")
    && !str_contains($m, 'SEKRET') && !str_contains($m, 'date_add'), $m);
$many = plik();
for ($i = 0; $i < 25; $i++) {
    $many['u' . $i] = 'v';
}
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile($many));
sprawdz('L4 >20 nieznanych pól -> 20 nazw + licznik reszty', str_contains($m, "'u19'") && !str_contains($m, "'u20'") && str_contains($m, '(+5)'), $m);
$urlsL5 = [];
$rL5 = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona([$live], 1, 1, 1)], $urlsL5), BASE, 5, static function (int $ms): void {
}, 0);
sprawdz('L5 fetchAll na stronie w kształcie LIVE -> OK', $rL5['status'] === 'OK' && count($rL5['files']) === 1, (string) json_encode($rL5));
$zle = [
    'file_id abc' => ['file_id' => 'abc'], 'file_id 0' => ['file_id' => '0'], 'file_id ujemny int' => ['file_id' => -3],
    'file_id float' => ['file_id' => 11.0], 'file_id 11 cyfr' => ['file_id' => '12345678901'], 'translation_id pusty' => ['translation_id' => ''],
    'translation_id null' => ['translation_id' => null], 'file_name pusty' => ['file_name' => '  '], 'file_name int' => ['file_name' => 5],
    'name pusty' => ['name' => ''], 'active 2' => ['active' => '2'], 'active tak' => ['active' => 'tak'], 'type x' => ['type' => 'x'],
    'file_size -1' => ['file_size' => '-1'], 'file_name > 255' => ['file_name' => str_repeat('a', 256) . '.pdf'],
];
foreach ($zle as $opis => $over) {
    $m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik($over)));
    sprawdz("F5 {$opis} -> odmowa", $m !== '', 'przyjęto');
}
sprawdz('F6 element-lista -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(['11', '501'])) !== '');
sprawdz('F7 element-string -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::parseFile('plik.pdf')) !== '');
$m = odmowa(static fn() => ShoperProductFilesDiscovery::parseFile(plik(['file_id' => FAKE_TOKEN])));
sprawdz('F8 komunikat nie zawiera wartości pola', $m !== '' && !str_contains($m, FAKE_TOKEN), $m);

echo "== validatePage: bramki strony\n";
$ok = strona([plik()], 1, 1, 1);
$v = ShoperProductFilesDiscovery::validatePage($ok, 1, null);
sprawdz('V0 poprawna strona -> fail null', $v['fail'] === null && is_array($v['json']));
$kody = [
    'CURL_ERROR' => [array_merge($ok, ['curl_error' => 'timeout']), 1, null],
    'RATE_LIMITED' => [array_merge($ok, ['http_code' => 429]), 1, null],
    'HTTP_NOT_200' => [array_merge($ok, ['http_code' => 401, 'raw' => '{"error":"unauthorized"}']), 1, null],
    'BLOCKED_HTML' => [array_merge($ok, ['content_type' => 'text/html', 'raw' => '<html>You have been blocked</html>']), 1, null],
    'BAD_CONTENT_TYPE' => [array_merge($ok, ['content_type' => 'text/html', 'raw' => '<html>x</html>']), 1, null],
    'JSON_INVALID' => [array_merge($ok, ['raw' => 'nie-json']), 1, null],
    'JSON_INVALID (lista)' => [array_merge($ok, ['raw' => '[1,2]']), 1, null],
    'MISSING_COUNT' => [['http_code' => 200, 'content_type' => 'application/json', 'raw' => json_encode(['pages' => 1, 'page' => 1, 'list' => [plik()]])], 1, null],
    'MISSING_PAGES' => [['http_code' => 200, 'content_type' => 'application/json', 'raw' => json_encode(['count' => '1', 'page' => 1, 'list' => [plik()]])], 1, null],
    'MISSING_PAGE' => [['http_code' => 200, 'content_type' => 'application/json', 'raw' => json_encode(['count' => '1', 'pages' => 1, 'list' => [plik()]])], 1, null],
    'MISSING_LIST' => [['http_code' => 200, 'content_type' => 'application/json', 'raw' => json_encode(['count' => '1', 'pages' => 1, 'page' => 1])], 1, null],
    'LIST_NOT_ARRAY' => [strona([], 1, 1, 1, ['list' => 'x']), 1, null],
    'ENVELOPE_NOT_NUMERIC' => [strona([plik()], 1, 1, 1, ['count' => 'jeden']), 1, null],
    'EMPTY_FIRST_PAGE' => [strona([], 1, 0, 0), 1, null],
    'EMPTY_PAGE' => [strona([], 2, 2, 60), 2, 2],
    'INVALID_PAGES' => [strona([plik()], 1, 0, 1), 1, null],
    'PAGE_MISMATCH' => [strona([plik()], 2, 3, 120), 1, null],
    'PAGES_CHANGED' => [strona([plik()], 2, 4, 120), 2, 3],
    'PAGE_OVERSIZE' => [strona(array_fill(0, 51, plik()), 1, 1, 51), 1, null],
];
foreach ($kody as $kod => [$res, $page, $exp]) {
    $got = ShoperProductFilesDiscovery::validatePage($res, $page, $exp)['fail'];
    $oczek = explode(' ', $kod)[0];
    sprawdz("V {$kod}", $got === $oczek, (string) $got);
}

echo "== pageUrl: tylko https, bez userinfo; limit=50\n";
$u = ShoperProductFilesDiscovery::pageUrl(BASE . '/', 3);
sprawdz('U1 ścieżka + limit=50 + page=3', $u === BASE . '/webapi/rest/product-files?limit=50&page=3', $u);
foreach (['http://sklep.example.test', 'https://user:haslo@sklep.example.test', 'https://sklep.example.test/?a=1', 'ftp://sklep.example.test', ''] as $zly) {
    $m = odmowa(static fn() => ShoperProductFilesDiscovery::pageUrl($zly, 1));
    sprawdz("U2 odmowa base_url '" . substr($zly, 0, 12) . "…' bez ujawnienia wartości", $m !== '' && ($zly === '' || !str_contains($m, $zly)), $m);
}
sprawdz('U3 page 0 -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::pageUrl(BASE, 0)) !== '');

echo "== translationMap (RAW src_shoper_products)\n";
$raw = [
    ['product_id' => 6867, 'data_json' => json_encode(['translations' => ['pl_PL' => ['translation_id' => '9001', 'product_id' => '6867']]])],
    ['product_id' => '6509', 'data_json' => ['translations' => ['pl_PL' => ['translation_id' => '9002', 'product_id' => '6509'], 'en_GB' => ['translation_id' => '9003', 'product_id' => '6509']]]],
];
$map = ShoperProductFilesDiscovery::translationMap($raw);
sprawdz('T1 mapa translation_id -> product_id (także wiele języków)', $map === [9001 => 6867, 9002 => 6509, 9003 => 6509], json_encode($map));
$m = odmowa(static fn() => ShoperProductFilesDiscovery::translationMap([['product_id' => 1, 'data_json' => json_encode(['translations' => ['pl_PL' => ['translation_id' => '5', 'product_id' => '2']]])]]));
sprawdz('T2 translations.product_id != wiersz -> odmowa', str_contains($m, 'niezgodne'), $m);
$m = odmowa(static fn() => ShoperProductFilesDiscovery::translationMap([
    ['product_id' => 1, 'data_json' => json_encode(['translations' => ['pl_PL' => ['translation_id' => '5', 'product_id' => '1']]])],
    ['product_id' => 2, 'data_json' => json_encode(['translations' => ['pl_PL' => ['translation_id' => '5', 'product_id' => '2']]])],
]));
sprawdz('T3 ten sam translation_id u dwóch produktów -> odmowa', str_contains($m, 'dwóch produktów'), $m);
sprawdz('T4 brak translations -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::translationMap([['product_id' => 1, 'data_json' => '{"name":"x"}']])) !== '');
sprawdz('T5 data_json nie-JSON -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::translationMap([['product_id' => 1, 'data_json' => 'x']])) !== '');
sprawdz('T6 brak translation_id -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::translationMap([['product_id' => 1, 'data_json' => json_encode(['translations' => ['pl_PL' => ['product_id' => '1']]])]])) !== '');
sprawdz('T7 wiersz bez product_id -> odmowa', odmowa(static fn() => ShoperProductFilesDiscovery::translationMap([['data_json' => '{}']])) !== '');

echo "== attribute + summarize: bez plików / nie-PDF / wiele PDF / nieaktywne / nieprzypisane\n";
$files = array_map([ShoperProductFilesDiscovery::class, 'parseFile'], [
    plik(['file_id' => '30', 'translation_id' => '9001', 'name' => 'b.pdf']),
    plik(['file_id' => '10', 'translation_id' => '9001', 'name' => 'a.pdf']),
    plik(['file_id' => '20', 'translation_id' => '9001', 'name' => 'c.PDF', 'active' => '0']),
    plik(['file_id' => '40', 'translation_id' => '9002', 'name' => 'foto.jpg', 'file_name' => 'h.jpg']),
    plik(['file_id' => '50', 'translation_id' => '9002', 'name' => 'gpsr.pdf', 'type' => '1']),
    plik(['file_id' => '60', 'translation_id' => '7777', 'name' => 'sierota.pdf']),
    plik(['file_id' => '70', 'translation_id' => '9004', 'name' => 'tylko.docx', 'file_name' => 'h.docx']),
    plik(['file_id' => '80', 'translation_id' => '9005', 'name' => 'niewiadomo', 'file_name' => 'h']),
]);
$map2 = [9001 => 6867, 9002 => 6509, 9004 => 7000, 9005 => 7100];
$att = ShoperProductFilesDiscovery::attribute($files, $map2);
sprawdz('A1 produkty rosnąco', array_keys($att['by_product']) === [6509, 6867, 7000, 7100], json_encode(array_keys($att['by_product'])));
sprawdz('A2 pliki produktu rosnąco po file_id', array_column($att['by_product'][6867], 'file_id') === [10, 20, 30]);
sprawdz('A3 translation_id spoza RAW -> unmapped (nie przypisany)', array_column($att['unmapped'], 'file_id') === [60]);
$shuffled = array_reverse($files);
sprawdz('A4 determinizm: odwrócone wejście -> identyczny wynik', ShoperProductFilesDiscovery::attribute($shuffled, $map2) === $att);

$s = ShoperProductFilesDiscovery::summarize($att['by_product'], [6867, 6509, 7000, 7100, 8000, 8000]);
sprawdz('S1 products_checked (unikalne) = 5', $s['products_checked'] === 5, (string) $s['products_checked']);
sprawdz('S2 products_with_any_file = 4 (8000 bez plików)', $s['products_with_any_file'] === 4);
sprawdz('S3 products_with_pdf = 2 (6867 trzy PDF, 6509 jeden)', $s['products_with_pdf'] === 2);
sprawdz('S4 products_with_active_pdf = 2', $s['products_with_active_pdf'] === 2);
sprawdz('S5 histogram: pdf_1=1, pdf_2=0, pdf_3plus=1', $s['products_pdf_1'] === 1 && $s['products_pdf_2'] === 0 && $s['products_pdf_3plus'] === 1);
sprawdz('S6 pdf_files=4 (aktywne 3, nieaktywne 1)', $s['pdf_files'] === 4 && $s['pdf_files_active'] === 3 && $s['pdf_files_inactive'] === 1);
sprawdz('S7 not_pdf=2 (jpg, docx), unknown=1', $s['not_pdf_files'] === 2 && $s['unknown_class_files'] === 1);
sprawdz('S8 safety_type_files=1, files_total=7 (sierota poza zakresem)', $s['safety_type_files'] === 1 && $s['files_total'] === 7);
$s0 = ShoperProductFilesDiscovery::summarize($att['by_product'], [8000]);
sprawdz('S9 produkt bez plików -> zero wszędzie poza checked', $s0['products_checked'] === 1 && $s0['files_total'] === 0 && $s0['products_with_pdf'] === 0);
$sOnlyInactive = ShoperProductFilesDiscovery::summarize(
    ShoperProductFilesDiscovery::attribute([ShoperProductFilesDiscovery::parseFile(plik(['active' => '0']))], [501 => 1])['by_product'],
    [1]
);
sprawdz('S10 tylko nieaktywny PDF -> with_pdf=1, with_active_pdf=0', $sOnlyInactive['products_with_pdf'] === 1 && $sOnlyInactive['products_with_active_pdf'] === 0);

echo "== fetchAll: paginacja, throttle, kontrola count, fail-closed\n";
$urls = [];
$sleeps = [];
$sleep = static function (int $ms) use (&$sleeps): void {
    $sleeps[] = $ms;
};
$p1 = array_map(static fn(int $i) => plik(['file_id' => (string) (100 + $i), 'translation_id' => (string) (9000 + $i)]), range(0, 49));
$p2 = array_map(static fn(int $i) => plik(['file_id' => (string) (200 + $i), 'translation_id' => (string) (9100 + $i)]), range(0, 49));
$p3 = [plik(['file_id' => '5', 'translation_id' => '9999'])];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 3, 101), strona($p2, 2, 3, 101), strona($p3, 3, 3, 101)], $urls), BASE, 10, $sleep, 1500);
sprawdz('R1 status OK, 101 plików, 3 strony', $r['status'] === 'OK' && count($r['files']) === 101 && $r['pages_fetched'] === 3, $r['status']);
sprawdz('R2 URL-e: limit=50, page=1..3', $urls === [
    BASE . '/webapi/rest/product-files?limit=50&page=1', BASE . '/webapi/rest/product-files?limit=50&page=2', BASE . '/webapi/rest/product-files?limit=50&page=3',
], json_encode($urls));
sprawdz('R3 throttle 1500 ms między stronami (2 przerwy, nie przed pierwszą)', $sleeps === [1500, 1500], json_encode($sleeps));
sprawdz('R4 pliki posortowane po file_id (5 pierwszy)', $r['files'][0]['file_id'] === 5 && $r['files'][100]['file_id'] === 249);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 3, 101), strona($p2, 2, 3, 101)], $urls), BASE, 2, $sleep, 0);
sprawdz('R5 HARD_CAP przy max_pages=2 z 3 stron, bez 3. requestu i bez plików', $r['status'] === 'HARD_CAP' && count($urls) === 2 && $r['files'] === []);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 2, 60), strona([plik(['file_id' => '999'])], 2, 2, 60)], $urls), BASE, 5, $sleep, 0);
sprawdz('R6 COUNT_MISMATCH (51 != 60) -> brak liczb', $r['status'] === 'COUNT_MISMATCH' && $r['files'] === [], $r['status']);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 2, 51), strona([plik(['file_id' => '100'])], 2, 2, 51)], $urls), BASE, 5, $sleep, 0);
sprawdz('R7 DUPLICATE_FILE_ID między stronami', $r['status'] === 'DUPLICATE_FILE_ID' && $r['detail'] === 'file_id=100', (string) $r['detail']);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 2, 51), strona([plik(['file_id' => '999', 'nowe_pole' => 'x'])], 2, 2, 51)], $urls), BASE, 5, $sleep, 0);
sprawdz('R8 SHAPE_INVALID w połowie -> zero częściowych wyników', $r['status'] === 'SHAPE_INVALID' && $r['files'] === [] && $r['fail_page'] === 2, (string) $r['detail']);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 2, 51), strona([plik(['file_id' => '999'])], 2, 3, 51)], $urls), BASE, 5, $sleep, 0);
sprawdz('R9 PAGES_CHANGED w trakcie -> bez częściowych plików, fail_page=2', $r['status'] === 'PAGES_CHANGED' && $r['files'] === [] && $r['fail_page'] === 2);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 2, 51), strona([plik(['file_id' => '999'])], 2, 2, 52)], $urls), BASE, 5, $sleep, 0);
sprawdz('R10 COUNT_CHANGED w trakcie -> bez częściowych plików, fail_page=2', $r['status'] === 'COUNT_CHANGED' && $r['files'] === [] && $r['fail_page'] === 2);

// REQUIRED-1 (review): strona 1 poprawna (50 plików), strona 2 = błąd HTTP -> fail-closed, zero plików ze strony 1.
$urls = [];
$http500 = ['http_code' => 500, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null, 'raw' => '{"error":"x"}'];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona($p1, 1, 2, 51), $http500], $urls), BASE, 5, $sleep, 0);
sprawdz('R12 błąd HTTP na stronie 2 -> HTTP_NOT_200, files=[] (nie 50 ze strony 1), fail_page=2', $r['status'] === 'HTTP_NOT_200' && $r['files'] === [] && $r['fail_page'] === 2 && count($urls) === 2, $r['status']);

$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona([], 1, 0, 0)], $urls), BASE, 5, $sleep, 0);
sprawdz('R11 pusta pierwsza strona -> EMPTY_FIRST_PAGE (nie „0 plików")', $r['status'] === 'EMPTY_FIRST_PAGE' && $r['count_reported'] === null);

echo "== brak sekretów w wyniku / błędach\n";
$echo401 = ['http_code' => 401, 'content_type' => 'application/json', 'curl_error' => null, 'json' => null,
    'raw' => json_encode(['error' => 'invalid token Bearer ' . FAKE_TOKEN, 'client' => FAKE_CLIENT])];
$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([$echo401], $urls), BASE, 5, $sleep, 0);
$dump = json_encode($r);
sprawdz('X1 401 -> HTTP_NOT_200 z http_code', $r['status'] === 'HTTP_NOT_200' && $r['http_code'] === 401);
sprawdz('X2 wynik nie zawiera tokenu, client_id ani base_url', !str_contains($dump, FAKE_TOKEN) && !str_contains($dump, FAKE_CLIENT) && !str_contains($dump, 'sklep.example'), $dump);
$urls = [];
$r = ShoperProductFilesDiscovery::fetchAll(fakeHttp([strona([plik(['file_id' => FAKE_TOKEN])], 1, 1, 1)], $urls), BASE, 5, $sleep, 0);
sprawdz('X3 SHAPE_INVALID detail bez wartości pola', $r['status'] === 'SHAPE_INVALID' && !str_contains((string) $r['detail'], FAKE_TOKEN), (string) $r['detail']);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
