<?php
declare(strict_types=1);

/**
 * Cron: shoper_reconcile_products.php
 *
 * PATCH 2 — reconciliation src_shoper_products.
 *
 * Klasyfikuje rekordy RAW na podstawie DWÓCH ostatnich KOMPLETNYCH runów
 * sweepu produktów (R0 = najnowszy, R1 = poprzedni) i oznacza kolumnę
 * source_state. Nie kasuje wierszy. Nie dotyka tabeli products.
 *
 * Decyzje operatora:
 *   D1  klasyfikacja z dwóch ostatnich kompletnych runów (R1 / R0)
 *   D2  products.availability_status NIE jest ruszane
 *   D3  dry-run oznacza literalnie ZERO WRITE do bazy, także do sys_logs;
 *       raport idzie na stdout i do pliku w logs/
 *   D4  zaakceptowana semantyka historii
 *   D5  bezwzględny safety limit: 20 FAKTYCZNYCH PRZEJŚĆ STANU w jednym
 *       uruchomieniu, we wszystkich kierunkach — także przy powrocie
 *       missing/suspect -> present. Dokładnie 20 jest dozwolone,
 *       STOP dopiero przy > 20.
 *       Limit NIE dotyczy populacji rekordów 'missing'. Stan 'missing'
 *       jest lepki: raz wycofany produkt ma zamrożony stempel, a każdy
 *       kolejny complete run oddala go od R1, więc populacja rośnie
 *       monotonicznie. Limit na populacji wyłączyłby ten mechanizm
 *       na stałe po ~21 wycofanych produktach.
 *   D6  predykat MUSI obsłużyć NULL (NULL < R0 daje NULL, nie TRUE)
 *   D7  klasyfikacja trójstanowa:
 *         last_seen_run_id = R0                     -> present
 *         last_seen_run_id = R1                     -> suspect
 *         last_seen_run_id IS NULL OR < R1          -> missing
 *       Cokolwiek innego (np. stempel z runu 'failed' w przedziale (R1, R0))
 *       to stan NIEZDEFINIOWANY -> STOP. Nie zgadujemy.
 *
 * Tryby:
 *   (domyślnie)  dry-run — ZERO zapisu do bazy
 *   --apply      tryb zapisu — wymaga osobnej zgody operatora
 *
 * Kody wyjścia:
 *   0  sukces
 *   1  nieoczekiwany wyjątek
 *   2  błędny argument
 *   3  mniej niż dwa kompletne runy
 *   4  stan niezdefiniowany w klasyfikacji
 *   5  przekroczony safety limit D5
 *   6  LOCKED — inna instancja już działa
 *   7  uruchomienie spoza CLI
 */

// --- Bramka CLI ---------------------------------------------------------
// Katalog aplikacji był w przeszłości osiągalny po HTTP. Ten skrypt nigdy
// nie może dać się wywołać przez przeglądarkę.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

/**
 * Bezwzględny limit z decyzji D5 — liczony jako liczba FAKTYCZNYCH PRZEJŚĆ STANU
 * w jednym uruchomieniu (count($doZmiany)), we wszystkich kierunkach.
 * NIE jest to limit populacji rekordów 'missing' — ta rośnie monotonicznie
 * i limit na niej wyłączyłby mechanizm na stałe. Szczegóły w nagłówku pliku.
 */
const SAFETY_LIMIT = 20;

$start = microtime(true);
$logFile = __DIR__ . '/../logs/shoper_reconcile_products.log';

/** Pisze jednocześnie na stdout i do pliku logu. Plik jest jedynym trwałym śladem dry-runu. */
function raport(string $tekst, string $logFile): void
{
    static $ostrzezonoOZapisie = false;

    echo $tekst;

    // Bez @: cichy blad zapisu oznaczalby, ze raport dry-runu istnieje wylacznie
    // na stdout, a operator dostaje odsylacz do pustego pliku. Ostrzegamy raz.
    if (file_put_contents($logFile, $tekst, FILE_APPEND) === false && !$ostrzezonoOZapisie) {
        $ostrzezonoOZapisie = true;
        fwrite(STDERR, "UWAGA: nie udalo sie zapisac do {$logFile}. Raport istnieje tylko na stdout.\n");
    }
}

// --- Parsowanie argumentów (przed ładowaniem configu) -------------------
$applyMode = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $applyMode = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uzycie: php shoper_reconcile_products.php [--apply]\n";
        echo "  (bez flagi)  dry-run, ZERO zapisu do bazy\n";
        echo "  --apply      tryb zapisu source_state\n";
        exit(0);
    } else {
        fwrite(STDERR, "STOP: nieznany argument: {$arg}\n");
        exit(2);
    }
}

/**
 * Cała logika. Zwraca kod wyjścia zamiast wołać exit(), żeby blok finally
 * w wywołującym faktycznie się wykonał — exit() w PHP pomija finally.
 */
function wykonaj(bool $applyMode, string $logFile, float $start, ?CronLock &$lock): int
{
    $mode = $applyMode ? 'APPLY' : 'DRY-RUN';
    $stempelCzasu = date('Y-m-d H:i:s');
    raport("\n=== shoper_reconcile_products | {$stempelCzasu} | tryb: {$mode} ===\n", $logFile);

    $config = require __DIR__ . '/../config.php';

    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/CronLock.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();

    // Nazwa bazy w naglowku raportu. Bez hosta, uzytkownika i hasla — sama nazwa
    // wystarczy, zeby operator zobaczyl, do czego skrypt zaraz napisze przy --apply.
    $nazwaBazy = (string) ($config['db']['name'] ?? '(nieznana)');
    raport("baza: {$nazwaBazy}\n", $logFile);

    // Logger CELOWO nie jest ładowany w dry-run: lib/Logger.php robi
    // INSERT INTO sys_logs, co złamałoby D3 (ZERO WRITE do bazy).
    $lock = new CronLock($pdo);
    if (!$lock->acquire('shoper_reconcile_products', 0)) {
        raport("LOCKED — inna instancja juz dziala\n", $logFile);
        return 6;
    }

    // --- Ustalenie R0 i R1 ---------------------------------------------
    // Predykat z D1 dosłownie: tylko kompletne runy tego samego źródła
    // i tej samej encji. sys_sync_runs obsługuje wiele encji i docelowo
    // wielu dostawców, więc brak filtra byłby gotowym błędem.
    $runs = $pdo->query("
        SELECT id, started_at, distinct_seen
        FROM sys_sync_runs
        WHERE status = 'complete'
          AND source = 'shoper'
          AND entity = 'products'
        ORDER BY id DESC
        LIMIT 2
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (count($runs) < 2) {
        $ile = count($runs);
        raport("STOP: potrzebne sa DWA kompletne runy (complete/shoper/products). Znaleziono: {$ile}.\n", $logFile);
        raport("      Klasyfikacja bez tej podstawy bylaby zgadywaniem.\n", $logFile);
        return 3;
    }

    $r0 = (int) $runs[0]['id'];
    $r1 = (int) $runs[1]['id'];

    raport("R0 (najnowszy complete) = {$r0}  started_at={$runs[0]['started_at']}  distinct_seen={$runs[0]['distinct_seen']}\n", $logFile);
    raport("R1 (poprzedni complete) = {$r1}  started_at={$runs[1]['started_at']}  distinct_seen={$runs[1]['distinct_seen']}\n\n", $logFile);

    // --- Klasyfikacja ---------------------------------------------------
    // D7 zapisane DOSŁOWNIE, bez 'ELSE missing'. Powód: runy zakonczone
    // 'failed' też stemplują wiersze (shoper_fetch_products.php upsertuje
    // last_seen_run_id na każdej stronie, zanim wiadomo, czy run się uda),
    // więc rekord może nieść stempel z przedziału (R1, R0) albo > R0.
    // Takie przypadki trafiają do 'undefined' i zatrzymują skrypt.
    //
    // D6: NULL obsłużony jawnie. Predykat 'last_seen_run_id < R0' sam
    // w sobie NIE łapie NULL-i, bo NULL < liczba daje NULL, nie TRUE.
    $classify = $pdo->prepare("
        SELECT
            product_id,
            last_seen_run_id,
            source_state AS stan_obecny,
            fetched_at,
            CASE
                WHEN last_seen_run_id = :r0        THEN 'present'
                WHEN last_seen_run_id = :r1        THEN 'suspect'
                WHEN last_seen_run_id IS NULL      THEN 'missing'
                WHEN last_seen_run_id < :r1b       THEN 'missing'
                ELSE 'undefined'
            END AS stan_docelowy
        FROM src_shoper_products
        ORDER BY product_id
    ");
    $classify->execute([':r0' => $r0, ':r1' => $r1, ':r1b' => $r1]);
    $rows = $classify->fetchAll(PDO::FETCH_ASSOC);

    $buckets = ['present' => [], 'suspect' => [], 'missing' => [], 'undefined' => []];
    $doZmiany = [];

    foreach ($rows as $row) {
        $target = (string) $row['stan_docelowy'];
        $buckets[$target][] = $row;
        if ($target !== 'undefined' && (string) $row['stan_obecny'] !== $target) {
            $doZmiany[] = [
                'product_id' => (int) $row['product_id'],
                'stan_obecny' => (string) $row['stan_obecny'],
                'stan_docelowy' => $target,
                'stempel' => $row['last_seen_run_id'] === null ? null : (int) $row['last_seen_run_id'],
            ];
        }
    }

    $liczbaPresent = count($buckets['present']);
    $liczbaSuspect = count($buckets['suspect']);
    $liczbaMissing = count($buckets['missing']);
    $liczbaUndefined = count($buckets['undefined']);
    $liczbaNiePresent = $liczbaSuspect + $liczbaMissing;
    $razem = count($rows);

    // Podsumowanie DRUKUJEMY ZAWSZE, takze przed STOP-em na stanie niezdefiniowanym.
    // Operator potrzebuje kontekstu (ile czego) wlasnie wtedy, gdy cos jest nie tak.
    raport("--- KLASYFIKACJA ---\n", $logFile);
    raport("rekordow w src_shoper_products : {$razem}\n", $logFile);
    raport("present                        : {$liczbaPresent}\n", $logFile);
    raport("suspect                        : {$liczbaSuspect}\n", $logFile);
    raport("missing                        : {$liczbaMissing}\n", $logFile);
    raport("undefined                      : {$liczbaUndefined}\n", $logFile);
    raport("razem inne niz present         : {$liczbaNiePresent}\n\n", $logFile);

    // --- STOP na stanie niezdefiniowanym --------------------------------
    if ($buckets['undefined'] !== []) {
        raport("STOP: {$liczbaUndefined} rekordow ma stempel spoza {R0, R1} i niemniejszy od R1.\n", $logFile);
        raport("      Najczestsza przyczyna: run zakonczony 'failed' PO ostatnim 'complete'.\n", $logFile);
        raport("      Fetcher stempluje wiersze na kazdej stronie, zanim wiadomo, czy run sie uda,\n", $logFile);
        raport("      wiec nieudany przebieg zostawia stemple z numerem wyzszym niz R0.\n", $logFile);
        raport("      Reconciliation odblokuje sie po nastepnym kompletnym runie.\n", $logFile);
        raport("      D7 nie definiuje tego przypadku — nie zgadujemy.\n", $logFile);
        foreach (array_slice($buckets['undefined'], 0, 50) as $row) {
            raport("      product_id={$row['product_id']} last_seen_run_id={$row['last_seen_run_id']}\n", $logFile);
        }
        return 4;
    }

    foreach (['suspect', 'missing'] as $stan) {
        if ($buckets[$stan] === []) {
            continue;
        }
        raport("--- {$stan} ---\n", $logFile);
        foreach ($buckets[$stan] as $row) {
            $stamp = $row['last_seen_run_id'] === null ? 'NULL' : (string) $row['last_seen_run_id'];
            raport("  product_id={$row['product_id']}  last_seen_run_id={$stamp}  fetched_at={$row['fetched_at']}  stan_obecny={$row['stan_obecny']}\n", $logFile);
        }
        raport("\n", $logFile);
    }

    $liczbaZmian = count($doZmiany);

    raport("--- ZMIANY DO WYKONANIA ---\n", $logFile);
    raport("liczba przejsc stanu           : {$liczbaZmian}  (limit D5: " . SAFETY_LIMIT . ")\n", $logFile);
    if ($doZmiany === []) {
        raport("brak — stan w bazie jest juz zgodny z klasyfikacja\n", $logFile);
    } else {
        foreach ($doZmiany as $z) {
            raport("  product_id={$z['product_id']}  {$z['stan_obecny']} -> {$z['stan_docelowy']}\n", $logFile);
        }
    }
    raport("\n", $logFile);

    // --- Bramka D5 -------------------------------------------------------
    // Limit dotyczy FAKTYCZNYCH PRZEJSC STANU w tym uruchomieniu, nie populacji
    // rekordow 'missing'. Populacja rosnie monotonicznie (stan lepki), wiec limit
    // na niej wylaczylby mechanizm na stale. Liczone sa wszystkie kierunki,
    // takze powrot missing/suspect -> present.
    if ($liczbaZmian > SAFETY_LIMIT) {
        raport("STOP: {$liczbaZmian} przejsc stanu przekracza limit " . SAFETY_LIMIT . ".\n", $logFile);
        raport("      Zaden zapis nie zostal wykonany. Wymagana analiza czlowieka.\n", $logFile);
        return 5;
    }

    // --- Tryb dry-run: koniec, ZERO zapisu do bazy ------------------------
    if (!$applyMode) {
        $czas = (int) round((microtime(true) - $start) * 1000);
        raport("DRY-RUN ZAKONCZONY. Zaden zapis do bazy nie zostal wykonany.\n", $logFile);
        raport("Czas: {$czas} ms\n", $logFile);
        return 0;
    }

    if ($doZmiany === []) {
        raport("APPLY: brak zmian do zapisania.\n", $logFile);
        return 0;
    }

    // --- Tryb --apply: zapis ---------------------------------------------
    require __DIR__ . '/../lib/Logger.php';
    $logger = new Logger($pdo);

    // WHERE zawiera null-safe kontrole stempla (<=>). Klasyfikacja powstala
    // poza transakcja, a fetcher ma WLASNA nazwe blokady, wiec moze rownolegle
    // ostemplowac wiersz. Fetcher nie zmienia source_state, wiec sam warunek
    // na source_state tego nie wykryje. Niezgodnosc licznikow -> rollback.
    $update = $pdo->prepare("
        UPDATE src_shoper_products
        SET source_state = :stan
        WHERE product_id = :pid
          AND source_state <> :stan_check
          AND last_seen_run_id <=> :stempel
    ");

    $pdo->beginTransaction();
    $zmienione = 0;

    try {
        // Kontrola, czy swiat nie ruszyl sie od momentu klasyfikacji.
        $r0Teraz = (int) $pdo->query("
            SELECT id FROM sys_sync_runs
            WHERE status = 'complete' AND source = 'shoper' AND entity = 'products'
            ORDER BY id DESC LIMIT 1
        ")->fetchColumn();

        if ($r0Teraz !== $r0) {
            throw new RuntimeException("R0 zmienil sie w trakcie ({$r0} -> {$r0Teraz}). Rollback.");
        }

        foreach ($doZmiany as $z) {
            $ok = $update->execute([
                ':stan' => $z['stan_docelowy'],
                ':pid' => $z['product_id'],
                ':stan_check' => $z['stan_docelowy'],
                ':stempel' => $z['stempel'],
            ]);
            if ($ok === false) {
                throw new RuntimeException("UPDATE nie powiodl sie dla product_id={$z['product_id']}");
            }
            $zmienione += $update->rowCount();
        }

        if ($zmienione !== count($doZmiany)) {
            throw new RuntimeException(
                "Niezgodnosc licznikow: zmieniono {$zmienione}, oczekiwano " . count($doZmiany)
                . ". Prawdopodobnie rownolegly fetcher zmienil stempel. Rollback."
            );
        }

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    $czas = (int) round((microtime(true) - $start) * 1000);
    raport("APPLY ZAKONCZONY. Zmieniono {$zmienione} rekordow.\n", $logFile);
    raport("Czas: {$czas} ms\n", $logFile);

    // Audyt: sys_logs ma niesc konkretne product_id, nie same liczniki.
    // D5 ogranicza liste do <= 20 pozycji, wiec koszt jest znikomy.
    // Blad audytu nie moze przewrocic kodu wyjscia po udanym commicie.
    try {
        $logger->info('shoper_reconcile_products', 'RECONCILE_OK', [
            'r0' => $r0,
            'r1' => $r1,
            'present' => $liczbaPresent,
            'suspect' => $liczbaSuspect,
            'missing' => $liczbaMissing,
            'zmienione' => $zmienione,
            'produkty' => $doZmiany,
        ], $czas);
    } catch (Throwable $e) {
        raport("UWAGA: zapis do sys_logs nie powiodl sie. Zmiany w src_shoper_products SA zapisane.\n", $logFile);
    }

    return 0;
}

// --- Uruchomienie -------------------------------------------------------
$lock = null;
$exitCode = 1;

try {
    $exitCode = wykonaj($applyMode, $logFile, $start, $lock);
} catch (Throwable $e) {
    // Na stderr trafia komunikat generyczny: wyjatki PDO przy nieudanym
    // polaczeniu niosa login i host bazy, a stderr moze isc do maila crona.
    // Pelna tresc wyjatku idzie WYLACZNIE do pliku: wyjatki PDO przy nieudanym
    // polaczeniu niosa uzytkownika i host bazy, a stderr moze trafic do maila crona.
    $zapisano = file_put_contents($logFile, "BLAD: " . $e->getMessage() . "\n", FILE_APPEND);
    if ($zapisano === false) {
        fwrite(STDERR, "BLAD: operacja przerwana. Nie udalo sie takze zapisac szczegolow do {$logFile}.\n");
        fwrite(STDERR, "      Typ wyjatku: " . get_class($e) . "\n");
    } else {
        fwrite(STDERR, "BLAD: operacja przerwana. Szczegoly w {$logFile}\n");
    }
    $exitCode = 1;
} finally {
    if ($lock !== null) {
        $lock->release();
    }
}

exit($exitCode);
