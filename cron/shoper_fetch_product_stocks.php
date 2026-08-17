<?php
declare(strict_types=1);

/**
 * Cron: shoper_fetch_product_stocks.php
 *
 * Sweep STOCKS — Etap A: PEŁNY fetch encji `product_stocks` + stempel runu.
 *
 * Skrypt wykonuje ZAWSZE pełny przebieg od strony 1 (bez resume po stronach)
 * i rejestruje go w sys_sync_runs jako:
 *
 *     source = 'shoper'   entity = 'product_stocks'
 *
 * Kontrakt: jeden (cycle_id, source, entity) = jeden niezmienny przebieg.
 * Retry jest możliwy wyłącznie w NOWYM cycle_id.
 *
 * Każdy rekord widziany w przebiegu dostaje stempel
 * src_shoper_product_stocks.last_seen_run_id = id tego runu.
 *
 * Zakres celowo ograniczony:
 *   - fetcher NIGDY nie usuwa wierszy z tabeli RAW
 *   - kolumna stanu rekordu (dodana w DDL obok stempla) NIE jest tu ani czytana,
 *     ani zapisywana — należy do przyszłego reconciliation stocków
 *   - skrypt nie dotyka innych tabel
 *
 * Fail-closed: status 'complete' zapada dopiero po przejściu WSZYSTKICH bramek.
 *
 * Kody wyjścia:
 *   0  sukces (sweep complete + udana finalizacja wiersza runu)
 *      albo LOCKED w uruchomieniu standalone (bez --cycle-id)
 *   1  porażka sweepu, porażka finalizacji, wyjątek
 *      albo LOCKED w uruchomieniu z --cycle-id (etap cyklu się nie wykonał)
 *   7  uruchomienie spoza CLI
 */

// --- Bramka CLI ---------------------------------------------------------
// Katalog aplikacji był w przeszłości osiągalny po HTTP. Ten skrypt nigdy
// nie może dać się wywołać przez przeglądarkę.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

$logFile = __DIR__ . '/../logs/shoper_fetch_product_stocks.log';
$start = microtime(true);
ob_start();

// Helper to mask secrets
function mask(?string $val): string
{
    if ($val === null || $val === '')
        return 'null';
    return substr($val, 0, 6) . '...(len=' . strlen($val) . ')';
}

/**
 * Finalizuje wiersz sys_sync_runs dokładnie raz (także ze ścieżki catch).
 * meta zapisujemy tylko jako poprawny JSON, w innym wypadku NULL (kolumna ma CHECK json_valid).
 * Zwraca true, gdy nie ma czego domykać albo UPDATE się powiódł; false, gdy finalizacja zawiodła.
 */
function finalize_sync_run(
    ?PDO $pdo,
    int $runId,
    string $status,
    ?int $pagesTotal,
    ?int $itemsSeen,
    ?int $distinctSeen,
    array $meta,
    string $logFile
): bool {
    static $done = false;

    if ($done)
        return true;
    if ($pdo === null || $runId <= 0)
        return true; // run nie został jeszcze zarejestrowany – nie ma czego domykać

    $done = true;

    // JSON_INVALID_UTF8_SUBSTITUTE: fail_raw_preview jest cięte po bajtach, więc może kończyć się
    // połówką znaku wielobajtowego – bez tej flagi json_encode zwróciłby false i zgubilibyśmy
    // fail_reason / fail_page / fail_http_code / fail_raw_preview całego failowego runu.
    $metaJson = json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($metaJson === false)
        $metaJson = null; // lepiej brak meta niż złamany CHECK json_valid

    try {
        $stmt = $pdo->prepare("
            UPDATE sys_sync_runs
            SET finished_at = NOW(),
                status = :status,
                pages_total = :pages_total,
                items_seen = :items_seen,
                distinct_seen = :distinct_seen,
                meta = :meta
            WHERE id = :id
        ");

        $stmt->bindValue(':status', $status, PDO::PARAM_STR);
        $stmt->bindValue(':pages_total', $pagesTotal, $pagesTotal === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':items_seen', $itemsSeen, $itemsSeen === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':distinct_seen', $distinctSeen, $distinctSeen === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
        $stmt->bindValue(':meta', $metaJson, $metaJson === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
        $stmt->bindValue(':id', $runId, PDO::PARAM_INT);

        $stmt->execute();
    } catch (Throwable $e) {
        // Domkniecie run-a nie moze maskowac pierwotnego bledu sweepu, ale tresc
        // wyjatku nie idzie na stdout — ta sama polityka co w glownym catch.
        // Komunikat PDO niesie tu nazwe bazy i tabel (np. "Table 'x.sys_sync_runs'
        // doesn't exist"), a stdout crona bywa mailowany poza serwer plaintextem.
        file_put_contents(
            $logFile,
            "[" . date('Y-m-d H:i:s') . "] WARN: finalizacja sys_sync_runs nie powiodla sie: " . $e->getMessage() . "\n",
            FILE_APPEND
        );
        echo "WARN: finalizacja sys_sync_runs nie powiodla sie. Szczegoly w {$logFile}\n";
        return false;
    }

    return true;
}

/**
 * Bramki walidacyjne jednej strony odpowiedzi Shopera dla encji product_stocks (fail-closed).
 * Zwraca ['fail' => kod_błędu|null, 'json' => zdekodowana_odpowiedź|null].
 * HTTP 200 nie oznacza sukcesu – strona blokady WAF potrafi przyjść jako 200 + HTML.
 */
function shoper_stocks_validate_page(array $res, int $page, ?int $expectedPages): array
{
    $httpCode = (int) ($res['http_code'] ?? 0);
    $curlError = (string) ($res['curl_error'] ?? '');
    $contentType = (string) ($res['content_type'] ?? '');
    $raw = (string) ($res['raw'] ?? '');

    if ($curlError !== '')
        return ['fail' => 'CURL_ERROR', 'json' => null];

    // 429 też jest tu twardym błędem – HttpClient nie zwraca nagłówków, więc Retry-After nie jest dostępny
    if ($httpCode !== 200)
        return ['fail' => 'HTTP_NOT_200', 'json' => null];

    // Detekcja strony blokady WAF – zachowana z poprzedniej wersji tego fetchera.
    // MUSI stać PRZED bramką content-type, a nie po niej: strona blokady przychodzi
    // jako text/html, więc BAD_CONTENT_TYPE przesłoniłby ją całkowicie i ta bramka
    // byłaby martwym kodem. Poprzednia wersja fetchera nie miała bramki content-type
    // i klasyfikowała blokadę poprawnie – ta kolejność odtwarza tamto zachowanie.
    // Obie ścieżki są fail-closed, więc stawką jest rozdzielczość diagnostyczna:
    // "jesteśmy zablokowani" to inna przyczyna i inna reakcja operatora niż "zły format".
    if (stripos($raw, 'You have been blocked') !== false || stripos($raw, 'Zostałeś zablokowany') !== false)
        return ['fail' => 'BLOCKED_HTML', 'json' => null];

    if ($contentType !== '' && stripos($contentType, 'json') === false)
        return ['fail' => 'BAD_CONTENT_TYPE', 'json' => null];

    $json = json_decode($raw, true);
    if (!is_array($json))
        return ['fail' => 'JSON_INVALID', 'json' => null];

    if (!array_key_exists('pages', $json))
        return ['fail' => 'MISSING_PAGES', 'json' => null];

    if (!array_key_exists('list', $json))
        return ['fail' => 'MISSING_LIST', 'json' => null];

    if (!is_array($json['list']))
        return ['fail' => 'LIST_NOT_ARRAY', 'json' => null];

    $pages = (int) $json['pages'];
    if ($pages < 1)
        return ['fail' => 'INVALID_PAGES', 'json' => null];

    // Pusty feed nie może cicho wyzerować obrazu stocków
    if (count($json['list']) === 0) {
        // Nigdy nie żądamy strony powyżej zadeklarowanego 'pages', więc każda żądana strona musi mieć pozycje
        return ['fail' => ($page === 1 ? 'EMPTY_FIRST_PAGE' : 'EMPTY_PAGE'), 'json' => null];
    }

    if (array_key_exists('page', $json) && (int) $json['page'] !== $page)
        return ['fail' => 'PAGE_MISMATCH', 'json' => null];

    // Zmiana liczby stron w trakcie sweepu = niespójny obraz stocków
    if ($expectedPages !== null && $pages !== $expectedPages)
        return ['fail' => 'PAGES_CHANGED', 'json' => null];

    return ['fail' => null, 'json' => $json];
}

$httpCode = 0;
$finalUrl = 'N/A';
$durationMs = 0;

// Stan sweepu widoczny także dla catch / finalizacji
$pdo = null;
$runId = 0;
// $cycleId musi być zadeklarowany tutaj, a nie dopiero przy parsowaniu argv:
// catch może zostać osiągnięty wcześniej (np. wyjątek przy require config.php
// albo przy tworzeniu Db), a wtedy logowanie kontekstu odwołałoby się do undefined variable.
$cycleId = null;
$meta = [];
$pagesTotal = null;
$itemsSeen = 0;
$distinctSeen = 0;
$exitCode = 1; // fail-closed: sukces trzeba wypracować

try {
    $config = require __DIR__ . '/../config.php';

    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/Logger.php';
    require __DIR__ . '/../lib/CronLock.php';
    require __DIR__ . '/../lib/HttpClient.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);
    $lock = new CronLock($pdo);

    // --- cycle_id z CLI (opcjonalny, tylko dodatnia liczba całkowita) ---
    // Parsowanie musi być PRZED CronLockiem, żeby gałąź LOCKED wiedziała, czy uruchomienie
    // należy do cyklu. Nie dotyka bazy ani sieci, ale wymaga już $pdo i $logger,
    // żeby ewentualny wyjątek dało się zalogować.
    // $cycleId jest już zainicjalizowany na null przed try – tutaj go tylko nadpisujemy.
    $argvList = $_SERVER['argv'] ?? [];
    if (is_array($argvList)) {
        foreach (array_slice($argvList, 1) as $arg) {
            $arg = (string) $arg;

            if (strncmp($arg, '--cycle-id=', 11) !== 0) {
                // Fail-closed: literówka w wywołaniu (--cycle_id=1, --cycleid=1, --cycle-id 1)
                // nie może cicho zdegradować przebiegu do uruchomienia standalone
                if ($arg !== '' && $arg[0] === '-')
                    throw new RuntimeException("Nieznany argument CLI: {$arg}");
                continue; // argumenty pozycyjne mogą pochodzić od wrappera
            }

            if ($cycleId !== null)
                throw new RuntimeException("Podano --cycle-id wiecej niz raz");

            $val = substr($arg, 11);
            if (!preg_match('/^[0-9]+$/', $val))
                throw new RuntimeException("Nieprawidłowy --cycle-id (wymagana dodatnia liczba całkowita)");
            // Round-trip odcina przepełnienie zakresu int (np. 99999999999999999999)
            // oraz wiodące zera, których (int) nie odrzuca
            if ($val !== (string) (int) $val)
                throw new RuntimeException("Nieprawidłowy --cycle-id (wartosc poza zakresem int lub z wiodacymi zerami)");
            if ((int) $val <= 0)
                throw new RuntimeException("Nieprawidłowy --cycle-id (wymagana dodatnia liczba całkowita)");

            $cycleId = (int) $val;
        }
    }

    // CronLock
    if (!$lock->acquire('shoper_fetch_product_stocks', 0)) {
        echo "LOCKED\n";
        $durationMs = (int) round((microtime(true) - $start) * 1000);

        $line = "[" . date('Y-m-d H:i:s') . "] HTTP: LOCKED | URL: N/A | Duration: {$durationMs} ms";
        file_put_contents($logFile, $line . "\n", FILE_APPEND);

        // Standalone trafione lockiem to normalna sytuacja – info.
        // W ramach cyklu etap się nie wykonał i nie ma wiersza w sys_sync_runs,
        // więc poziom logu musi być zgodny z kodem wyjścia, inaczej porażka etapu
        // byłaby niewidoczna dla kogoś przeglądającego sys_logs po błędach.
        $lockedContext = [
            'msg' => 'Script is already running',
            'cycle_id' => $cycleId,
        ];

        if ($cycleId === null) {
            $logger->info('shoper_fetch_product_stocks', 'LOCKED', $lockedContext, $durationMs);
        } else {
            $logger->error('shoper_fetch_product_stocks', 'LOCKED', $lockedContext, $durationMs);
        }

        $output = ob_get_clean();
        echo $output;
        // Uruchomienie w ramach cyklu nie wykonało etapu, więc musi zgłosić porażkę (1),
        // inaczej orchestrator uznałby etap za zrobiony.
        exit($cycleId === null ? 0 : 1);
    }

    $c = $config['shoper'] ?? [];
    $baseUrl = rtrim((string) ($c['base_url'] ?? ''), '/');
    $clientId = (string) ($c['client_id'] ?? '');
    $token = (string) ($c['token'] ?? '');
    $timeout = (int) ($c['timeout_sec'] ?? 30);

    if ($baseUrl === '')
        throw new RuntimeException("Brak shoper.base_url w config.php");
    if ($clientId === '')
        throw new RuntimeException("Brak shoper.client_id w config.php");
    if ($token === '')
        throw new RuntimeException("Brak shoper.token w config.php");
    if ($timeout <= 0)
        $timeout = 30;

    // --- Parametry sweepu (pełny przebieg, bez resume po stronach) ---
    $logsDir = __DIR__ . '/../logs';
    if (!is_dir($logsDir)) {
        @mkdir($logsDir, 0775, true);
    }

    $hardCapPages = (int) ($c['stocks_max_pages_hard_cap'] ?? 200);
    if ($hardCapPages < 1)
        $hardCapPages = 200;

    $budgetSec = (int) ($c['stocks_sweep_budget_sec'] ?? 600);
    if ($budgetSec <= 0)
        $budgetSec = 600;

    // Minimalne pokrycie sweepu względem punktu odniesienia (bramka wolumenowa)
    $minCoverageRatio = (float) ($c['stocks_min_coverage_ratio'] ?? 0.9);
    if ($minCoverageRatio <= 0 || $minCoverageRatio > 1)
        $minCoverageRatio = 0.9;

    // --- Rejestracja run-a: po CronLocku, przed pierwszym requestem ---
    // Kontrakt: jeden (cycle_id, source, entity) = jeden niezmienny przebieg.
    // Nie reużywamy istniejącego run_id i nie nadpisujemy istniejącego wiersza,
    // bo last_seen_run_id musi jednoznacznie wskazywać jedno konkretne pobranie.
    // Retry jest możliwy wyłącznie w NOWYM cycle_id.
    //
    // Precheck robimy tylko dla jawnie podanego --cycle-id. Przy $cycleId === null
    // kolumna cycle_id jest NULL, a NULL-e nie kolidują w UNIQUE – nie istnieje wtedy
    // tożsamość cyklu, którą można naruszyć, więc uruchomienia standalone pozostają możliwe.
    if ($cycleId !== null) {
        $chkRun = $pdo->prepare("
            SELECT id, status
            FROM sys_sync_runs
            WHERE cycle_id = :cycle_id AND source = 'shoper' AND entity = 'product_stocks'
            LIMIT 1
        ");
        $chkRun->bindValue(':cycle_id', $cycleId, PDO::PARAM_INT);
        $chkRun->execute();
        $existingRun = $chkRun->fetch(PDO::FETCH_ASSOC);

        if (is_array($existingRun)) {
            // Bez zapisu do $meta: na tej ścieżce $runId === 0, więc finalize_sync_run
            // nie ma czego domknąć. Powód jest w treści wyjątku, która trafia
            // do pliku logu i do sys_logs — na stdout idzie tylko komunikat generyczny.
            throw new RuntimeException(
                "RUN_ALREADY_EXISTS: run dla cycle_id={$cycleId} source=shoper entity=product_stocks juz istnieje"
                . " (run_id=" . (int) $existingRun['id'] . ", status=" . (string) $existingRun['status'] . ")."
                . " Wiersz nie zostal nadpisany, sweep nie zostal uruchomiony."
                . " Retry wymaga NOWEGO cycle_id."
            );
        }
    }

    $insRun = $pdo->prepare("
        INSERT INTO sys_sync_runs (cycle_id, source, entity, started_at, status)
        VALUES (:cycle_id, 'shoper', 'product_stocks', NOW(), 'running')
    ");
    $insRun->bindValue(':cycle_id', $cycleId, $cycleId === null ? PDO::PARAM_NULL : PDO::PARAM_INT);
    // Wyścig z równoległym procesem: duplikat klucza (1062) leci wyjątkiem PDO do catch(Throwable).
    // Nie łapiemy go lokalnie i nie ponawiamy INSERT-u – to zamierzone fail-closed.
    $insRun->execute();

    $runId = (int) $pdo->lastInsertId();
    if ($runId <= 0)
        throw new RuntimeException("Nie udało się zarejestrować wiersza w sys_sync_runs");

    $meta = [
        'cycle_id' => $cycleId,
        'hard_cap_pages' => $hardCapPages,
        'budget_sec' => $budgetSec,
        'min_coverage_ratio' => $minCoverageRatio,
    ];

    // --- Punkt odniesienia dla bramki wolumenowej ---
    // Mianownikiem NIE jest COUNT(*) z src_shoper_product_stocks. Ta tabela nigdy nie kasuje
    // wierszy (reconciliation stocków będzie je tylko oznaczał, nie usuwał), więc zawiera także
    // warianty dawno wycofane ze źródła. Licznik bramki (distinct_seen) to stocki żyjące dziś,
    // więc stosunek do "widzianych kiedykolwiek" spadałby monotonicznie i po jakimś czasie
    // każdy poprawny sweep padałby na COVERAGE_DROP na stałe.
    // Dlatego baseline bierzemy z distinct_seen ostatniego runu ze status='complete'.
    // Nie liczymy też wierszy ostemplowanych last_seen_run_id poprzedniego complete runu:
    // przebiegi zakończone 'failed' też robią UPSERT-y i nadpisują ten stempel, więc taki
    // licznik topniałby po każdej nieudanej próbie. distinct_seen jest niezmienne.
    // Bieżący run nie może tu wpaść, bo ma jeszcze status 'running'.
    $baselineStmt = $pdo->query("
        SELECT id, distinct_seen
        FROM sys_sync_runs
        WHERE source = 'shoper' AND entity = 'product_stocks' AND status = 'complete'
        ORDER BY id DESC
        LIMIT 1
    ");
    $lastCompleteRun = $baselineStmt->fetch(PDO::FETCH_ASSOC);

    if (is_array($lastCompleteRun) && $lastCompleteRun['distinct_seen'] !== null && (int) $lastCompleteRun['distinct_seen'] > 0) {
        $baselineRawCount = (int) $lastCompleteRun['distinct_seen'];
        $meta['baseline_source'] = 'last_complete_run';
        $meta['baseline_run_id'] = (int) $lastCompleteRun['id'];
    } else {
        // Brak jakiegokolwiek complete runu (pierwsze uruchomienie w życiu) – jedyny dostępny
        // punkt odniesienia to obecny stan RAW.
        $baselineRawCount = (int) $pdo->query("SELECT COUNT(*) FROM src_shoper_product_stocks")->fetchColumn();
        $meta['baseline_source'] = 'raw_count_fallback';
    }

    $meta['baseline_raw_count'] = $baselineRawCount;
    if ($baselineRawCount === 0) {
        // Brak punktu odniesienia – nie ma względem czego mierzyć pokrycia
        $meta['coverage_gate_skipped'] = true;
    }

    // stocks_max_pages_per_run (oraz starszy alias) nie ogranicza już sweepu – sweep jest zawsze pełny
    if (array_key_exists('stocks_max_pages_per_run', $c)) {
        $meta['stocks_max_pages_per_run_ignored'] = (int) $c['stocks_max_pages_per_run'];
    } elseif (array_key_exists('product_stocks_max_pages_per_run', $c)) {
        $meta['stocks_max_pages_per_run_ignored'] = (int) $c['product_stocks_max_pages_per_run'];
    }

    // Przestarzały plik resume – usuwamy best-effort, brak sukcesu nie może wywalić skryptu
    $staleStateFile = $logsDir . '/.shoper_stocks_page.state';
    if (is_file($staleStateFile)) {
        $meta['stale_state_file_removed'] = (bool) @unlink($staleStateFile);
    }

    $http = new HttpClient();

    // UPSERT statement
    $upsert = $pdo->prepare("
        INSERT INTO src_shoper_product_stocks (stock_id, product_id, data_json, data_hash, fetched_at, last_seen_run_id, created_at, updated_at)
        VALUES (:stock_id, :product_id, :data_json, :data_hash, :fetched_at, :run_id, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            product_id = VALUES(product_id),
            data_json = VALUES(data_json),
            data_hash = VALUES(data_hash),
            fetched_at = VALUES(fetched_at),
            last_seen_run_id = VALUES(last_seen_run_id),
            updated_at = NOW()
    ");

    $pages = null;          // zadeklarowana liczba stron (z pierwszej poprawnej odpowiedzi)
    $totalUpserts = 0;
    $skippedItems = 0;
    $seenIds = [];

    $usedAuthVariant = '';
    $rawPreview = '';
    $failReason = null;

    echo "RUN_ID: {$runId}\n";
    echo "CYCLE_ID: " . ($cycleId === null ? 'null' : $cycleId) . "\n";
    echo "HARD_CAP_PAGES: {$hardCapPages}\n";
    echo "BUDGET_SEC: {$budgetSec}\n";

    $page = 1;

    while (true) {
        // Bezpiecznik przeciw nieskończonej paginacji
        if ($page > $hardCapPages) {
            $failReason = 'HARD_CAP';
            $meta['fail_page'] = $page;
            echo "HARD CAP page={$page} cap={$hardCapPages}\n";
            break;
        }

        // Watchdog – budżet sprawdzamy przed każdym requestem
        $elapsedSec = microtime(true) - $start;
        if ($elapsedSec > $budgetSec) {
            $failReason = 'WATCHDOG';
            $meta['fail_page'] = $page;
            $meta['elapsed_sec'] = (int) round($elapsedSec);
            echo "WATCHDOG page={$page} elapsed=" . (int) round($elapsedSec) . "s\n";
            break;
        }

        // limit=25 jest zweryfikowany na tym endpoincie – nie zmieniamy go bez ponownego pomiaru
        $qs = http_build_query(['page' => $page, 'limit' => 25]);
        $finalUrl = $baseUrl . '/webapi/rest/product-stocks' . ($qs !== '' ? ('?' . $qs) : '');

        $headers = [
            'Authorization: Bearer ' . $token,
            'X-Client-Id: ' . $clientId,
            'Accept: application/json'
        ];

        $usedAuthVariant = 'B';
        $res = $http->request('GET', $finalUrl, $headers, null, $timeout);
        $httpCode = (int) ($res['http_code'] ?? 0);

        $raw = (string) ($res['raw'] ?? '');
        $rawPreview = substr($raw, 0, 300);

        $check = shoper_stocks_validate_page($res, $page, $pages);
        if ($check['fail'] !== null) {
            $failReason = $check['fail'];
            $meta['fail_page'] = $page;
            $meta['fail_http_code'] = $httpCode;
            $meta['fail_content_type'] = $res['content_type'] ?? null;
            $meta['fail_curl_error'] = $res['curl_error'] ?? null;
            $meta['fail_raw_preview'] = $rawPreview;
            // json_decode było wołane tylko na ścieżce parsowania – w innych przypadkach komunikat jest nieadekwatny
            if ($failReason === 'JSON_INVALID') {
                $meta['fail_json_error'] = json_last_error_msg();
            }
            echo "FAIL page={$page} reason={$failReason} http={$httpCode}\n";
            break;
        }

        $json = $check['json'];

        if ($pages === null) {
            $pages = (int) $json['pages'];
            $pagesTotal = $pages;

            // 'count' zapisujemy informacyjnie – semantyka pola nie jest jeszcze potwierdzona
            if (array_key_exists('count', $json)) {
                $meta['count_reported'] = (int) $json['count'];
            }
        }

        $list = $json['list'];
        $fetchedAt = date('Y-m-d H:i:s');

        $pageItems = 0;
        $pageUpserts = 0;
        foreach ($list as $item) {
            $pageItems++;

            if (!is_array($item)) {
                $skippedItems++;
                continue;
            }

            // Tożsamość rekordu w tej encji to stock_id, nie product_id
            $stockId = (int) ($item['stock_id'] ?? 0);
            if ($stockId <= 0) {
                $skippedItems++;
                continue;
            }

            // product_id = 0 NIE jest powodem pominięcia. Kolumna ma DEFAULT 0,
            // poprzednia wersja fetchera też tego nie pomijała, a bramka SKIPPED_ITEMS
            // zamieniłaby taki rekord w twardą porażkę całego sweepu.
            $productId = (int) ($item['product_id'] ?? 0);

            $itemJson = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($itemJson === false)
                $itemJson = '{}';
            $hash = sha1($itemJson);

            // Wynik execute() sprawdzamy jawnie: gdyby PDO kiedykolwiek przestało być
            // w ERRMODE_EXCEPTION, nieudany zapis cicho podbiłby liczniki, run zgłosiłby
            // 'complete', a nieostemplowany wiersz reconciliation uznałby za usunięty.
            $upsertOk = $upsert->execute([
                ':stock_id' => $stockId,
                ':product_id' => $productId,
                ':data_json' => $itemJson,
                ':data_hash' => $hash,
                ':fetched_at' => $fetchedAt,
                ':run_id' => $runId,
            ]);
            if ($upsertOk === false)
                throw new RuntimeException("UPSERT src_shoper_product_stocks nie powiodl sie (stock_id={$stockId})");

            $seenIds[$stockId] = true;
            $totalUpserts++;
            $pageUpserts++;
        }

        $itemsSeen += $pageItems;
        $distinctSeen = count($seenIds);

        echo "PAGE {$page}/{$pages} HTTP {$httpCode} ITEMS {$pageItems} UPSERTS {$pageUpserts} AUTH {$usedAuthVariant}\n";

        $page++;
        if ($page > $pages)
            break;

        // Throttle tylko między stronami – po ostatniej stronie nie ma na co czekać
        usleep(1500000);
    }

    if ($failReason === null) {
        // Duplikat stock_id w obrębie sweepu = przesunięcie paginacji
        if (($itemsSeen - $skippedItems) !== $distinctSeen) {
            $failReason = 'DUPLICATE_IDS';
            echo "FAIL reason=DUPLICATE_IDS items={$itemsSeen} skipped={$skippedItems} distinct={$distinctSeen}\n";
        } elseif ($skippedItems > 0) {
            // Pominięta pozycja = brak stempla last_seen_run_id, czyli fałszywe "usunięty" w reconciliation
            $failReason = 'SKIPPED_ITEMS';
            echo "FAIL reason=SKIPPED_ITEMS items={$itemsSeen} skipped={$skippedItems} distinct={$distinctSeen}\n";
        }
    }

    // Bramka wolumenowa – sweep nie może cicho zwrócić ułamka stocków
    if ($failReason === null && $baselineRawCount > 0) {
        $meta['coverage_ratio'] = round($distinctSeen / $baselineRawCount, 4);

        if ($distinctSeen < (int) floor($baselineRawCount * $minCoverageRatio)) {
            $failReason = 'COVERAGE_DROP';
            echo "FAIL reason=COVERAGE_DROP distinct={$distinctSeen} baseline={$baselineRawCount} min_ratio={$minCoverageRatio}\n";
        }
    }

    $sweepOk = ($failReason === null);

    $meta['fail_reason'] = $failReason;
    $meta['pages_declared'] = $pages;
    $meta['pages_fetched'] = $sweepOk ? $pages : max(0, $page - 1);
    $meta['total_upserts'] = $totalUpserts;
    $meta['skipped_items'] = $skippedItems;
    $meta['last_url'] = $finalUrl;
    $meta['last_http_code'] = $httpCode;

    if (array_key_exists('count_reported', $meta)) {
        $meta['count_mismatch'] = ((int) $meta['count_reported'] !== $distinctSeen);
    }

    $finalizeOk = finalize_sync_run(
        $pdo,
        $runId,
        $sweepOk ? 'complete' : 'failed',
        $pagesTotal,
        $itemsSeen,
        $distinctSeen,
        $meta,
        $logFile
    );

    // Nieudana finalizacja zostawia wiersz w stanie 'running' – przebieg nie może raportować sukcesu
    $runOk = $sweepOk && $finalizeOk;

    $durationMs = (int) round((microtime(true) - $start) * 1000);

    echo "DONE\n";
    echo "SWEEP_STATUS: " . ($sweepOk ? 'complete' : 'failed') . "\n";
    echo "RUN_FINALIZED: " . ($finalizeOk ? 'yes' : 'no') . "\n";
    if (!$finalizeOk) {
        echo "ERROR: finalizacja wiersza sys_sync_runs nie powiodla sie (run_id={$runId} pozostal w stanie running)\n";
    }
    echo "ITEMS_SEEN: {$itemsSeen}\n";
    echo "DISTINCT_SEEN: {$distinctSeen}\n";
    echo "TOTAL_UPSERTS: {$totalUpserts}\n";
    echo "LAST_HTTP: {$httpCode}\n";
    echo "LAST_URL: {$finalUrl}\n";
    // Podglad surowej odpowiedzi TYLKO przy porazce BRAMKI STRONY. Warunek jest celowo
    // tozsamy z regula zapisu do meta['fail_raw_preview'], zeby stdout i sys_sync_runs
    // mialy identyczny zakres — dwie rozne reguly sa nieaudytowalne.
    //
    // '!$sweepOk' bylby tu za szeroki: przy DUPLICATE_IDS, SKIPPED_ITEMS, COVERAGE_DROP,
    // HARD_CAP i WATCHDOG $rawPreview trzyma ostatnia POPRAWNA strone, czyli dane stockowe
    // dostawcy bez wartosci diagnostycznej — przyczyna jest tam agregatowa, nie odpowiedziowa.
    if (array_key_exists('fail_raw_preview', $meta)) {
        echo "RAW(first 300 chars): {$rawPreview}\n";
    }
    echo "DURATION_MS: {$durationMs}\n";

    $context = [
        'run_id' => $runId,
        'cycle_id' => $cycleId,
        'sweep_status' => $sweepOk ? 'complete' : 'failed',
        'finalize_ok' => $finalizeOk,
        'fail_reason' => $failReason,
        'last_http_code' => $httpCode,
        'last_url' => $finalUrl,
        'pages_total' => $pagesTotal,
        'items_seen' => $itemsSeen,
        'distinct_seen' => $distinctSeen,
        'total_upserts' => $totalUpserts,
        'skipped_items' => $skippedItems,
        'auth_variant_last_used' => $usedAuthVariant,
        'masked_client_id' => mask($clientId),
        'masked_token' => mask($token),
    ];

    if ($runOk) {
        $logger->info('shoper_fetch_product_stocks', 'OK', $context, $durationMs);
        $exitCode = 0;
    } else {
        $logger->error('shoper_fetch_product_stocks', 'ERROR', $context, $durationMs);
        $exitCode = 1;
    }

} catch (Throwable $e) {
    $durationMs = (int) round((microtime(true) - $start) * 1000);

    // Tresc wyjatku NIE trafia na stdout. Powod jest konkretny: wyjatek z `new Db(...)`
    // to PDOException, ktora niesie w komunikacie nazwe uzytkownika bazy i host klienta
    // ("Access denied for user '...'@'...'"), a stdout crona bywa mailowany poza serwer
    // plaintextem. Na tej sciezce $logger jeszcze nie istnieje i $runId === 0, wiec plik
    // logu jest jedynym kanalem — i ma nim pozostac.
    // Wzorzec przejety z cron/shoper_reconcile_products.php.
    $szczegolyZapisane = file_put_contents(
        $logFile,
        "[" . date('Y-m-d H:i:s') . "] BLAD: " . $e->getMessage() . "\n",
        FILE_APPEND
    );
    if ($szczegolyZapisane === false) {
        echo "ERROR: operacja przerwana. Nie udalo sie takze zapisac szczegolow do pliku logu.\n";
        echo "       Typ wyjatku: " . get_class($e) . "\n";
    } else {
        echo "ERROR: operacja przerwana. Szczegoly w {$logFile}\n";
    }

    if (!array_key_exists('fail_reason', $meta) || $meta['fail_reason'] === null) {
        $meta['fail_reason'] = 'EXCEPTION';
    }
    $meta['exception'] = $e->getMessage();

    finalize_sync_run($pdo, $runId, 'failed', $pagesTotal, $itemsSeen, $distinctSeen, $meta, $logFile);

    if (isset($logger)) {
        $logger->error('shoper_fetch_product_stocks', 'Exception', [
            'run_id' => $runId,
            'cycle_id' => $cycleId,
            'msg' => $e->getMessage(),
            'trace' => $e->getTraceAsString(),
        ], $durationMs);
    }

    $exitCode = 1;
}

$output = ob_get_clean();
$line = "[" . date('Y-m-d H:i:s') . "] HTTP: " . ($httpCode ?? 'null') . " | URL: " . ($finalUrl ?? 'null') . " | Duration: " . ($durationMs ?? 0) . " ms";
file_put_contents($logFile, $line . "\n", FILE_APPEND);

echo $output;
exit($exitCode);
