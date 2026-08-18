<?php
declare(strict_types=1);

/**
 * Cron: shoper_reconcile_product_stocks.php
 *
 * Etap B — reconciliation src_shoper_product_stocks.
 *
 * Klasyfikuje rekordy RAW na podstawie DWÓCH ostatnich KOMPLETNYCH runów
 * sweepu stocków (R0 = najnowszy, R1 = poprzedni) i oznacza kolumnę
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
 *       jest lepki: raz wycofany stock ma zamrożony stempel, a każdy
 *       kolejny complete run oddala go od R1, więc populacja rośnie
 *       monotonicznie. Limit na populacji wyłączyłby ten mechanizm
 *       na stałe po ~21 wycofanych stockach.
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
 *
 * DŁUG TECHNICZNY — świadomie przyjęty przy Etapie B:
 * Ten plik jest DRUGĄ kopią logiki reconciliation (pierwsza:
 * cron/shoper_reconcile_products.php). Decyzja operatora z 2026-08-18:
 * kopia zamiast ekstrakcji, bo shoper_reconcile_products.php ma status
 * LOCAL TESTED / PASS i stoi w kolejce deployu.
 * WYZWALACZ: trzecia encja (IMAGES) = ekstrakcja wspólnej warstwy OBOWIĄZKOWA.
 * Do tego czasu decyzje D5 (SAFETY_LIMIT) i D7 (klasyfikacja) muszą być
 * zmieniane PARAMI w obu plikach. Zmiana w jednym = cicha rozbieżność bramki
 * bezpieczeństwa.
 *
 * ZNANE, ŚWIADOME ROZBIEŻNOŚCI wobec shoper_reconcile_products.php.
 * Ten plik ma DWA zabezpieczenia, których wzorzec NIE MA. Rozbieżność jest
 * zamierzona i udokumentowana tutaj, żeby nie była cicha:
 *   1. rollBack() jest strzeżony przez inTransaction() — bez tego rollBack()
 *      na martwej transakcji zastępuje pierwotną przyczynę błędu swoją własną
 *   2. domknięcie ścieżki, w której CronLock rzuca przy zwalnianiu blokady.
 *      Składa się z TRZECH części i działa WYŁĄCZNIE w komplecie:
 *        (a) try/catch wokół $lock->release() w bloku finally
 *        (b) unset($e) na końcu bloku catch — bez tego stack trace wyjątku
 *            trzyma własny refcount na obiekcie CronLock, odczytany ze slotu
 *            argumentu w chwili rzutu, więc $lock = null niczego nie zwalnia
 *        (c) jawne $lock = null w finally, też w try
 *      Powód: CronLock::release() ustawia $locked = false dopiero po udanym
 *      execute(), więc po rzucie destruktor woła release() ponownie. Bez
 *      kompletu (a)+(b)+(c) kończy się to uncaught fatal przy shutdownie:
 *      kod 255 zamiast 1 i stack trace na stdout.
 *      To jest obejście lokalne. WŁAŚCIWA naprawa leży w lib/CronLock.php
 *      ($locked = false PRZED execute(), albo try/catch w __destruct())
 *      i dotyczy wszystkich cronów — jest poza kontraktem Etapu B.
 * Przy ekstrakcji wspólnej warstwy OBIE pozycje mają trafić do wersji wspólnej,
 * a przy punkcie 2 — WSZYSTKIE TRZY jego części. Przeniesienie części
 * przywraca defekt, dając przy tym pisemne potwierdzenie, że go nie ma.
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
$logFile = __DIR__ . '/../logs/shoper_reconcile_product_stocks.log';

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
        echo "Uzycie: php shoper_reconcile_product_stocks.php [--apply]\n";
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

    // Katalog logow nie jest wersjonowany (.gitignore), wiec na swiezym checkoucie
    // i po swiezym deployu moze nie istniec. Bez niego pierwsze wywolanie raport()
    // nie zapisze nic do pliku — a w dry-run plik jest JEDYNYM trwalym sladem,
    // bo Logger jest wtedy celowo nieladowany (D3). Best-effort: nieudany mkdir
    // nie moze przewrocic skryptu, raport() ma wlasna obsluge bledu zapisu.
    $logsDir = dirname($logFile);
    if (!is_dir($logsDir)) {
        @mkdir($logsDir, 0775, true);
    }

    raport("\n=== shoper_reconcile_product_stocks | {$stempelCzasu} | tryb: {$mode} ===\n", $logFile);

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
    if (!$lock->acquire('shoper_reconcile_product_stocks', 0)) {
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
          AND entity = 'product_stocks'
        ORDER BY id DESC
        LIMIT 2
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (count($runs) < 2) {
        $ile = count($runs);
        raport("STOP: potrzebne sa DWA kompletne runy (complete/shoper/product_stocks). Znaleziono: {$ile}.\n", $logFile);
        raport("      Klasyfikacja bez tej podstawy bylaby zgadywaniem.\n", $logFile);
        return 3;
    }

    $r0 = (int) $runs[0]['id'];
    $r1 = (int) $runs[1]['id'];

    raport("R0 (najnowszy complete) = {$r0}  started_at={$runs[0]['started_at']}  distinct_seen={$runs[0]['distinct_seen']}\n", $logFile);
    raport("R1 (poprzedni complete) = {$r1}  started_at={$runs[1]['started_at']}  distinct_seen={$runs[1]['distinct_seen']}\n\n", $logFile);

    // --- Klasyfikacja ---------------------------------------------------
    // D7 zapisane DOSŁOWNIE, bez 'ELSE missing'. Powód: runy zakonczone
    // 'failed' też stemplują wiersze (shoper_fetch_product_stocks.php upsertuje
    // last_seen_run_id na każdej stronie, zanim wiadomo, czy run się uda),
    // więc rekord może nieść stempel z przedziału (R1, R0) albo > R0.
    // Takie przypadki trafiają do 'undefined' i zatrzymują skrypt.
    //
    // D6: NULL obsłużony jawnie. Predykat 'last_seen_run_id < R0' sam
    // w sobie NIE łapie NULL-i, bo NULL < liczba daje NULL, nie TRUE.
    //
    // product_id jest kolumną WYŁĄCZNIE informacyjną — pozwala operatorowi
    // zobaczyć, którego produktu dotyczy stock. Nie bierze udziału
    // w klasyfikacji ani w WHERE UPDATE-u.
    $classify = $pdo->prepare("
        SELECT
            stock_id,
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
        FROM src_shoper_product_stocks
        ORDER BY stock_id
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
                'stock_id' => (int) $row['stock_id'],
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
    raport("rekordow w src_shoper_product_stocks : {$razem}\n", $logFile);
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
            raport("      stock_id={$row['stock_id']}  product_id={$row['product_id']}  last_seen_run_id={$row['last_seen_run_id']}\n", $logFile);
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
            raport("  stock_id={$row['stock_id']}  product_id={$row['product_id']}  last_seen_run_id={$stamp}  fetched_at={$row['fetched_at']}  stan_obecny={$row['stan_obecny']}\n", $logFile);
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
            raport("  stock_id={$z['stock_id']}  product_id={$z['product_id']}  {$z['stan_obecny']} -> {$z['stan_docelowy']}\n", $logFile);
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
        raport("\n", $logFile);
        raport("      NIE PODNOS TEGO LIMITU w reakcji na ten STOP.\n", $logFile);
        raport("      To sygnal problemu z pokryciem sweepu, a nie za ciasny prog.\n", $logFile);
        raport("      Bramka pokrycia dopuszcza run 'complete' przy ok. 90% pozycji,\n", $logFile);
        raport("      wiec jeden ubogi sweep potrafi wygenerowac dziesiatki falszywych\n", $logFile);
        raport("      przejsc 'present' -> 'suspect'. Drugi ubogi sweep z rzedu przesuwa\n", $logFile);
        raport("      te same rekordy do 'missing' — i dopiero to wylacza z buildu CALY\n", $logFile);
        raport("      produkt, ktory ma taki stock w allowliscie. Builder celowo NIE\n", $logFile);
        raport("      reaguje na 'suspect', wiec ten STOP jest ostrzezeniem przed drugim\n", $logFile);
        raport("      ubogim sweepem, a nie sygnalem, ze produkty juz zostaly wygaszone.\n", $logFile);
        raport("      Wlasciwa reakcja: zbadaj pokrycie ostatniego kompletnego runu\n", $logFile);
        raport("      i w razie potrzeby powtorz pelny sweep stockow przed reconciliation.\n", $logFile);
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
        UPDATE src_shoper_product_stocks
        SET source_state = :stan
        WHERE stock_id = :sid
          AND source_state <> :stan_check
          AND last_seen_run_id <=> :stempel
    ");

    $pdo->beginTransaction();
    $zmienione = 0;

    try {
        // Kontrola, czy swiat nie ruszyl sie od momentu klasyfikacji.
        $r0Teraz = (int) $pdo->query("
            SELECT id FROM sys_sync_runs
            WHERE status = 'complete' AND source = 'shoper' AND entity = 'product_stocks'
            ORDER BY id DESC LIMIT 1
        ")->fetchColumn();

        if ($r0Teraz !== $r0) {
            throw new RuntimeException("R0 zmienil sie w trakcie ({$r0} -> {$r0Teraz}). Rollback.");
        }

        foreach ($doZmiany as $z) {
            $ok = $update->execute([
                ':stan' => $z['stan_docelowy'],
                ':sid' => $z['stock_id'],
                ':stan_check' => $z['stan_docelowy'],
                ':stempel' => $z['stempel'],
            ]);
            if ($ok === false) {
                throw new RuntimeException("UPDATE nie powiodl sie dla stock_id={$z['stock_id']}");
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
        // inTransaction() jest obowiazkowe: rollBack() bez aktywnej transakcji
        // sam rzuca wyjatek, ktory ZASTAPILBY pierwotna przyczyne. Operator
        // zobaczylby wtedy w logu "There is no active transaction" zamiast tego,
        // co naprawde poszlo nie tak.
        //
        // Uczciwie o zakresie tej ochrony: NIE mamy potwierdzonego scenariusza,
        // w ktorym flaga jest false. W szczegolnosci NIE jest to ochrona przed
        // zerwanym polaczeniem — PDO_MySQL czyta SERVER_STATUS_IN_TRANS
        // z ostatniego pakietu, a pakiet ERR statusow nie niesie, wiec po bledzie
        // inTransaction() zwykle nadal zwroci true i rollBack() i tak poleci.
        // To jest tania obrona przed KLASA przypadkow (jedno wywolanie), a nie
        // przed konkretnym, zmierzonym mechanizmem. Nie dopisywac tu scenariusza,
        // ktorego nikt nie zweryfikowal.
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $czas = (int) round((microtime(true) - $start) * 1000);
    raport("APPLY ZAKONCZONY. Zmieniono {$zmienione} rekordow.\n", $logFile);
    raport("Czas: {$czas} ms\n", $logFile);

    // Audyt: sys_logs ma niesc konkretne stock_id, nie same liczniki.
    // D5 ogranicza liste do <= 20 pozycji, wiec koszt jest znikomy.
    // Blad audytu nie moze przewrocic kodu wyjscia po udanym commicie.
    try {
        $logger->info('shoper_reconcile_product_stocks', 'RECONCILE_OK', [
            'r0' => $r0,
            'r1' => $r1,
            'present' => $liczbaPresent,
            'suspect' => $liczbaSuspect,
            'missing' => $liczbaMissing,
            'zmienione' => $zmienione,
            'stocki' => $doZmiany,
        ], $czas);
    } catch (Throwable $e) {
        raport("UWAGA: zapis do sys_logs nie powiodl sie. Zmiany w src_shoper_product_stocks SA zapisane.\n", $logFile);
    }

    return 0;
}

// --- Uruchomienie -------------------------------------------------------
$lock = null;
$exitCode = 1;

try {
    $exitCode = wykonaj($applyMode, $logFile, $start, $lock);
} catch (Throwable $e) {
    // Na stderr trafia komunikat generyczny, pelna tresc wyjatku WYLACZNIE
    // do pliku. Powod: wyjatki PDO przy nieudanym polaczeniu niosa uzytkownika
    // i host bazy, a stderr crona bywa mailowany poza serwer plaintextem.
    $zapisano = file_put_contents($logFile, "BLAD: " . $e->getMessage() . "\n", FILE_APPEND);
    if ($zapisano === false) {
        fwrite(STDERR, "BLAD: operacja przerwana. Nie udalo sie takze zapisac szczegolow do {$logFile}.\n");
        fwrite(STDERR, "      Typ wyjatku: " . get_class($e) . "\n");
    } else {
        fwrite(STDERR, "BLAD: operacja przerwana. Szczegoly w {$logFile}\n");
    }
    $exitCode = 1;

    // NIE USUWAC. To nie jest "martwy unset" — bez niego blok finally nizej
    // nie dziala.
    //
    // Mechanizm, dokladnie: stack trace wyjatku zapisuje WARTOSCI slotow
    // argumentow odczytane w chwili rzutu. W tej chwili slot $lock trzyma juz
    // obiekt CronLock, wiec trace bierze na niego WLASNY refcount — niezalezny
    // od zmiennej $lock. Dlatego samo $lock = null w finally niczego nie zwalnia:
    // obiekt zyje dalej w trace, jego destruktor jest odroczony do shutdownu
    // i rzuca juz poza jakimkolwiek try.
    //
    // UWAGA na dwie falszywe intuicje, obie prowadza do zepsucia tego pliku:
    //   - trace NIE trzyma referencji do zmiennej $lock, tylko sam obiekt
    //     (zmierzone: po $lock = null argument w trace nadal ma typ CronLock),
    //     wiec $lock = null bez tego unset() jest bezuzyteczne;
    //   - przyczyna NIE jest przekazanie przez referencje (?CronLock &$lock).
    //     Przekazanie przez referencje jest potrzebne z innego powodu: zeby
    //     zakres globalny w ogole zobaczyl blokade utworzona w wykonaj().
    //
    // Zalezy to od zend.exception_ignore_args. Lokalny php.ini ma Off.
    // Wartosci na hostingu NIE zweryfikowano, dlatego kod nie moze od niej zalezec —
    // i nie zalezy: dziala przy obu ustawieniach.
    // Zweryfikowane repro (PHP 8.2.12, pelna struktura z ramka funkcji):
    //   bez unset, ignore_args=Off -> exit 255 + stack trace destruktora
    //   z unset,   ignore_args=Off -> exit 1, zero sladu
    //   z unset,   ignore_args=On  -> exit 1, zero sladu
    unset($e);
} finally {
    // release() wykonuje SELECT RELEASE_LOCK, wiec przy zerwanym polaczeniu rzuca
    // PDOException — a wyjatek z bloku finally NIE jest lapany przez ten sam try.
    // Bez tego opakowania konczyloby sie to uncaught fatal: kod wyjscia 255 zamiast 1
    // oraz stack trace na stderr.
    // Uwaga na zakres: to jest blad ZAPYTANIA na istniejacym polaczeniu
    // ("MySQL server has gone away"), a NIE blad polaczenia — komunikat
    // "Access denied for user ..." produkuje wylacznie new PDO(...) w lib/Db.php
    // i jego tresc zamyka glowny catch wyzej. Stawka jest wiec mylacy kod wyjscia
    // i halas w logu, nie ujawnienie poswiadczen.
    // Blokada i tak wygasa razem z sesja MySQL, wiec polkniecie jest bezpieczne.
    if ($lock !== null) {
        try {
            $lock->release();
        } catch (Throwable $ignorowany) {
            // Swiadomie polykany: na tym etapie nie ma juz czego ratowac,
            // a kod wyjscia musi pozostac ten ustalony wyzej.
        }

        // TRZECIA czesc mechanizmu. Dziala TYLKO razem z unset($e) w bloku catch
        // wyzej — bez tamtego usuniecia trace nadal trzyma referencje na $lock
        // i ponizsze przypisanie niczego nie zwalnia.
        // Po co to w ogole: CronLock::release() ustawia $locked = false dopiero
        // PO udanym execute() (lib/CronLock.php:36-37), wiec gdy execute() rzuci,
        // flaga zostaje true, a CronLock::__destruct() wola release() PONOWNIE.
        // Zniszczenie ostatniej referencji TUTAJ sprowadza destruktor do wnetrza
        // tego try, zamiast pozwolic mu rzucic przy shutdownie.
        try {
            $lock = null;
        } catch (Throwable $ignorowanyDestruktor) {
            // j.w.
        }
    }
}

exit($exitCode);
