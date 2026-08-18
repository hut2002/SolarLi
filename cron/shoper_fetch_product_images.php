<?php
declare(strict_types=1);

/**
 * Cron: shoper_fetch_product_images.php
 *
 * Sweep IMAGES — Etap A: PEŁNY fetch encji `product_images` + stempel runu.
 *
 * Skrypt wykonuje ZAWSZE pełny przebieg od strony 1 (bez resume po stronach)
 * i rejestruje go w sys_sync_runs jako:
 *
 *     source = 'shoper'   entity = 'product_images'
 *
 * Kontrakt: jeden (cycle_id, source, entity) = jeden niezmienny przebieg.
 * Retry jest możliwy wyłącznie w NOWYM cycle_id.
 *
 * Każdy rekord widziany w przebiegu dostaje stempel
 * src_shoper_product_images.last_seen_run_id = id tego runu.
 *
 * Tożsamość rekordu w tej encji to gfx_id, NIE product_id — jeden produkt
 * ma wiele zdjęć, więc product_id nie jest tu unikalny.
 *
 * Zakres celowo ograniczony:
 *   - fetcher NIGDY nie usuwa wierszy z tabeli RAW
 *   - kolumna stanu rekordu (source_state) NIE jest tu ani czytana,
 *     ani zapisywana — należy do reconciliation zdjęć
 *   - skrypt nie dotyka innych tabel
 *
 * Fail-closed: status 'complete' zapada dopiero po przejściu WSZYSTKICH bramek.
 *
 * WYMAGANA MIGRACJA DDL — bez niej ten skrypt NIE ZADZIAŁA:
 *
 *     ALTER TABLE src_shoper_product_images
 *       ADD COLUMN last_seen_run_id BIGINT(20) UNSIGNED NULL DEFAULT NULL AFTER updated_at,
 *       ADD COLUMN source_state VARCHAR(16) NOT NULL DEFAULT 'present' AFTER last_seen_run_id;
 *
 * Semantyka obu kolumn jest WYMAGANA DOSŁOWNIE, nie jest kwestią gustu:
 *   - last_seen_run_id MUSI być NULL-owalne z DEFAULT NULL. Przy NOT NULL DEFAULT 0
 *     wszystkie istniejące wiersze wpadłyby w predykat `< R1` i reconciliation
 *     zaklasyfikowałby CAŁĄ tabelę jako 'missing'.
 *   - source_state MUSI być NOT NULL DEFAULT 'present'. Bez DEFAULT stan obecny
 *     wierszy byłby pusty, więc reconciliation policzyłby każdy wiersz jako
 *     przejście stanu i zatrzymał się na limicie D5 — trwale.
 * W obu błędnych wariantach skutkiem jest STOP kodem 5 przy każdym uruchomieniu.
 *
 * WERYFIKACJA PO MIGRACJI (read-only) — to jedyna bramka wyłapująca DDL wykonany
 * z błędną semantyką kolumn, czyli scenariusz opisany wyżej jako katastrofalny:
 *
 *     SHOW CREATE TABLE src_shoper_product_images;
 *     SELECT COUNT(*)                      AS wszystkie,
 *            COUNT(last_seen_run_id)       AS ze_stemplem,
 *            SUM(source_state = 'present') AS present
 *     FROM src_shoper_product_images;
 *
 * Oczekiwane: 1436 / 0 / 1436   (stan na 2026-08-17)
 * W SHOW CREATE TABLE potwierdzić dosłownie:
 *     `last_seen_run_id` bigint(20) unsigned DEFAULT NULL
 *     `source_state` varchar(16) NOT NULL DEFAULT 'present'
 *     ENGINE=InnoDB     <- warunek konieczny: na MyISAM rollBack() reconcilera
 *                          jest cichym no-opem i nieudany --apply zostawia zapis częściowy
 *
 * ROLLBACK:
 *
 *     ALTER TABLE src_shoper_product_images
 *       DROP COLUMN source_state,
 *       DROP COLUMN last_seen_run_id;
 *
 * Rollback PRZED pierwszym runem jest bezstratny. PO pierwszym runie oznacza wyłącznie
 * utratę stempli, do odtworzenia kolejnym sweepem — nie utratę danych źródłowych.
 *
 * PUŁAPKA KOLEJNOŚCI — pierwszy run PRZED migracją spala cycle_id:
 * wiersz w sys_sync_runs powstaje ZANIM wykona się pierwszy UPSERT. Uruchomienie
 * przed ALTER TABLE z jawnym --cycle-id zarejestruje run, dopiero UPSERT rzuci
 * `Unknown column`. Run zostanie domknięty jako 'failed', ale NA STAŁE zajmie klucz
 * (cycle_id, 'shoper', 'product_images'), a retry z tym samym cycle_id odbije się
 * o RUN_ALREADY_EXISTS. Danych to nie psuje (fail-closed, zero zapisu do RAW),
 * ale blokuje retry. Dlatego PIERWSZY RUN wykonać STANDALONE, bez --cycle-id —
 * przy NULL kolizja w UNIQUE nie zachodzi.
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

$logFile = __DIR__ . '/../logs/shoper_fetch_product_images.log';
$start = microtime(true);
ob_start();

// Helper to mask secrets.
//
// UWAGA: ta funkcja jest w tym pliku CELOWO NIEWYWOLYWANA (patrz komentarz przy
// 'token_set' / 'client_id_set' na koncu sweepu). Deklaracja zostaje nietknieta,
// bo otwarta pozycja backlogu wymaga poprawienia tej funkcji we WSZYSTKICH 7 plikach
// jednym ruchem — usuniecie jej tutaj rozbiloby jednolitosc celu tamtej poprawki.
// Scislosc: identycznych deklaracji jest 6 z 7 — cron/shoper_fetch_producers.php
// ma wariant odmienny. Ten plik nalezy do grupy wiekszosciowej.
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
        $zapisano = @file_put_contents(
            $logFile,
            "[" . date('Y-m-d H:i:s') . "] WARN: finalizacja sys_sync_runs nie powiodla sie: " . $e->getMessage() . "\n",
            FILE_APPEND
        );
        if ($zapisano === false) {
            echo "WARN: finalizacja sys_sync_runs nie powiodla sie. Nie udalo sie takze zapisac szczegolow do pliku logu.\n";
            echo "      Typ wyjatku: " . get_class($e) . "\n";
        } else {
            echo "WARN: finalizacja sys_sync_runs nie powiodla sie. Szczegoly w {$logFile}\n";
        }
        return false;
    }

    return true;
}

/**
 * Redaguje surową odpowiedź i skraca ją do podglądu diagnostycznego.
 *
 * Wynik trafia do DWOCH sinkow naraz: sys_sync_runs.meta['fail_raw_preview'] (czyli
 * do bazy uznanej za skompromitowana) oraz na stdout crona (bywa mailowany plaintextem).
 * Najbardziej prawdopodobnym wyzwalaczem bramki strony jest HTTP 401/403 — czyli
 * dokladnie ta odpowiedz, ktora moze odbic naglowek Authorization albo X-Client-Id.
 *
 * Redakcja idzie PRZED skroceniem: ciecie na 300. bajcie moglo rozdzielic token na pol
 * i zostawic w podgladzie jego pierwsza polowe.
 *
 * Redakcja doslowna obejmuje tylko wartosci o dlugosci >= 8 znakow. Powod: u czesci
 * instalacji Shopera client_id bywa krotka liczba — wtedy kazde jej przypadkowe
 * wystapienie (kod bledu, timestamp, identyfikator) zamienialoby sie w [REDACTED]
 * i podglad, ktory istnieje WYLACZNIE do diagnozy, stalby sie nieczytelny.
 * Wzorzec 'Bearer \S+' dziala niezaleznie od tej dlugosci.
 *
 * Funkcja jest czysta — testowalna bez configu, bez bazy i bez sieci.
 */
function shoper_images_redact_preview(string $raw, string $token, string $clientId, int $limit = 300): string
{
    $redacted = preg_replace('/Bearer\s+\S+/i', 'Bearer [REDACTED]', $raw);
    if ($redacted === null)
        $redacted = $raw; // preg_replace zwraca null wylacznie przy bledzie PCRE

    foreach ([$token, $clientId] as $sekret) {
        if (strlen($sekret) >= 8) {
            $redacted = str_replace($sekret, '[REDACTED]', $redacted);
        }
    }

    return substr($redacted, 0, $limit);
}

/**
 * Redaguje czesc userinfo w URL-u przed wypisaniem go gdziekolwiek.
 *
 * $finalUrl trafia do CZTERECH sinkow: stdout, sys_sync_runs.meta['last_url'],
 * kontekst sys_logs oraz plik logu. Jezeli shoper.base_url ma kiedykolwiek postac
 * https://user:haslo@host, poswiadczenie wychodzi wszystkimi czterema naraz
 * i redakcja podgladu odpowiedzi tego nie ratuje.
 *
 * Swiadomie NIE jest to twarda walidacja rzucajaca wyjatkiem: nie da sie sprawdzic
 * zawartosci config.php, wiec nowa sciezka STOP mogłaby zablokowac sweep z powodu,
 * ktorego nie sposob z gory zweryfikowac. Przy poprawnym base_url ta funkcja jest no-opem.
 *
 * Wymuszenie https pozostaje otwarta pozycja — redakcja logow nie chroni przed
 * wyslaniem tokenu plaintextem po sieci.
 *
 * Funkcja jest czysta — testowalna bez configu, bez bazy i bez sieci.
 */
function shoper_images_redact_url(string $url): string
{
    $out = preg_replace('#://[^/@\s]*@#', '://[REDACTED]@', $url);
    return $out === null ? $url : $out;
}

/**
 * Bramki walidacyjne jednej strony odpowiedzi Shopera dla encji product_images (fail-closed).
 * Zwraca ['fail' => kod_błędu|null, 'json' => zdekodowana_odpowiedź|null].
 * HTTP 200 nie oznacza sukcesu – strona blokady WAF potrafi przyjść jako 200 + HTML.
 */
function shoper_images_validate_page(array $res, int $page, ?int $expectedPages): array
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

    // Detekcja strony blokady WAF. MUSI stać PRZED bramką content-type, a nie po niej:
    // strona blokady przychodzi jako text/html, więc BAD_CONTENT_TYPE przesłoniłby ją
    // całkowicie i ta bramka byłaby martwym kodem.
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

    // Pusty feed nie może cicho wyzerować obrazu zdjęć
    if (count($json['list']) === 0) {
        // Nigdy nie żądamy strony powyżej zadeklarowanego 'pages', więc każda żądana strona musi mieć pozycje
        return ['fail' => ($page === 1 ? 'EMPTY_FIRST_PAGE' : 'EMPTY_PAGE'), 'json' => null];
    }

    if (array_key_exists('page', $json) && (int) $json['page'] !== $page)
        return ['fail' => 'PAGE_MISMATCH', 'json' => null];

    // Zmiana liczby stron w trakcie sweepu = niespójny obraz zdjęć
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
    // Katalog logow tworzymy JAKO PIERWSZA RZECZ, przed require config.php i przed new Db().
    // Powod: plik logu jest JEDYNYM kanalem tresci wyjatku (na stdout idzie wylacznie
    // komunikat generyczny), a najbardziej prawdopodobnym miejscem wyjatku jest wlasnie
    // polaczenie z baza. Gdyby katalog powstawal pozniej, kazda awaria polaczenia
    // konczylaby sie komunikatem "Typ wyjatku: PDOException" i niczym wiecej.
    // Nie wymaga configu — sciezka pochodzi w calosci z __DIR__.
    $logsDir = __DIR__ . '/../logs';
    if (!is_dir($logsDir)) {
        @mkdir($logsDir, 0775, true);
    }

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
    if (!$lock->acquire('shoper_fetch_product_images', 0)) {
        echo "LOCKED\n";
        $durationMs = (int) round((microtime(true) - $start) * 1000);

        $line = "[" . date('Y-m-d H:i:s') . "] HTTP: LOCKED | URL: N/A | Duration: {$durationMs} ms";
        // @ jak na pozostalych sciezkach zapisu do logu: przy niezapisywalnym logs/
        // E_WARNING wpadlby do bufora ob_start() i wyszedl na stdout z pelna sciezka.
        @file_put_contents($logFile, $line . "\n", FILE_APPEND);

        // Standalone trafione lockiem to normalna sytuacja – info.
        // W ramach cyklu etap się nie wykonał i nie ma wiersza w sys_sync_runs,
        // więc poziom logu musi być zgodny z kodem wyjścia, inaczej porażka etapu
        // byłaby niewidoczna dla kogoś przeglądającego sys_logs po błędach.
        $lockedContext = [
            'msg' => 'Script is already running',
            'cycle_id' => $cycleId,
        ];

        if ($cycleId === null) {
            $logger->info('shoper_fetch_product_images', 'LOCKED', $lockedContext, $durationMs);
        } else {
            $logger->error('shoper_fetch_product_images', 'LOCKED', $lockedContext, $durationMs);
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
    // $logsDir jest juz utworzony na samym poczatku try — patrz komentarz tam.

    // 143 strony zmierzone 2026-08-11 (sys_logs: pages=143 na każdej z 143 stron).
    // Cap 250 daje zapas na wzrost katalogu, nie będąc jednocześnie zaproszeniem
    // do nieskończonej paginacji.
    $hardCapPages = (int) ($c['images_max_pages_hard_cap'] ?? 250);
    if ($hardCapPages < 1)
        $hardCapPages = 250;

    // 143 strony x ok. 2.5 s (1.5 s throttle + request) = ok. 360 s.
    // Domyślne 600 s ze sweepu stocków byłoby tu za ciasne — ta encja ma
    // prawie trzykrotnie więcej stron niż stocki.
    $budgetSec = (int) ($c['images_sweep_budget_sec'] ?? 900);
    if ($budgetSec <= 0)
        $budgetSec = 900;

    // Minimalne pokrycie sweepu względem punktu odniesienia (bramka wolumenowa)
    $minCoverageRatio = (float) ($c['images_min_coverage_ratio'] ?? 0.9);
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
            WHERE cycle_id = :cycle_id AND source = 'shoper' AND entity = 'product_images'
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
                "RUN_ALREADY_EXISTS: run dla cycle_id={$cycleId} source=shoper entity=product_images juz istnieje"
                . " (run_id=" . (int) $existingRun['id'] . ", status=" . (string) $existingRun['status'] . ")."
                . " Wiersz nie zostal nadpisany, sweep nie zostal uruchomiony."
                . " Retry wymaga NOWEGO cycle_id."
            );
        }
    }

    $insRun = $pdo->prepare("
        INSERT INTO sys_sync_runs (cycle_id, source, entity, started_at, status)
        VALUES (:cycle_id, 'shoper', 'product_images', NOW(), 'running')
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
    // Mianownikiem NIE jest COUNT(*) z src_shoper_product_images. Ta tabela nigdy nie kasuje
    // wierszy (reconciliation zdjęć będzie je tylko oznaczał, nie usuwał), więc zawiera także
    // zdjęcia dawno podmienione w Shoperze oraz zdjęcia po usuniętych produktach. Licznik bramki
    // (distinct_seen) to zdjęcia żyjące dziś, więc stosunek do "widzianych kiedykolwiek"
    // spadałby monotonicznie i po jakimś czasie każdy poprawny sweep padałby
    // na COVERAGE_DROP na stałe.
    // Dlatego baseline bierzemy z distinct_seen ostatniego runu ze status='complete'.
    // Nie liczymy też wierszy ostemplowanych last_seen_run_id poprzedniego complete runu:
    // przebiegi zakończone 'failed' też robią UPSERT-y i nadpisują ten stempel, więc taki
    // licznik topniałby po każdej nieudanej próbie. distinct_seen jest niezmienne.
    // Bieżący run nie może tu wpaść, bo ma jeszcze status 'running'.
    $baselineStmt = $pdo->query("
        SELECT id, distinct_seen
        FROM sys_sync_runs
        WHERE source = 'shoper' AND entity = 'product_images' AND status = 'complete'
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
        // punkt odniesienia to obecny stan RAW. Pomiar wykonany 2026-08-17 na danych
        // z 2026-08-11: RAW 1436, żywy feed 1427, martwe 9 -> zapas do progu 0.9
        // wynosi 135 rekordów. Jeżeli mimo to padnie COVERAGE_DROP, blokada jest TRWAŁA
        // (bez runu 'complete' baseline przy kolejnej próbie znowu będzie liczbą z RAW)
        // i NIE WOLNO wtedy po cichu obniżyć images_min_coverage_ratio — wymagana jest
        // zapisana decyzja operatora z uzasadnieniem i datą.
        $baselineRawCount = (int) $pdo->query("SELECT COUNT(*) FROM src_shoper_product_images")->fetchColumn();
        $meta['baseline_source'] = 'raw_count_fallback';
    }

    $meta['baseline_raw_count'] = $baselineRawCount;
    if ($baselineRawCount === 0) {
        // Brak punktu odniesienia – nie ma względem czego mierzyć pokrycia
        $meta['coverage_gate_skipped'] = true;
    }

    // images_max_pages_per_run (oraz starszy alias) nie ogranicza już sweepu – sweep jest zawsze pełny.
    // Odnotowujemy wartość, żeby operator widział, że klucz z config.php jest świadomie ignorowany.
    // W odróżnieniu od stocks_max_pages_per_run ten klucz NIE jest czytany przez żaden inny
    // fetcher (zweryfikowano greppem 2026-08-17), więc nie ma tu pułapki współdzielenia.
    if (array_key_exists('images_max_pages_per_run', $c)) {
        $meta['images_max_pages_per_run_ignored'] = (int) $c['images_max_pages_per_run'];
    } elseif (array_key_exists('product_images_max_pages_per_run', $c)) {
        $meta['images_max_pages_per_run_ignored'] = (int) $c['product_images_max_pages_per_run'];
    }

    // Przestarzały plik resume – usuwamy best-effort, brak sukcesu nie może wywalić skryptu
    $staleStateFile = $logsDir . '/.shoper_images_page.state';
    if (is_file($staleStateFile)) {
        $meta['stale_state_file_removed'] = (bool) @unlink($staleStateFile);
    }

    $http = new HttpClient();

    // UPSERT statement
    $upsert = $pdo->prepare("
        INSERT INTO src_shoper_product_images
            (gfx_id, product_id, sort_order, is_main, is_hidden, extension, name, data_json, data_hash, fetched_at, last_seen_run_id, created_at, updated_at)
        VALUES
            (:gfx_id, :product_id, :sort_order, :is_main, :is_hidden, :extension, :name, :data_json, :data_hash, :fetched_at, :run_id, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            product_id = VALUES(product_id),
            sort_order = VALUES(sort_order),
            is_main = VALUES(is_main),
            is_hidden = VALUES(is_hidden),
            extension = VALUES(extension),
            name = VALUES(name),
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

        // Endpoint wołany BEZ parametru 'limit'. Rozmiar strony = 10 jest zmierzony
        // (sys_logs 2026-08-11: 143 strony, 30 pozycji na 3 strony, ostatnia strona 7).
        // limit=25 jest zweryfikowany wyłącznie na endpoincie product-stocks
        // i NIE przenosimy tego założenia przez analogię.
        $qs = http_build_query(['page' => $page]);
        $finalUrl = $baseUrl . '/webapi/rest/product-images' . ($qs !== '' ? ('?' . $qs) : '');

        // Wyłącznie wariant B (Bearer). Poprzednia wersja próbowała najpierw wariantu A
        // (X-Auth-Token) z fallbackiem na B, co dawało 2 requesty na każdą stronę.
        // sys_logs z 2026-08-11 pokazują auth_variant_last_used='B' na WSZYSTKICH
        // 143 stronach — wariant A nie zadziałał ani razu. Utrzymywanie go podwajałoby
        // ruch do endpointu z WAF-em bez żadnej korzyści.
        $headers = [
            'Authorization: Bearer ' . $token,
            'X-Client-Id: ' . $clientId,
            'Accept: application/json'
        ];

        $usedAuthVariant = 'B';
        $res = $http->request('GET', $finalUrl, $headers, null, $timeout);
        $httpCode = (int) ($res['http_code'] ?? 0);

        $raw = (string) ($res['raw'] ?? '');

        // Redakcja + skrocenie w jednym miejscu, czysta funkcja — patrz jej docblock.
        $rawPreview = shoper_images_redact_preview($raw, $token, $clientId);

        $check = shoper_images_validate_page($res, $page, $pages);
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

            // 'count' zapisujemy informacyjnie – semantyka pola jest potwierdzona
            // WYŁĄCZNIE dla endpointu product-stocks (2026-08-17) i nie zakładamy jej
            // tutaj przez analogię. Bramka COUNT_MISMATCH świadomie NIE jest egzekwowana.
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

            // Tożsamość rekordu w tej encji to gfx_id, nie product_id — jeden produkt
            // ma wiele zdjęć, więc product_id nie jest unikalny i nie nadaje się
            // ani na klucz UPSERT-u, ani na licznik distinct_seen.
            $gfxId = (int) ($item['gfx_id'] ?? 0);
            if ($gfxId <= 0) {
                $skippedItems++;
                continue;
            }

            // product_id = 0 NIE jest powodem pominięcia. Poprzednia wersja fetchera
            // też tego nie pomijała, a bramka SKIPPED_ITEMS zamieniłaby taki rekord
            // w twardą porażkę całego sweepu.
            // Uwaga: w TEJ tabeli product_id to `int(10) unsigned NOT NULL` BEZ DEFAULT
            // (DEFAULT 0 ma dopiero src_shoper_product_stocks) — wartość jest jednak
            // zawsze jawnie bindowana, więc zachowanie jest identyczne.
            $productId = (int) ($item['product_id'] ?? 0);

            // Mapowanie pól zachowane 1:1 z poprzednią wersją fetchera:
            // 'order' -> sort_order, 'hidden' -> is_hidden, 'main' -> is_main.
            $sortOrder = (int) ($item['order'] ?? 0);
            $isHidden = (int) ($item['hidden'] ?? 0);
            $isMain = (int) ($item['main'] ?? 0);

            $extension = isset($item['extension']) ? (string) $item['extension'] : null;
            $name = isset($item['name']) ? (string) $item['name'] : null;

            $itemJson = json_encode($item, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            if ($itemJson === false)
                $itemJson = '{}';
            $hash = sha1($itemJson);

            // Wynik execute() sprawdzamy jawnie: gdyby PDO kiedykolwiek przestało być
            // w ERRMODE_EXCEPTION, nieudany zapis cicho podbiłby liczniki, run zgłosiłby
            // 'complete', a nieostemplowany wiersz reconciliation uznałby za usunięty.
            $upsertOk = $upsert->execute([
                ':gfx_id' => $gfxId,
                ':product_id' => $productId,
                ':sort_order' => $sortOrder,
                ':is_main' => $isMain ? 1 : 0,
                ':is_hidden' => $isHidden ? 1 : 0,
                ':extension' => $extension,
                ':name' => $name,
                ':data_json' => $itemJson,
                ':data_hash' => $hash,
                ':fetched_at' => $fetchedAt,
                ':run_id' => $runId,
            ]);
            if ($upsertOk === false)
                throw new RuntimeException("UPSERT src_shoper_product_images nie powiodl sie (gfx_id={$gfxId})");

            $seenIds[$gfxId] = true;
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
        // Duplikat gfx_id w obrębie sweepu = przesunięcie paginacji
        if (($itemsSeen - $skippedItems) !== $distinctSeen) {
            $failReason = 'DUPLICATE_IDS';
            echo "FAIL reason=DUPLICATE_IDS items={$itemsSeen} skipped={$skippedItems} distinct={$distinctSeen}\n";
        } elseif ($skippedItems > 0) {
            // Pominięta pozycja = brak stempla last_seen_run_id, czyli fałszywe "usunięty" w reconciliation
            $failReason = 'SKIPPED_ITEMS';
            echo "FAIL reason=SKIPPED_ITEMS items={$itemsSeen} skipped={$skippedItems} distinct={$distinctSeen}\n";
        }
    }

    // Bramka wolumenowa – sweep nie może cicho zwrócić ułamka zdjęć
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
    $meta['last_url'] = shoper_images_redact_url($finalUrl);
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
    echo "LAST_URL: " . shoper_images_redact_url($finalUrl) . "\n";
    // Podglad surowej odpowiedzi TYLKO przy porazce BRAMKI STRONY. Warunek jest celowo
    // tozsamy z regula zapisu do meta['fail_raw_preview'], zeby stdout i sys_sync_runs
    // mialy identyczny zakres — dwie rozne reguly sa nieaudytowalne.
    //
    // '!$sweepOk' bylby tu za szeroki: przy DUPLICATE_IDS, SKIPPED_ITEMS, COVERAGE_DROP,
    // HARD_CAP i WATCHDOG $rawPreview trzyma ostatnia POPRAWNA strone, czyli dane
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
        'last_url' => shoper_images_redact_url($finalUrl),
        'pages_total' => $pagesTotal,
        'items_seen' => $itemsSeen,
        'distinct_seen' => $distinctSeen,
        'total_upserts' => $totalUpserts,
        'skipped_items' => $skippedItems,
        'auth_variant_last_used' => $usedAuthVariant,
        // Swiadomie NIE wolamy tu mask(). Funkcja zostaje nietknieta w 7 plikach
        // (kontrakt ja zamraza, bo poprawka w jednym pliku nie zamyka wycieku
        // i tworzy druga konwencje maskowania tego samego tokenu) — ale zamrozenie
        // FUNKCJI nie jest tozsame z obowiazkiem jej WYWOLYWANIA.
        // mask() ujawnia 6 pierwszych znakow tokenu ORAZ jego dokladna dlugosc,
        // przy KAZDYM runie, do sys_logs, czyli do bazy uznanej za skompromitowana.
        // Na tej sciezce (sukces) nie niesie to zadnej informacji diagnostycznej ponad
        // "ustawiony", bo oba pola sa wczesniej twardo walidowane na niepustosc
        // i pusta wartosc rzuca wyjatkiem, zanim dojdzie do pierwszego requestu.
        'token_set' => $token !== '',
        'client_id_set' => $clientId !== '',
    ];

    if ($runOk) {
        $logger->info('shoper_fetch_product_images', 'OK', $context, $durationMs);
        $exitCode = 0;
    } else {
        $logger->error('shoper_fetch_product_images', 'ERROR', $context, $durationMs);
        $exitCode = 1;
    }

} catch (Throwable $e) {
    $durationMs = (int) round((microtime(true) - $start) * 1000);

    // Tresc wyjatku NIE trafia na stdout. Powod jest konkretny: wyjatek z `new Db(...)`
    // to PDOException, ktora niesie w komunikacie nazwe uzytkownika bazy i host klienta
    // ("Access denied for user '...'@'...'"), a stdout crona bywa mailowany poza serwer
    // plaintextem. Na tej sciezce $logger jeszcze nie istnieje i $runId === 0, wiec plik
    // logu jest jedynym kanalem — i ma nim pozostac.
    $szczegolyZapisane = @file_put_contents(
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

    // Awaryjne logowanie opakowane w try/catch: wyjatek rzucony wewnatrz bloku catch
    // nie jest lapany przez ten sam try. Gdy padlo polaczenie DB, $logger->error()
    // rzucilby ponownie i skrypt zakonczylby sie uncaught fatal z pelnym komunikatem
    // i stack trace, z kodem wyjscia 255 zamiast 1.
    if (isset($logger)) {
        try {
            $logger->error('shoper_fetch_product_images', 'Exception', [
                'run_id' => $runId,
                'cycle_id' => $cycleId,
                'msg' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ], $durationMs);
        } catch (Throwable $logException) {
            @file_put_contents(
                $logFile,
                "[" . date('Y-m-d H:i:s') . "] WARN: zapis do sys_logs nie powiodl sie: " . $logException->getMessage() . "\n",
                FILE_APPEND
            );
        }
    }

    $exitCode = 1;
}

$output = ob_get_clean();
$line = "[" . date('Y-m-d H:i:s') . "] HTTP: " . ($httpCode ?? 'null') . " | URL: " . shoper_images_redact_url((string) ($finalUrl ?? 'null')) . " | Duration: " . ($durationMs ?? 0) . " ms";
// Tu bufor jest JUZ zamkniety (linia wyzej), wiec uzasadnienie "E_WARNING wpadlby
// do bufora ob_start()" — obowiazujace przy pozostalych zapisach — tutaj NIE obowiazuje.
// @ zostaje wylacznie po to, zeby nie wypisac sciezki filesystemu, ale cichej utraty
// linii podsumowania nie przemilczamy: bez tego operator dostaje odsylacz do pliku,
// w ktorym nic nie ma. Ta sama zasada, co w raport() w reconcilerze.
if (@file_put_contents($logFile, $line . "\n", FILE_APPEND) === false) {
    echo "WARN: nie udalo sie dopisac linii podsumowania do pliku logu.\n";
}

echo $output;
exit($exitCode);
