<?php
declare(strict_types=1);
/**
 * Testy produkcyjnej ścieżki PDF-FIRST: PdfHttpFetcher (walidacja URL, SSRF — bez sieci), PdftotextExtractor
 * (natywny pdftotext na wygenerowanym PDF; SKIP gdy brak binarki), ShoperAttachmentPdfSource (fake fetch/extract)
 * i integracja z IdentityBatchRunner.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_pdf_source_test.php
 * Binarka pdftotext: zmienna PDFTOTEXT albo C:/Program Files/Git/mingw64/bin/pdftotext.exe, /usr/bin/pdftotext.
 * ZERO sieci: resolver DNS i fetch są wstrzykiwane; PdfHttpFetcher::fetch nie dochodzi do curl w żadnym teście.
 */

require_once __DIR__ . '/../lib/identity/evidence/PdfHttpFetcher.php';
require_once __DIR__ . '/../lib/identity/evidence/PdftotextExtractor.php';
require_once __DIR__ . '/../lib/identity/evidence/ShoperAttachmentPdfSource.php';
require_once __DIR__ . '/../lib/identity/evidence/IdentityBatchRunner.php';

$zaliczone = 0;
$bledy = [];
$pominiete = 0;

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

const HOST = 'www.sklep.example';
const HASH_A = 'f49c63064aa75f96ebea9b01a44bacba';
const HASH_B = 'ad5ac7a8e8b388b0b71825f4d607a4c4';

$noNet = static function (string $host): array {
    throw new RuntimeException('test: resolver nie powinien być wołany');
};

echo "== PdfHttpFetcher::checkUrl (bez sieci)\n";
$f = new PdfHttpFetcher([HOST], 1024 * 1024, 5, 10, $noNet);
foreach ([
    'http' => ['http://' . HOST . '/pl/p/file/a/a.pdf', 'SCHEME_NOT_HTTPS'],
    'file:' => ['file:///etc/passwd', 'SCHEME_NOT_HTTPS'],
    'userinfo' => ['https://u:p@' . HOST . '/x.pdf', 'URL_PARTS_FORBIDDEN'],
    'query' => ['https://' . HOST . '/x.pdf?a=1', 'URL_PARTS_FORBIDDEN'],
    'fragment' => ['https://' . HOST . '/x.pdf#f', 'URL_PARTS_FORBIDDEN'],
    'port 8443' => ['https://' . HOST . ':8443/x.pdf', 'PORT_FORBIDDEN'],
    'host spoza listy' => ['https://evil.example/x.pdf', 'HOST_NOT_ALLOWED'],
    'subdomena' => ['https://cdn.' . HOST . '/x.pdf', 'HOST_NOT_ALLOWED'],
    'host-sufiks' => ['https://' . HOST . '.evil.example/x.pdf', 'HOST_NOT_ALLOWED'],
    'traversal' => ['https://' . HOST . '/pl/../x.pdf', 'PATH_INVALID'],
] as $opis => [$url, $kod]) {
    [$h, $err] = $f->checkUrl($url);
    sprawdz("U1 odmowa: {$opis} -> {$kod}", $h === null && $err === $kod, (string) $err);
}
foreach (['zakodowana kropka %2e' => '/a/%2e%2e/x.pdf', 'zakodowany slash %2F' => '/a%2Fb.pdf', 'zakodowany backslash %5c' => '/a%5cb.pdf',
    'bajt zerowy %00' => '/a%00.pdf', 'niepełne %4' => '/a%4.pdf', 'spacja surowa' => '/a b.pdf',
    'podwójne kodowanie %252e' => '/a/%252e%252e/x.pdf'] as $opis => $path) {
    [$h, $err] = $f->checkUrl('https://' . HOST . $path);
    sprawdz("U1b odmowa ścieżki: {$opis}", $h === null && $err === 'PATH_INVALID', (string) $err);
}
foreach (['nawiasy (Deye)' => '/deyeinverter/2023/07/24/datasheet_sun-(5-25)k-sg01hp3-eu_230724_en.pdf',
    'percent-encoding UTF-8 (Deye)' => '/2022/%E3%80%90b%E3%80%91manual.pdf', 'spacja zakodowana + plus (GoodWe)' => '/Ftp/GW_ET%20PLUS+%20(16A)_Datasheet-EN.pdf'] as $opis => $path) {
    [$h, $err] = $f->checkUrl('https://' . HOST . $path);
    sprawdz("U1c dozwolona ścieżka oficjalnego URL: {$opis}", $h === HOST && $err === null, (string) $err);
}
[$h, $err] = $f->checkUrl('https://WWW.SKLEP.EXAMPLE/pl/p/file/' . HASH_A . '/' . HASH_A . '.pdf');
sprawdz('U2 poprawny URL (host bez rozróżniania wielkości liter) -> host', $h === HOST && $err === null);
sprawdz('U3 fetch odmawia przed DNS dla złego URL', $f->fetch('http://' . HOST . '/x.pdf')['status'] === 'SCHEME_NOT_HTTPS');

echo "== SSRF: adresy niepubliczne\n";
foreach (['10.0.0.1', '127.0.0.1', '169.254.169.254', '192.168.1.1', '172.16.0.1', '100.64.0.1', '0.0.0.0', '224.0.0.1',
    '198.18.0.1', '::1', 'fc00::1', 'fd12::1', 'fe80::1', '::ffff:127.0.0.1', 'ff02::1', 'nie-ip',
    // review N3: forma nieskompresowana / wiodące zera / prefiksy osadzające IPv4
    '0:0:0:0:0:ffff:7f00:1', '0000:0000::ffff:0a00:0001', '64:ff9b::7f00:1', '2002:7f00:1::1', '2001:0:1234::1', 'FEBF::1'] as $ip) {
    sprawdz("S1 niepubliczny: {$ip}", PdfHttpFetcher::isPublicIp($ip) === false);
}
foreach (['8.8.8.8', '185.23.21.1', '2606:4700:4700::1111'] as $ip) {
    sprawdz("S2 publiczny: {$ip}", PdfHttpFetcher::isPublicIp($ip) === true);
}
$priv = new PdfHttpFetcher([HOST], 1024 * 1024, 5, 10, static fn(string $h): array => ['93.184.216.34', '10.0.0.5']);
sprawdz('S3 KTÓRYKOLWIEK adres prywatny -> IP_NOT_PUBLIC (bez połączenia)', $priv->fetch('https://' . HOST . '/a.pdf')['status'] === 'IP_NOT_PUBLIC');
$nodns = new PdfHttpFetcher([HOST], 1024 * 1024, 5, 10, static fn(string $h): array => []);
sprawdz('S4 brak rekordów DNS -> DNS_FAILED', $nodns->fetch('https://' . HOST . '/a.pdf')['status'] === 'DNS_FAILED');
foreach ([[[], 'pusta allowlista'], [['*.sklep.example'], 'wildcard'], [['Sklep.Example'], 'wielkie litery'], [['localhost'], 'bez kropki']] as [$hosts, $opis]) {
    $m = '';
    try {
        new PdfHttpFetcher($hosts, 1024 * 1024, 5, 10, $noNet);
    } catch (InvalidArgumentException $e) {
        $m = $e->getMessage();
    }
    sprawdz("S5 konstruktor odmawia: {$opis}", $m !== '');
}

echo "== PdftotextExtractor\n";
$m = '';
try {
    new PdftotextExtractor(__DIR__ . '/nie-ma-takiego-pdftotext.exe');
} catch (InvalidArgumentException $e) {
    $m = $e->getMessage();
}
sprawdz('X1 brak binarki -> odmowa', $m !== '' && !str_contains($m, 'nie-ma-takiego'), $m);

/** Minimalny poprawny PDF: tekst (Helvetica), każda pozycja listy = osobny wiersz; z policzonym xref. */
function minimalPdf(string|array $lines): string
{
    $lines = (array) $lines;
    $height = max(100, 10 * count($lines) + 20);
    $ops = [];
    foreach ($lines as $l) {
        $ops[] = '(' . addcslashes($l, '()\\') . ') Tj T*';
    }
    $stream = 'BT /F1 6 Tf 8 TL 10 ' . ($height - 15) . ' Td ' . implode(' ', $ops) . ' ET';
    $objs = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 400 ' . $height . '] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        "<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n";
    $off = [];
    foreach ($objs as $i => $o) {
        $off[] = strlen($pdf);
        $pdf .= ($i + 1) . " 0 obj\n" . $o . "\nendobj\n";
    }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 " . (count($objs) + 1) . "\n0000000000 65535 f \n";
    foreach ($off as $o) {
        $pdf .= sprintf("%010d 00000 n \n", $o);
    }

    return $pdf . "trailer\n<< /Size " . (count($objs) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
}

$bin = null;
foreach ([getenv('PDFTOTEXT') ?: null, 'C:/Program Files/Git/mingw64/bin/pdftotext.exe', '/usr/bin/pdftotext', '/usr/local/bin/pdftotext'] as $cand) {
    if (is_string($cand) && is_file($cand)) {
        $bin = $cand;
        break;
    }
}
$tmpBefore = count(glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'idpdf_*') ?: []);
if ($bin === null) {
    $pominiete += 4;
    echo "  SKIP  X2-X5 (brak pdftotext — ustaw PDFTOTEXT)\n";
} else {
    $x = new PdftotextExtractor($bin, 20, 2_000_000);
    $r = $x->extract(minimalPdf('Falownik GoodWe GW12K-ET-20 karta'));
    sprawdz('X2 PDF z tekstem -> OK + kod w tekście', $r['status'] === 'OK' && str_contains((string) $r['text'], 'GW12K-ET-20'), json_encode($r));
    $r = $x->extract("to nie jest pdf\n");
    sprawdz('X3 bajty nie-PDF -> status błędu, text null (nie pusty dokument)', $r['status'] !== 'OK' && $r['text'] === null, json_encode($r));
    $small = new PdftotextExtractor($bin, 20, 10);
    $r = $small->extract(minimalPdf('Falownik GoodWe GW12K-ET-20 karta'));
    sprawdz('X4 limit znaków -> TRUNCATED, <= limit, poprawne UTF-8', $r['status'] === 'TRUNCATED' && strlen((string) $r['text']) <= 10
        && mb_check_encoding((string) $r['text'], 'UTF-8'), json_encode($r));
    // Regresja 2026-09-22: czytanie potoków na Windows zakleszczało się przy dużym wyjściu (proces wisiał bez końca).
    $big = array_map(static fn(int $i): string => sprintf('Linia %05d kod GW%05dK-ET abcdefghij klmnopqrst uvwxyz0123', $i, $i), range(1, 1400));
    $t0 = microtime(true);
    $r = $x->extract(minimalPdf($big));
    $dt = microtime(true) - $t0;
    sprawdz('X6 duże wyjście (>64 KB) bez zakleszczenia: OK w < 20 s', $r['status'] === 'OK' && strlen((string) $r['text']) > 65536 && $dt < 20,
        $r['status'] . ' ' . strlen((string) $r['text']) . 'B ' . round($dt, 1) . 's');
    // pdfnorm-v2: kod złamany w komórce na dwie linie -> sklejony i DOPISANY (tylko gdy joinTableCells=true)
    $split = minimalPdf(['SUN-12K-SG05', 'LP3-EU-SM2']);
    $plain = $x->extract($split);
    $joinX = new PdftotextExtractor($bin, 20, 2_000_000, true);
    $cells = $joinX->extract($split);
    sprawdz('X7 bez sklejania: pełnego kodu brak; ze sklejaniem: kod dopisany, joined>=1', !str_contains((string) $plain['text'], 'SUN-12K-SG05LP3-EU-SM2')
        && $plain['joined'] === 0 && str_contains((string) $cells['text'], 'SUN-12K-SG05LP3-EU-SM2') && $cells['joined'] >= 1, json_encode($cells));
    $tmpAfter = count(glob(sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'idpdf_*') ?: []);
    sprawdz('X5 pliki tymczasowe usunięte (bez przyrostu idpdf_* w temp)', $tmpAfter <= $tmpBefore, "{$tmpBefore} -> {$tmpAfter}");
}

echo "== PdfHttpFetcher: opcje curl (statycznie — ścieżka sieciowa nie jest wykonywana w testach)\n";
$fsrc = (string) file_get_contents(__DIR__ . '/../lib/identity/evidence/PdfHttpFetcher.php');
foreach ([
    'bez redirectów' => 'CURLOPT_FOLLOWLOCATION => false', 'tylko https' => 'CURLOPT_PROTOCOLS => CURLPROTO_HTTPS',
    'redirect-protocols https' => 'CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS', 'weryfikacja certyfikatu' => 'CURLOPT_SSL_VERIFYPEER => true',
    'weryfikacja hosta' => 'CURLOPT_SSL_VERIFYHOST => 2', 'pin DNS' => 'CURLOPT_RESOLVE => [$pinEntry]',
    'kontrola setopt' => 'curl_setopt_array($ch, $opts) !== true', 'stop na 403' => "\$res('FORBIDDEN', \$http)",
] as $opis => $needle) {
    sprawdz("F1 {$opis}", str_contains($fsrc, $needle), $needle);
}
sprawdz('F2 żadnego włączenia redirectów / wyłączenia TLS', preg_match('/FOLLOWLOCATION\s*=>\s*true|VERIFYPEER\s*=>\s*(false|0)|VERIFYHOST\s*=>\s*[01]\b/', $fsrc) !== 1
    && substr_count($fsrc, 'curl_init(') === 1);

echo "== ShoperAttachmentPdfSource\n";
function plikApi(int $id, string $fileName, string $class = 'PDF', ?int $active = 1, ?int $size = 100): array
{
    return ['file_id' => $id, 'translation_id' => 900 + $id, 'file_name' => $fileName, 'name' => 'karta.pdf', 'file_size' => $size,
        'active' => $active, 'type' => 0, 'pdf_class' => $class];
}

/** Fake fetch: mapa URL -> odpowiedź; zapis wywołań. */
function fakeFetch(array $map, array &$calls): callable
{
    return static function (string $url) use ($map, &$calls): array {
        $calls[] = $url;
        $r = $map[$url] ?? ['status' => 'HTTP_NOT_200', 'http_code' => 404];
        $b = $r['bytes'] ?? null;

        return $r + ['http_code' => 200, 'bytes' => $b, 'sha256' => $b !== null ? hash('sha256', $b) : null, 'size' => $b !== null ? strlen($b) : 0];
    };
}

$pdfA = '%PDF-1.4 ' . str_repeat('a', 91);   // 100 bajtów
$pdfB = '%PDF-1.4 ' . str_repeat('b', 91);
$urlA = 'https://' . HOST . '/pl/p/file/' . HASH_A . '/' . HASH_A . '.pdf';
$urlB = 'https://' . HOST . '/pl/p/file/' . HASH_B . '/' . HASH_B . '.pdf';
$texts = [$pdfA => 'Falownik GoodWe GW12K-ET-20 karta', $pdfB => 'Instrukcja montazu'];
$extract = static fn(string $b): array => ['status' => 'OK', 'text' => $texts[$b] ?? ''];
$sleeps = [];
$sleep = static function (int $ms) use (&$sleeps): void {
    $sleeps[] = $ms;
};

$src = new ShoperAttachmentPdfSource([], 'https://' . HOST, static fn(string $u): array => [], $extract, $sleep);
sprawdz('A1 fileUrl: 32 hex (kształt LIVE) -> URL storefrontu', $src->fileUrl(HASH_A) === $urlA);
foreach (['z .pdf' => HASH_A . '.pdf', 'wielkie litery' => strtoupper(HASH_A), '31 znaków' => substr(HASH_A, 1), 'ścieżka' => '../' . HASH_A,
    'nie-hex' => str_repeat('g', 32), 'pusty' => ''] as $opis => $fn) {
    sprawdz("A2 fileUrl odmawia: {$opis}", $src->fileUrl($fn) === null);
}
foreach (['http://' . HOST, 'https://' . HOST . '/sciezka', 'https://' . HOST . '?q'] as $bad) {
    $m = '';
    try {
        new ShoperAttachmentPdfSource([], $bad, static fn(string $u): array => [], $extract, $sleep);
    } catch (InvalidArgumentException $e) {
        $m = $e->getMessage();
    }
    sprawdz("A3 storefront odrzucony: {$bad}", $m !== '');
}

$calls = [];
$files = [100 => [plikApi(2, HASH_A), plikApi(69, HASH_B), plikApi(70, str_repeat('c', 32), 'NOT_PDF'), plikApi(71, str_repeat('d', 32), 'PDF', 0),
    plikApi(72, str_repeat('e', 32), 'UNKNOWN'), plikApi(73, 'plik.pdf')]];
$src = new ShoperAttachmentPdfSource($files, 'https://' . HOST, fakeFetch([$urlA => ['status' => 'OK', 'bytes' => $pdfA],
    $urlB => ['status' => 'OK', 'bytes' => $pdfB]], $calls), $extract, $sleep, 1500);
$sleeps = [];
$docs = $src->documentsFor(['id' => 1, 'shoper_product_id' => 100]);
sprawdz('A4 tylko PDF + active=1 z poprawnym file_name: 2 pobrania (NOT_PDF/nieaktywny/UNKNOWN pominięte)', $calls === [$urlA, $urlB], json_encode($calls));
sprawdz('A5 throttle przed każdym pobraniem poza pierwszym', $sleeps === [1500], json_encode($sleeps));
sprawdz('A6 dokumenty: supplier_attachment, hash = sha256 bajtów, final_url = source_url, official null', count($docs) === 2
    && $docs[0]['source_type'] === 'supplier_attachment' && $docs[0]['document_hash'] === hash('sha256', $pdfB)
    && $docs[0]['final_url'] === $docs[0]['source_url'] && $docs[0]['is_official_source'] === null, json_encode($docs));
sprawdz('A7 dokumenty posortowane po source_url (determinizm)', strcmp($docs[0]['source_url'], $docs[1]['source_url']) < 0);
$log = $src->log();
sprawdz('A8 log: plik o nieoczekiwanym file_name -> FILE_NAME_UNEXPECTED bez requestu', in_array('FILE_NAME_UNEXPECTED', array_column($log, 'fetch'), true)
    && count($calls) === 2);
sprawdz('A9 log bez treści dokumentu', !str_contains(json_encode($log), 'GoodWe'));
sprawdz('A10 produkt bez plików -> 0 dokumentów, 0 requestów', $src->documentsFor(['id' => 2, 'shoper_product_id' => 555]) === [] && count($calls) === 2);

$calls = [];
$src = new ShoperAttachmentPdfSource([100 => [plikApi(2, HASH_A, 'PDF', 1, 999)]], 'https://' . HOST,
    fakeFetch([$urlA => ['status' => 'OK', 'bytes' => $pdfA]], $calls), $extract, $sleep);
$d = $src->documentsFor(['id' => 1, 'shoper_product_id' => 100]);
sprawdz('A11 rozmiar != file_size z API -> SIZE_MISMATCH, tekst pusty, bez hasha', $d[0]['text'] === '' && $d[0]['document_hash'] === null
    && $src->log()[0]['fetch'] === 'SIZE_MISMATCH');
$calls = [];
$src = new ShoperAttachmentPdfSource([100 => [plikApi(2, HASH_A)]], 'https://' . HOST,
    fakeFetch([$urlA => ['status' => 'NOT_PDF_MAGIC', 'http_code' => 200]], $calls), $extract, $sleep);
$d = $src->documentsFor(['id' => 1, 'shoper_product_id' => 100]);
sprawdz('A12 błąd pobrania -> dokument z URL, bez tekstu i hasha (acquirer: UNAVAILABLE)', count($d) === 1 && $d[0]['text'] === ''
    && $d[0]['document_hash'] === null && $d[0]['source_url'] === $urlA);
$okFetch = static fn(string $u): array => ['status' => 'OK', 'http_code' => 200, 'bytes' => $pdfA, 'sha256' => hash('sha256', $pdfA), 'size' => 100];
$src = new ShoperAttachmentPdfSource([100 => array_map(static fn(int $i): array => plikApi($i, sprintf('%032x', $i)), range(1, 8))],
    'https://' . HOST, $okFetch, $extract, $sleep, 0, 3);
sprawdz('A13 limit dokumentów per produkt (3 z 8)', count($src->documentsFor(['id' => 1, 'shoper_product_id' => 100])) === 3);

// review: blokada WAF z kodem != 200 / seria błędów nie może ciągnąć dalszych GET-ów
$calls = [];
$seq = static function (array $statuses) use (&$calls): callable {
    return static function (string $url) use (&$statuses, &$calls): array {
        $calls[] = $url;
        $st = array_shift($statuses) ?? 'OK';

        return ['status' => $st, 'http_code' => $st === 'OK' ? 200 : 503, 'bytes' => $st === 'OK' ? '%PDF-1.4 ' . str_repeat('a', 91) : null,
            'sha256' => null, 'size' => $st === 'OK' ? 100 : 0];
    };
};
$eight = [100 => array_map(static fn(int $i): array => plikApi($i, sprintf('%032x', $i)), range(1, 5)), 200 => [plikApi(9, sprintf('%032x', 9))]];
$haltMsg = static function (ShoperAttachmentPdfSource $s, int $sid): string {
    try {
        $s->documentsFor(['id' => $sid, 'shoper_product_id' => $sid]);
    } catch (ShoperAttachmentSourceHaltedException $e) {
        return $e->getMessage();
    }

    return '';
};
$calls = [];
$src = new ShoperAttachmentPdfSource($eight, 'https://' . HOST, $seq(['FORBIDDEN']), $extract, $sleep, 0, 5);
sprawdz('A15 403 (FORBIDDEN) -> zatrzymanie po pierwszym pliku', $haltMsg($src, 100) !== '' && $src->halted() === 'FORBIDDEN' && count($calls) === 1);
$calls = [];
$src = new ShoperAttachmentPdfSource($eight, 'https://' . HOST, $seq(['HTTP_NOT_200', 'HTTP_NOT_200', 'HTTP_NOT_200']), $extract, $sleep, 0, 5);
sprawdz('A16 3 nieudane pobrania z rzędu -> CONSECUTIVE_FAILURES, zero kolejnych requestów', $haltMsg($src, 100) !== ''
    && $src->halted() === 'CONSECUTIVE_FAILURES' && count($calls) === 3 && $haltMsg($src, 200) !== '' && count($calls) === 3);
// run B+C (review kodu REQUIRED 2): 404 / nie-PDF = błąd dokumentu (host odpowiedział) — nie zatrzymuje źródła
$calls = [];
$gone = static function (string $url) use (&$calls): array {
    $calls[] = $url;

    return ['status' => count($calls) % 2 === 0 ? 'NOT_PDF_MAGIC' : 'HTTP_NOT_200', 'http_code' => count($calls) % 2 === 0 ? 200 : 404,
        'bytes' => null, 'sha256' => null, 'size' => 0];
};
$src = new ShoperAttachmentPdfSource($eight, 'https://' . HOST, $gone, $extract, $sleep, 0, 5);
sprawdz('A16b 5 x (404 / nie-PDF) -> źródło NIE zatrzymane, 5 dokumentów bez tekstu, kolejny produkt sprawdzany', $haltMsg($src, 100) === ''
    && $src->halted() === null && count($calls) === 5 && $haltMsg($src, 200) === '' && count($calls) === 6);
$calls = [];
$src = new ShoperAttachmentPdfSource($eight, 'https://' . HOST, $seq(['HTTP_NOT_200', 'HTTP_NOT_200', 'OK', 'HTTP_NOT_200', 'HTTP_NOT_200']),
    $extract, $sleep, 0, 5);
sprawdz('A17 sukces zeruje licznik (2 błędy, OK, 2 błędy -> bez zatrzymania)', $haltMsg($src, 100) === '' && $src->halted() === null && count($calls) === 5);
$calls = [];
$src = new ShoperAttachmentPdfSource($eight, 'https://' . HOST, $seq(['SERVICE_UNAVAILABLE']), $extract, $sleep, 0, 5);
sprawdz('A18 503 (SERVICE_UNAVAILABLE) -> zatrzymanie po pierwszym pliku (review NB-5)', $haltMsg($src, 100) !== ''
    && $src->halted() === 'SERVICE_UNAVAILABLE' && count($calls) === 1);

foreach (['RATE_LIMITED', 'BLOCKED_HTML'] as $stop) {
    $calls = [];
    $src = new ShoperAttachmentPdfSource([100 => [plikApi(2, HASH_A), plikApi(69, HASH_B)], 200 => [plikApi(3, str_repeat('1', 32))]],
        'https://' . HOST, fakeFetch([$urlA => ['status' => $stop, 'http_code' => 429]], $calls), $extract, $sleep);
    $m1 = '';
    try {
        $src->documentsFor(['id' => 1, 'shoper_product_id' => 100]);
    } catch (ShoperAttachmentSourceHaltedException $e) {
        $m1 = $e->getMessage();
    }
    $m2 = '';
    try {
        $src->documentsFor(['id' => 2, 'shoper_product_id' => 200]);
    } catch (ShoperAttachmentSourceHaltedException $e) {
        $m2 = $e->getMessage();
    }
    sprawdz("A14 {$stop} -> zatrzymanie: wyjątek, zero kolejnych requestów (także dla innych produktów)", $m1 !== '' && $m2 !== ''
        && count($calls) === 1 && $src->halted() === $stop, json_encode($calls));
}

echo "== integracja z IdentityBatchRunner\n";
$calls = [];
$src = new ShoperAttachmentPdfSource([100 => [plikApi(2, HASH_A)], 200 => [plikApi(69, HASH_B)]], 'https://' . HOST,
    fakeFetch([$urlA => ['status' => 'OK', 'bytes' => $pdfA], $urlB => ['status' => 'OK', 'bytes' => $pdfB]], $calls), $extract, $sleep);
$cand = static fn(string $key): array => ['candidate_source' => 'name_token', 'candidate_code' => $key, 'candidate_key' => $key,
    'raw_value' => $key, 'rejection_reason' => null];
$run = IdentityBatchRunner::run(
    [['id' => 1, 'shoper_product_id' => 100], ['id' => 2, 'shoper_product_id' => 200]],
    $src,
    static fn(array $p): array => [$cand('GW12K-ET-20')],
    '2026-09-22 23:00:00'
);
$by = array_column($run['results'], null, 'product_id');
sprawdz('B1 kod w PDF produktu -> PDF_EXACT_FOUND (fakt tekstowy)', $by[1]['outcome'] === 'PDF_EXACT_FOUND' && $by[1]['found_keys'] === ['name_token:GW12K-ET-20']);
sprawdz('B2 kod nieobecny w PDF -> REVIEW z próbą dokumentu', $by[2]['outcome'] === 'REVIEW' && $by[2]['document_attempts'] === 1);
$calls = [];
$src = new ShoperAttachmentPdfSource([100 => [plikApi(2, HASH_A)], 200 => [plikApi(69, HASH_B)]], 'https://' . HOST,
    fakeFetch([$urlA => ['status' => 'RATE_LIMITED', 'http_code' => 429]], $calls), $extract, $sleep);
$run = IdentityBatchRunner::run([['id' => 1, 'shoper_product_id' => 100], ['id' => 2, 'shoper_product_id' => 200]], $src,
    static fn(array $p): array => [$cand('GW12K-ET-20')], '2026-09-22 23:00:00');
sprawdz('B3 zatrzymanie -> ERROR dla wszystkich kolejnych produktów, 1 request', $run['summary']['ERROR'] === 2 && count($calls) === 1);

echo "\nWYNIK: {$zaliczone} PASS, " . count($bledy) . " FAIL, {$pominiete} SKIP\n";
if ($bledy !== []) {
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
exit(0);
