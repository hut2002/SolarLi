<?php
declare(strict_types=1);

/**
 * Błąd kształtu danych discovery plików produktu (odpowiedź Shoper product-files albo RAW
 * src_shoper_products.translations). Komunikat niesie WYŁĄCZNIE nazwy pól / identyfikatory
 * liczbowe / kody — nigdy wartości tekstowych z odpowiedzi ani nagłówków.
 */
final class ShoperProductFilesShapeException extends RuntimeException
{
}

/**
 * Discovery plików przypiętych do produktów w Shoperze (zasób REST `product-files`) — etap
 * PDF-FIRST przed produkcyjnym PdfEvidenceSource. Ten moduł NIE pobiera zawartości plików, NIE
 * buduje URL-i do pobrania, NIE pisze do bazy ani API i NIE ocenia MPN. Odpowiada wyłącznie na
 * pytanie „który produkt ma jaki plik i czy wygląda on na PDF", z metadanymi potrzebnymi później.
 *
 * KSZTAŁT API (zweryfikowany 2026-09-22 z oficjalnej specyfikacji OpenAPI Shopera,
 * developers.shoper.pl/openapi/openapi.yml, operationId listProductFiles, schema ProductFile):
 *   GET /webapi/rest/product-files?limit=<1..50>&page=<>=1>, scope products_read
 *   200: {count: string ^[0-9]+$, pages: int, page: int, list: ProductFile[]}
 *   ProductFile: active "0"|"1", add_date, description, file_id ^[0-9]+$, file_name ("unique filename"),
 *                file_size ^[0-9]+$, name ("filename"), order ^[0-9]+$, translation_id ^[0-9]+$
 *                („product translation identifier"), type ^[0-9]+$ (0 = zwykły plik, 1 = bezpieczeństwo produktu).
 *   ProductFile NIE ma product_id: plik wiąże się z produktem WYŁĄCZNIE przez translation_id, a para
 *   (translation_id, product_id) żyje w Product.translations.<lang> — u nas w src_shoper_products.data_json
 *   (LIVE 2026-09-22: 857/857 wierszy, 1 język pl_PL, translation_id unikalne, product_id zgodne).
 *   Specyfikacja to dokumentacja, nie odpowiedź runtime — pierwszy LIVE request (bramka 8) weryfikuje
 *   kształt; każda niezgodność = fail-closed tutaj, nie cicha adaptacja.
 *   DRYF SPEC vs LIVE (2026-09-22, pierwszy LIVE request operatora, HTTP 200): list[0] niesie `date_add`,
 *   którego schema ProductFile nie zna (spec: `add_date`; ta sama spec używa `date_add` w innych schematach).
 *   Obie nazwy są na liście znanych pól; żadna nie jest czytana (data dodania nie jest potrzebna).
 *
 * FAIL-CLOSED: nieznane pole pliku, brak pola wymaganego, zły typ, kolizja translation_id, niespójna
 * paginacja, niezgodny `count` -> wyjątek / kod błędu. Żadnego zgadywania wartości.
 * PDF KONSERWATYWNIE: rozszerzenie z `name` i `file_name`; PDF tylko gdy każde obecne rozszerzenie = pdf;
 * konflikt albo brak rozszerzenia = UNKNOWN (nie PDF). Magiczne bajty %PDF- sprawdza dopiero przyszły
 * PdfEvidenceSource po pobraniu (poza tym etapem).
 * DETERMINIZM: produkty rosnąco po shoper_product_id, pliki rosnąco po file_id.
 *
 * Walidacja strony odwzorowuje bramki fetcherów cron/shoper_fetch_product_images.php
 * (shoper_images_validate_page) — tamtej funkcji nie da się dołączyć, bo plik crona wykonuje się przy
 * require; kolejność i kody błędów są celowo te same.
 */
final class ShoperProductFilesDiscovery
{
    public const ENDPOINT_PATH = '/webapi/rest/product-files';

    /** Maksimum `limit` wg specyfikacji (default 50, maximum 50). */
    public const PAGE_LIMIT = 50;

    public const PDF = 'PDF';
    public const NOT_PDF = 'NOT_PDF';
    public const UNKNOWN = 'UNKNOWN';

    /**
     * Pola ProductFile ze specyfikacji + `date_add` potwierdzone w odpowiedzi LIVE (dryf spec, nagłówek);
     * każde inne pole = fail-closed (zmiana kształtu API).
     */
    public const KNOWN_FIELDS = [
        'active', 'add_date', 'date_add', 'description', 'file_id', 'file_name', 'file_size', 'name', 'order', 'translation_id', 'type',
    ];

    /** Bez tych pól pliku nie da się jednoznacznie zidentyfikować ani przypisać do produktu. */
    public const REQUIRED_FIELDS = ['file_id', 'translation_id', 'file_name'];

    private const MAX_ID_DIGITS = 10;
    private const MAX_NAME_LEN = 255;

    /**
     * URL strony listy. base_url musi być https bez userinfo (token szedłby inaczej plaintextem / wyciekał
     * w logach) — fail-closed, bez wypisywania wartości base_url.
     */
    public static function pageUrl(string $baseUrl, int $page): string
    {
        if ($page < 1) {
            throw new InvalidArgumentException('page musi być >= 1');
        }
        $base = rtrim($baseUrl, '/');
        if (preg_match('#^https://[A-Za-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._~/-]*)?$#', $base) !== 1) {
            throw new InvalidArgumentException('shoper.base_url musi mieć postać https://host[/ścieżka] (bez userinfo, query i fragmentu)');
        }

        return $base . self::ENDPOINT_PATH . '?' . http_build_query(['limit' => self::PAGE_LIMIT, 'page' => $page]);
    }

    /**
     * Bramki jednej strony (fail-closed). Wejście = wynik HttpClient::request. Zwraca
     * ['fail' => kod|null, 'json' => tablica|null]. HTTP 200 nie oznacza sukcesu (strona WAF bywa 200 + HTML).
     *
     * @param array<string, mixed> $res
     * @return array{fail: ?string, json: ?array<string, mixed>}
     */
    public static function validatePage(array $res, int $page, ?int $expectedPages): array
    {
        $fail = static fn(string $code): array => ['fail' => $code, 'json' => null];
        $httpCode = (int) ($res['http_code'] ?? 0);
        $curlError = (string) ($res['curl_error'] ?? '');
        $contentType = (string) ($res['content_type'] ?? '');
        $raw = (string) ($res['raw'] ?? '');

        if ($curlError !== '') {
            return $fail('CURL_ERROR');
        }
        if ($httpCode === 429) {
            return $fail('RATE_LIMITED'); // HttpClient nie zwraca nagłówków (Retry-After) — stop, nie ponawiamy
        }
        if ($httpCode !== 200) {
            return $fail('HTTP_NOT_200');
        }
        if (stripos($raw, 'You have been blocked') !== false || stripos($raw, 'Zostałeś zablokowany') !== false) {
            return $fail('BLOCKED_HTML');
        }
        if ($contentType !== '' && stripos($contentType, 'json') === false) {
            return $fail('BAD_CONTENT_TYPE');
        }
        $json = json_decode($raw, true);
        if (!is_array($json) || array_is_list($json)) {
            return $fail('JSON_INVALID');
        }
        foreach (['count', 'pages', 'page', 'list'] as $key) {
            if (!array_key_exists($key, $json)) {
                return $fail('MISSING_' . strtoupper($key));
            }
        }
        if (!is_array($json['list']) || !array_is_list($json['list'])) {
            return $fail('LIST_NOT_ARRAY');
        }
        $pages = self::digits($json['pages']);
        $respPage = self::digits($json['page']);
        $count = self::digits($json['count']);
        if ($pages === null || $respPage === null || $count === null) {
            return $fail('ENVELOPE_NOT_NUMERIC');
        }
        if (count($json['list']) === 0) {
            // Kształt pustej kolekcji nie jest udokumentowany — nie twierdzimy „0 plików" na tej podstawie.
            return $fail($page === 1 ? 'EMPTY_FIRST_PAGE' : 'EMPTY_PAGE');
        }
        if ($pages < 1) {
            return $fail('INVALID_PAGES');
        }
        if ($respPage !== $page) {
            return $fail('PAGE_MISMATCH');
        }
        if ($expectedPages !== null && $pages !== $expectedPages) {
            return $fail('PAGES_CHANGED');
        }
        if (count($json['list']) > self::PAGE_LIMIT) {
            return $fail('PAGE_OVERSIZE');
        }
        if ($page > $pages) {
            return $fail('PAGE_BEYOND_PAGES');
        }

        return ['fail' => null, 'json' => $json];
    }

    /**
     * Jeden element `list` -> znormalizowane metadane pliku. Rzuca ShoperProductFilesShapeException
     * (nazwa pola, bez wartości) przy nieznanym polu, braku pola wymaganego albo złym typie.
     *
     * @return array{file_id: int, translation_id: int, file_name: string, name: ?string, file_size: ?int,
     *               active: ?int, type: ?int, pdf_class: string}
     */
    public static function parseFile(mixed $item): array
    {
        if (!is_array($item) || ($item !== [] && array_is_list($item))) {
            throw new ShoperProductFilesShapeException('element list nie jest obiektem');
        }
        // Wszystkie nieznane pola naraz (same nazwy, bez wartości) — jeden request LIVE diagnozuje cały dryf.
        $unknown = [];
        foreach (array_keys($item) as $key) {
            if (!in_array($key, self::KNOWN_FIELDS, true)) {
                $unknown[] = "'" . self::safeKey($key) . "'";
            }
        }
        if ($unknown !== []) {
            $more = count($unknown) > 20 ? ' (+' . (count($unknown) - 20) . ')' : '';
            throw new ShoperProductFilesShapeException((count($unknown) === 1 ? 'nieznane pole ' : 'nieznane pola ')
                . implode(', ', array_slice($unknown, 0, 20)) . $more);
        }
        foreach (self::REQUIRED_FIELDS as $key) {
            if (!array_key_exists($key, $item)) {
                throw new ShoperProductFilesShapeException("brak wymaganego pola '{$key}'");
            }
        }
        $fileId = self::positiveId($item['file_id'], 'file_id');
        $translationId = self::positiveId($item['translation_id'], 'translation_id');
        $fileName = self::text($item['file_name'], 'file_name', false);
        $name = array_key_exists('name', $item) ? self::text($item['name'], 'name', true) : null;

        $fileSize = null;
        if (array_key_exists('file_size', $item) && $item['file_size'] !== null) {
            $fileSize = self::digits($item['file_size']);
            if ($fileSize === null) {
                throw new ShoperProductFilesShapeException("pole 'file_size' nie jest liczbą nieujemną (file_id={$fileId})");
            }
        }
        $active = null;
        if (array_key_exists('active', $item) && $item['active'] !== null) {
            $active = match (true) {
                $item['active'] === '1', $item['active'] === 1, $item['active'] === true => 1,
                $item['active'] === '0', $item['active'] === 0, $item['active'] === false => 0,
                default => throw new ShoperProductFilesShapeException("pole 'active' spoza {0,1} (file_id={$fileId})"),
            };
        }
        $type = null;
        if (array_key_exists('type', $item) && $item['type'] !== null) {
            $type = self::digits($item['type']);
            if ($type === null) {
                throw new ShoperProductFilesShapeException("pole 'type' nie jest liczbą nieujemną (file_id={$fileId})");
            }
        }

        return [
            'file_id' => $fileId,
            'translation_id' => $translationId,
            'file_name' => $fileName,
            'name' => $name,
            'file_size' => $fileSize,
            'active' => $active,
            'type' => $type,
            'pdf_class' => self::classifyPdf($name, $fileName),
        ];
    }

    /**
     * Konserwatywna klasyfikacja po rozszerzeniach `name` i `file_name`:
     * PDF = każde obecne rozszerzenie to pdf (i co najmniej jedno jest obecne); NOT_PDF = obecne i żadne
     * nie jest pdf; UNKNOWN = brak rozszerzeń albo konflikt (pdf vs inne). UNKNOWN nigdy nie liczy się jako PDF.
     */
    public static function classifyPdf(?string $name, string $fileName): string
    {
        $exts = [];
        foreach ([$name, $fileName] as $n) {
            $e = $n === null ? null : self::extension($n);
            if ($e !== null) {
                $exts[] = $e;
            }
        }
        if ($exts === []) {
            return self::UNKNOWN;
        }
        $pdf = count(array_filter($exts, static fn(string $e): bool => $e === 'pdf'));
        if ($pdf === count($exts)) {
            return self::PDF;
        }

        return $pdf === 0 ? self::NOT_PDF : self::UNKNOWN;
    }

    /**
     * Mapa translation_id -> shoper product_id z wierszy src_shoper_products (product_id, data_json).
     * Fail-closed: brak translations, zły typ, product_id tłumaczenia != product_id wiersza, ten sam
     * translation_id u dwóch produktów -> wyjątek (komunikat: product_id wiersza + nazwa pola).
     *
     * @param iterable<array<string, mixed>> $rawRows
     * @return array<int, int>
     */
    public static function translationMap(iterable $rawRows): array
    {
        $map = [];
        foreach ($rawRows as $row) {
            $productId = self::digits($row['product_id'] ?? null);
            if ($productId === null || $productId < 1) {
                throw new ShoperProductFilesShapeException('wiersz RAW bez poprawnego product_id');
            }
            $data = $row['data_json'] ?? null;
            if (is_string($data)) {
                $data = json_decode($data, true);
            }
            if (!is_array($data)) {
                throw new ShoperProductFilesShapeException("RAW product_id={$productId}: data_json nie jest obiektem JSON");
            }
            $translations = $data['translations'] ?? null;
            if (!is_array($translations) || $translations === [] || array_is_list($translations)) {
                throw new ShoperProductFilesShapeException("RAW product_id={$productId}: brak obiektu 'translations'");
            }
            foreach ($translations as $tr) {
                if (!is_array($tr)) {
                    throw new ShoperProductFilesShapeException("RAW product_id={$productId}: tłumaczenie nie jest obiektem");
                }
                $trId = self::digits($tr['translation_id'] ?? null);
                $trProduct = self::digits($tr['product_id'] ?? null);
                if ($trId === null || $trId < 1) {
                    throw new ShoperProductFilesShapeException("RAW product_id={$productId}: brak poprawnego 'translation_id'");
                }
                if ($trProduct !== $productId) {
                    throw new ShoperProductFilesShapeException("RAW product_id={$productId}: translations.product_id niezgodne z wierszem");
                }
                if (isset($map[$trId]) && $map[$trId] !== $productId) {
                    throw new ShoperProductFilesShapeException("RAW: translation_id={$trId} przypisany do dwóch produktów");
                }
                $map[$trId] = $productId;
            }
        }
        ksort($map, SORT_NUMERIC);

        return $map;
    }

    /**
     * Przypisanie plików do produktów przez translation_id. Plik bez tłumaczenia w RAW trafia do
     * `unmapped` — nigdy do „najbliższego" produktu.
     *
     * @param array<int, array<string, mixed>> $files wynik parseFile
     * @param array<int, int>                  $translationMap
     * @return array{by_product: array<int, array<int, array<string, mixed>>>, unmapped: array<int, array<string, mixed>>}
     */
    public static function attribute(array $files, array $translationMap): array
    {
        $byProduct = [];
        $unmapped = [];
        foreach ($files as $f) {
            $pid = $translationMap[$f['translation_id']] ?? null;
            if ($pid === null) {
                $unmapped[] = $f;
                continue;
            }
            $byProduct[$pid][] = $f;
        }
        ksort($byProduct, SORT_NUMERIC);
        foreach ($byProduct as &$list) {
            usort($list, static fn(array $a, array $b): int => $a['file_id'] <=> $b['file_id']);
        }
        unset($list);
        usort($unmapped, static fn(array $a, array $b): int => $a['file_id'] <=> $b['file_id']);

        return ['by_product' => $byProduct, 'unmapped' => $unmapped];
    }

    /**
     * Agregaty dla jednego zakresu produktów (lista shoper_product_id). Liczy wyłącznie po metadanych.
     * products_with_pdf = >= 1 plik PDF (niezależnie od active); products_with_active_pdf = >= 1 PDF z active=1.
     *
     * @param array<int, array<int, array<string, mixed>>> $byProduct
     * @param array<int, int>                              $scopeShoperIds
     * @return array<string, int>
     */
    public static function summarize(array $byProduct, array $scopeShoperIds): array
    {
        $s = [
            'products_checked' => 0, 'products_with_any_file' => 0, 'products_with_pdf' => 0,
            'products_with_active_pdf' => 0, 'products_pdf_1' => 0, 'products_pdf_2' => 0, 'products_pdf_3plus' => 0,
            'files_total' => 0, 'pdf_files' => 0, 'pdf_files_active' => 0, 'pdf_files_inactive' => 0,
            'pdf_files_active_unknown' => 0, 'not_pdf_files' => 0, 'unknown_class_files' => 0, 'safety_type_files' => 0,
        ];
        $ids = array_values(array_unique(array_map('intval', $scopeShoperIds)));
        $s['products_checked'] = count($ids);
        foreach ($ids as $pid) {
            $files = $byProduct[$pid] ?? [];
            if ($files === []) {
                continue;
            }
            $s['products_with_any_file']++;
            $pdf = 0;
            $pdfActive = 0;
            foreach ($files as $f) {
                $s['files_total']++;
                if ($f['type'] === 1) {
                    $s['safety_type_files']++;
                }
                if ($f['pdf_class'] === self::PDF) {
                    $pdf++;
                    $s['pdf_files']++;
                    if ($f['active'] === 1) {
                        $pdfActive++;
                        $s['pdf_files_active']++;
                    } elseif ($f['active'] === 0) {
                        $s['pdf_files_inactive']++;
                    } else {
                        $s['pdf_files_active_unknown']++;
                    }
                } elseif ($f['pdf_class'] === self::NOT_PDF) {
                    $s['not_pdf_files']++;
                } else {
                    $s['unknown_class_files']++;
                }
            }
            if ($pdf > 0) {
                $s['products_with_pdf']++;
                $s[$pdf === 1 ? 'products_pdf_1' : ($pdf === 2 ? 'products_pdf_2' : 'products_pdf_3plus')]++;
            }
            if ($pdfActive > 0) {
                $s['products_with_active_pdf']++;
            }
        }

        return $s;
    }

    /**
     * Pełna paginacja listy przez wstrzyknięty GET (fake w testach; w CLI HttpClient z nagłówkami auth).
     * Strony 1..pages po kolei, przerwa $throttleMs między requestami, twardy limit $maxPages.
     * Po ostatniej stronie: brak duplikatów file_id i suma pozycji == `count` z koperty — inaczej fail.
     * Nie rzuca przy błędach strony/kształtu: zwraca status != OK i pustą listę plików (żadnych częściowych wyników).
     *
     * @param callable(string): array<string, mixed> $httpGet wynik w kształcie HttpClient::request
     * @param callable(int): void                     $sleepMs
     * @return array{status: string, files: array<int, array<string, mixed>>, pages: ?int, pages_fetched: int,
     *               count_reported: ?int, fail_page: ?int, http_code: ?int, detail: ?string}
     */
    public static function fetchAll(callable $httpGet, string $baseUrl, int $maxPages, callable $sleepMs, int $throttleMs): array
    {
        if ($maxPages < 1) {
            throw new InvalidArgumentException('maxPages musi być >= 1');
        }
        $out = static fn(string $status, int $fetched, ?int $pages, ?int $count, ?int $failPage, ?int $http, ?string $detail, array $files = []): array => [
            'status' => $status, 'files' => $files, 'pages' => $pages, 'pages_fetched' => $fetched,
            'count_reported' => $count, 'fail_page' => $failPage, 'http_code' => $http, 'detail' => $detail,
        ];
        $pages = null;
        $count = null;
        $files = [];
        $seen = [];
        $page = 1;
        $fetched = 0;
        while (true) {
            if ($page > $maxPages) {
                return $out('HARD_CAP', $fetched, $pages, $count, $page, null, null);
            }
            if ($fetched > 0 && $throttleMs > 0) {
                $sleepMs($throttleMs);
            }
            $res = $httpGet(self::pageUrl($baseUrl, $page));
            $fetched++;
            $http = (int) ($res['http_code'] ?? 0);
            $check = self::validatePage($res, $page, $pages);
            if ($check['fail'] !== null) {
                return $out($check['fail'], $fetched, $pages, $count, $page, $http, null);
            }
            $json = $check['json'];
            if ($pages === null) {
                $pages = self::digits($json['pages']);
                $count = self::digits($json['count']);
            } elseif (self::digits($json['count']) !== $count) {
                return $out('COUNT_CHANGED', $fetched, $pages, $count, $page, $http, null);
            }
            foreach ($json['list'] as $i => $item) {
                try {
                    $f = self::parseFile($item);
                } catch (ShoperProductFilesShapeException $e) {
                    return $out('SHAPE_INVALID', $fetched, $pages, $count, $page, $http, "list[{$i}]: " . $e->getMessage());
                }
                if (isset($seen[$f['file_id']])) {
                    return $out('DUPLICATE_FILE_ID', $fetched, $pages, $count, $page, $http, 'file_id=' . $f['file_id']);
                }
                $seen[$f['file_id']] = true;
                $files[] = $f;
            }
            if ($page >= $pages) {
                break;
            }
            $page++;
        }
        if (count($files) !== $count) {
            return $out('COUNT_MISMATCH', $fetched, $pages, $count, null, null, 'listed=' . count($files));
        }
        usort($files, static fn(array $a, array $b): int => $a['file_id'] <=> $b['file_id']);

        return $out('OK', $fetched, $pages, $count, null, null, null, $files);
    }

    /** int >= 0 albo string z samych cyfr (<= 10 cyfr) -> int; wszystko inne -> null. */
    private static function digits(mixed $v): ?int
    {
        if (is_int($v)) {
            return $v >= 0 ? $v : null;
        }
        if (is_string($v) && preg_match('/^\d{1,' . self::MAX_ID_DIGITS . '}$/', $v) === 1) {
            return (int) $v;
        }

        return null;
    }

    private static function positiveId(mixed $v, string $field): int
    {
        $n = self::digits($v);
        if ($n === null || $n < 1) {
            throw new ShoperProductFilesShapeException("pole '{$field}' nie jest dodatnim identyfikatorem");
        }

        return $n;
    }

    private static function text(mixed $v, string $field, bool $nullable): ?string
    {
        if ($v === null && $nullable) {
            return null;
        }
        if (!is_string($v) || trim($v) === '' || mb_strlen($v, 'UTF-8') > self::MAX_NAME_LEN || !mb_check_encoding($v, 'UTF-8')) {
            throw new ShoperProductFilesShapeException("pole '{$field}' nie jest niepustym tekstem UTF-8 <= " . self::MAX_NAME_LEN . ' znaków');
        }

        return trim($v);
    }

    /**
     * Rozszerzenie po ostatniej kropce (lowercase, 1-5 znaków [a-z0-9], niepusta część przed kropką) albo null.
     * Same cyfry (np. „Karta v1.2", „GW12K-ET 2.0") to numer wersji w nazwie wyświetlanej, nie typ pliku -> null.
     */
    private static function extension(string $name): ?string
    {
        $n = trim($name);
        $dot = strrpos($n, '.');
        if ($dot === false || $dot === 0) {
            return null;
        }
        $ext = strtolower(substr($n, $dot + 1));
        if (ctype_digit($ext)) {
            return null;
        }

        return preg_match('/^[a-z0-9]{1,5}$/', $ext) === 1 ? $ext : null;
    }

    /** Nazwa klucza z odpowiedzi do komunikatu: tylko [A-Za-z0-9_-], max 40 znaków. */
    private static function safeKey(int|string $key): string
    {
        $k = (string) $key;

        return preg_match('/^[A-Za-z0-9_-]{1,40}$/', $k) === 1 ? $k : '<niedrukowalny>';
    }
}
