<?php
declare(strict_types=1);

/**
 * Cron: shoper_reconcile_product_images.php
 *
 * Sweep IMAGES — Etap B: reconciliation src_shoper_product_images.
 *
 * Klasyfikuje rekordy RAW na podstawie DWÓCH ostatnich KOMPLETNYCH runów
 * sweepu zdjęć (R0 = najnowszy, R1 = poprzedni) i oznacza kolumnę
 * source_state. Nie kasuje wierszy. Nie dotyka tabeli products
 * ani src_shoper_products.
 *
 * Tożsamość rekordu w tej encji to gfx_id, NIE product_id — jeden produkt
 * ma wiele zdjęć. Klasyfikacja działa więc per zdjęcie, nie per produkt:
 * produkt może mieć jednocześnie zdjęcia 'present' i 'missing' i jest to
 * stan normalny (podmiana zdjęcia w Shoperze).
 *
 * Decyzje przeniesione z PATCH 2 (src_shoper_products) bez zmian:
 *   D1  klasyfikacja z dwóch ostatnich kompletnych runów (R1 / R0),
 *       z predykatem na source ORAZ entity
 *   D2  warstwa products NIE jest ruszana
 *   D3  dry-run oznacza literalnie ZERO WRITE do bazy, także do sys_logs;
 *       raport idzie na stdout i do pliku w logs/
 *   D4  zaakceptowana semantyka historii
 *   D5  bezwzględny safety limit: 20 FAKTYCZNYCH PRZEJŚĆ STANU w jednym
 *       uruchomieniu, we wszystkich kierunkach — także przy powrocie
 *       missing/suspect -> present. Dokładnie 20 jest dozwolone,
 *       STOP dopiero przy > 20.
 *       Limit NIE dotyczy populacji rekordów 'missing'. Stan 'missing'
 *       jest lepki: raz podmienione zdjęcie ma zamrożony stempel, a każdy
 *       kolejny complete run oddala je od R1, więc populacja rośnie
 *       monotonicznie. Limit na populacji wyłączyłby ten mechanizm
 *       na stałe po ~21 podmienionych zdjęciach.
 *   D6  predykat MUSI obsłużyć NULL (NULL < R0 daje NULL, nie TRUE).
 *       Przy pierwszym reconciliation zdjęć WSZYSTKIE rekordy martwe mają
 *       stempel NULL, bo kolumna powstaje dopiero przy migracji DDL —
 *       predykat 'last_seen_run_id < R0' złapałby tu ZERO rekordów
 *       i dał cichy no-op z raportem "wszystko w porządku".
 *   D7  klasyfikacja trójstanowa:
 *         last_seen_run_id = R0                     -> present
 *         last_seen_run_id = R1                     -> suspect
 *         last_seen_run_id IS NULL OR < R1          -> missing
 *       Cokolwiek innego (np. stempel z runu 'failed' w przedziale (R1, R0))
 *       to stan NIEZDEFINIOWANY -> STOP. Nie zgadujemy.
 *
 * Czego ten skrypt świadomie NIE robi:
 *   - nie zmienia cron/shoper_build_products.php, który nadal czyta WSZYSTKIE
 *     wiersze zdjęć produktu bez filtra stanu. Oznaczenie source_state jest
 *     tu zapisem prawdy o źródle, a nie bramką dla buildera. Decyzja operatora
 *     z 2026-08-17: rozstrzygnięcie po integracji STOCKS + IMAGES,
 *     przed końcowym rebuildem i przed wystawianiem na Allegro.
 *
 * ZABEZPIECZENIA WYRÓWNANE Z cron/shoper_reconcile_product_stocks.php (2026-08-19).
 * Ten plik powstał bez nich; trzech reviewerów zgłosiło rozjazd niezależnie.
 * Dwie pozycje, każda z uzasadnieniem w miejscu użycia:
 *   1. rollBack() strzeżony przez inTransaction()
 *   2. domknięcie ścieżki, w której CronLock rzuca przy zwalnianiu blokady.
 *      Składa się z TRZECH części i działa WYŁĄCZNIE w komplecie:
 *        (a) try/catch wokół $lock->release() w bloku finally
 *        (b) unset($e) na końcu głównego bloku catch
 *        (c) jawne $lock = null w finally, też w try
 * Przy ekstrakcji wspólnej warstwy OBIE pozycje mają trafić do wersji wspólnej,
 * a przy pozycji 2 — WSZYSTKIE TRZY jej części. Przeniesienie części przywraca
 * defekt, dając przy tym pisemne potwierdzenie, że go nie ma.
 * cron/shoper_reconcile_products.php nadal NIE MA żadnej z nich — rozjazd
 * trzech kopii jest domknięty tylko w dwóch trzecich.
 *
 * ZESTAW KONTROLNY PIERWSZEGO RECONCILIATION — kryterium TOŻSAMOŚCI, nie liczby.
 *
 * WYNIK FAKTYCZNY (apply 2026-08-18 02:40:43, sys_logs id 1040): 10 rekordów, nie 9.
 * Poniższa lista jest listą PO rozliczeniu nadwyżki i zastępuje prognozę sprzed runu.
 *
 *     gfx_id  product_id  powod
 *       6895        5326  stare zdjecie po podmianie
 *       7751        6321  SIEROTA — produktu nie ma w src_shoper_products
 *       8202        6544  jedyne zdjecie produktu, ktory zniknal ze zrodla
 *       8416        6672  produkt source_state = 'missing' (PATCH 2)
 *       8419        6675  produkt source_state = 'missing' (PATCH 2)
 *       8573        5141  stare zdjecie po podmianie
 *       8574        5141  stare zdjecie po podmianie
 *       8645        6837  stare zdjecie po podmianie
 *       8659        6844  stare zdjecie po podmianie
 *       8661        6845  stare zdjecie po podmianie
 *
 * Klasyfikacja faktyczna: present 1428 / suspect 0 / missing 10 / undefined 0.
 * Wszystkie 10 wynika ze stempla NULL, nie z 'last_seen_run_id < R1' — kolumna powstaje
 * dopiero przy migracji DDL. To dokładnie przypadek, dla którego D6 wymagał jawnej
 * obsługi NULL: predykat 'last_seen_run_id < R0' złapałby tu ZERO rekordów i dał cichy
 * no-op z raportem "wszystko w porządku".
 *
 * ROZLICZENIE NADWYŻKI — gfx 8202 / produkt 6544 (wykonane 2026-08-18, read-only):
 *
 *     RAW przed sweepem        1436   (= baseline_raw_count runu 8)
 *       + 2 nowe            -> 1438   8797 (produkt 6949), 8798 (produkt 6950),
 *                                     created_at 2026-08-18 02:29:22
 *       rows_all               1438
 *       - distinct_seen        1428   (runy 8 i 9, oba complete)
 *       = bez stempla            10   = 9 z prognozy + 8202
 *
 * Roznica domyka sie co do jednego rekordu. Nadwyzka 8202 to jedyne zdjecie produktu
 * 6544, ktorego jedyny stock 6973 rowniez przestal byc zwracany; fetched_at obu
 * rekordow to 2026-08-11 (20:02:27 stock, 20:09:36 zdjecie), wiec produkt zniknal
 * ze zrodla w OBU warstwach spojnie. Prognoza nie mogla go objac, bo w snapshocie
 * z 2026-08-11 nic nie odrozniało go od zywych — wykrywalny stal sie dopiero wtedy,
 * gdy pelny sweep go nie zobaczyl. Ten sam mechanizm co "przewidziano 5, wyszlo 6"
 * przy stockach. Decyzja operatora: PASS, realna zmiana w zrodle, nie blad kodu.
 *
 * UWAGA PROCEDURALNA: rozliczenie powyzsze zostalo zapisane PO wykonaniu --apply,
 * a wlasna regula tego pliku wymaga go PRZED. Przy nastepnym --apply obowiazuje
 * kolejnosc pierwotna: dry-run -> rozliczenie roznicy wobec powyzszej listy -> apply.
 *
 * INNA LISTA = realna zmiana w źródle, nie błąd skryptu. Wymaga rozliczenia arytmetyką
 * z created_at / fetched_at PRZED --apply — nie wolno ani automatycznie zaakceptować,
 * ani automatycznie odrzucić. Precedens: stock 6973 / produkt 6544 w sweepie stocków.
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

/**
 * Ile pozycji DOWOLNEJ długiej listy wypisać w raporcie. Reszta jest tylko zliczana:
 * przy tysiącach wierszy pełny wydruk zalałby log i stdout crona, a do diagnozy
 * wystarczy próbka.
 *
 * Dotyczy tak samo 'undefined', jak i 'suspect' oraz 'missing'. To ostatnie jest
 * WAŻNIEJSZE niż 'undefined': 'missing' jest stanem lepkim i jego populacja rośnie
 * monotonicznie (patrz D5 w nagłówku), więc to właśnie ta lista rozjedzie się z czasem.
 * Ucięcie samego 'undefined' obcinałoby listę ograniczoną, zostawiając nieograniczoną.
 */
const LISTA_PODGLAD = 50;

$start = microtime(true);
$logFile = __DIR__ . '/../logs/shoper_reconcile_product_images.log';

// Katalog logow tworzymy od razu, przed jakimkolwiek raportem i przed ladowaniem configu.
// Plik logu jest jedynym trwalym sladem dry-runu ORAZ jedynym kanalem tresci wyjatku
// (na stderr idzie wylacznie komunikat generyczny). Bez tego katalogu awaria polaczenia
// z baza konczylaby sie samym "Typ wyjatku: PDOException". Sciezka w calosci z __DIR__.
$logsDir = __DIR__ . '/../logs';
if (!is_dir($logsDir)) {
    @mkdir($logsDir, 0775, true);
}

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
        echo "Uzycie: php shoper_reconcile_product_images.php [--apply]\n";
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
    raport("\n=== shoper_reconcile_product_images | {$stempelCzasu} | tryb: {$mode} ===\n", $logFile);

    $config = require __DIR__ . '/../config.php';

    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/CronLock.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();

    // Nazwa bazy. Bez hosta, uzytkownika i hasla — sama nazwa wystarczy, zeby operator
    // zobaczyl, do czego skrypt zaraz napisze przy --apply.
    //
    // Na stdout idzie WYLACZNIE przy --apply, czyli w uruchomieniu interaktywnym,
    // w ktorym operator faktycznie tej informacji potrzebuje. Dry-run bywa uruchamiany
    // z crona, a jego stdout bywa mailowany poza serwer plaintextem — docs klasyfikuja
    // nazwy hosta, bazy i uzytkownikow jako gotowa mape celow. Do pliku logu idzie zawsze,
    // wiec nic nie ginie z audytu.
    $nazwaBazy = (string) ($config['db']['name'] ?? '(nieznana)');
    if ($applyMode) {
        raport("baza: {$nazwaBazy}\n", $logFile);
    } else {
        @file_put_contents($logFile, "baza: {$nazwaBazy}\n", FILE_APPEND);
    }

    // Logger CELOWO nie jest ładowany w dry-run: lib/Logger.php robi
    // INSERT INTO sys_logs, co złamałoby D3 (ZERO WRITE do bazy).
    $lock = new CronLock($pdo);
    if (!$lock->acquire('shoper_reconcile_product_images', 0)) {
        raport("LOCKED — inna instancja juz dziala\n", $logFile);
        return 6;
    }

    // --- Ustalenie R0 i R1 ---------------------------------------------
    // Predykat z D1 dosłownie: tylko kompletne runy tego samego źródła
    // i tej samej encji. sys_sync_runs obsługuje wiele encji (products,
    // product_stocks, product_images) i docelowo wielu dostawców,
    // więc brak filtra byłby gotowym błędem — złapałby runy stocków.
    $runs = $pdo->query("
        SELECT id, started_at, distinct_seen
        FROM sys_sync_runs
        WHERE status = 'complete'
          AND source = 'shoper'
          AND entity = 'product_images'
        ORDER BY id DESC
        LIMIT 2
    ")->fetchAll(PDO::FETCH_ASSOC);

    if (count($runs) < 2) {
        $ile = count($runs);
        raport("STOP: potrzebne sa DWA kompletne runy (complete/shoper/product_images). Znaleziono: {$ile}.\n", $logFile);
        raport("      Klasyfikacja bez tej podstawy bylaby zgadywaniem.\n", $logFile);
        return 3;
    }

    $r0 = (int) $runs[0]['id'];
    $r1 = (int) $runs[1]['id'];

    raport("R0 (najnowszy complete) = {$r0}  started_at={$runs[0]['started_at']}  distinct_seen={$runs[0]['distinct_seen']}\n", $logFile);
    raport("R1 (poprzedni complete) = {$r1}  started_at={$runs[1]['started_at']}  distinct_seen={$runs[1]['distinct_seen']}\n\n", $logFile);

    // --- Klasyfikacja ---------------------------------------------------
    // D7 zapisane DOSŁOWNIE, bez 'ELSE missing'. Powód: runy zakonczone
    // 'failed' też stemplują wiersze (fetcher upsertuje last_seen_run_id
    // na każdej stronie, zanim wiadomo, czy run się uda), więc rekord może
    // nieść stempel z przedziału (R1, R0) albo > R0.
    // Takie przypadki trafiają do 'undefined' i zatrzymują skrypt.
    //
    // D6: NULL obsłużony jawnie. Predykat 'last_seen_run_id < R0' sam
    // w sobie NIE łapie NULL-i, bo NULL < liczba daje NULL, nie TRUE.
    $classify = $pdo->prepare("
        SELECT
            gfx_id,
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
        FROM src_shoper_product_images
        ORDER BY gfx_id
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
                'gfx_id' => (int) $row['gfx_id'],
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
    raport("rekordow w src_shoper_product_images : {$razem}\n", $logFile);
    raport("present                              : {$liczbaPresent}\n", $logFile);
    raport("suspect                              : {$liczbaSuspect}\n", $logFile);
    raport("missing                              : {$liczbaMissing}\n", $logFile);
    raport("undefined                            : {$liczbaUndefined}\n", $logFile);
    raport("razem inne niz present               : {$liczbaNiePresent}\n\n", $logFile);

    // --- STOP na stanie niezdefiniowanym --------------------------------
    if ($buckets['undefined'] !== []) {
        raport("STOP: {$liczbaUndefined} rekordow ma stempel spoza {R0, R1} i niemniejszy od R1.\n", $logFile);
        raport("      Najczestsza przyczyna: run zakonczony 'failed' PO ostatnim 'complete'.\n", $logFile);
        raport("      Fetcher stempluje wiersze na kazdej stronie, zanim wiadomo, czy run sie uda,\n", $logFile);
        raport("      wiec nieudany przebieg zostawia stemple z numerem wyzszym niz R0.\n", $logFile);
        raport("      Druga mozliwa przyczyna: run porzucony w stanie 'running' (kill / OOM / timeout).\n", $logFile);
        raport("      Reconciliation odblokuje sie po nastepnym kompletnym runie.\n", $logFile);
        raport("      D7 nie definiuje tego przypadku — nie zgadujemy.\n", $logFile);
        $pokazano = 0;
        foreach ($buckets['undefined'] as $row) {
            if ($pokazano >= LISTA_PODGLAD) {
                $reszta = $liczbaUndefined - $pokazano;
                raport("      ... oraz {$reszta} dalszych rekordow (lista skrocona do " . LISTA_PODGLAD . ")\n", $logFile);
                break;
            }
            raport("      gfx_id={$row['gfx_id']} product_id={$row['product_id']} last_seen_run_id={$row['last_seen_run_id']}\n", $logFile);
            $pokazano++;
        }
        return 4;
    }

    foreach (['suspect', 'missing'] as $stan) {
        if ($buckets[$stan] === []) {
            continue;
        }
        $ileWStanie = count($buckets[$stan]);
        raport("--- {$stan} ({$ileWStanie}) ---\n", $logFile);
        $pokazano = 0;
        foreach ($buckets[$stan] as $row) {
            if ($pokazano >= LISTA_PODGLAD) {
                $reszta = $ileWStanie - $pokazano;
                raport("  ... oraz {$reszta} dalszych rekordow (lista skrocona do " . LISTA_PODGLAD . ")\n", $logFile);
                break;
            }
            $stamp = $row['last_seen_run_id'] === null ? 'NULL' : (string) $row['last_seen_run_id'];
            raport("  gfx_id={$row['gfx_id']}  product_id={$row['product_id']}  last_seen_run_id={$stamp}  fetched_at={$row['fetched_at']}  stan_obecny={$row['stan_obecny']}\n", $logFile);
            $pokazano++;
        }
        raport("\n", $logFile);
    }

    $liczbaZmian = count($doZmiany);

    raport("--- ZMIANY DO WYKONANIA ---\n", $logFile);
    raport("liczba przejsc stanu                 : {$liczbaZmian}  (limit D5: " . SAFETY_LIMIT . ")\n", $logFile);
    if ($doZmiany === []) {
        raport("brak — stan w bazie jest juz zgodny z klasyfikacja\n", $logFile);
    } else {
        // Ta lista jest JEDYNA nieograniczona z gory: bramka D5 stoi PONIZEJ, wiec
        // przy patologii (np. DDL z bledna semantyka kolumn -> cala tabela klasyfikowana
        // jako 'missing') poleciałoby tu 1436 linii, zanim skrypt w ogole doszedłby do STOP-u.
        //
        // Rozstrzygniecie: przy liczbie miescacej sie w limicie D5 drukujemy CALOSC,
        // bo dokladnie ta lista jest podstawa decyzji operatora przed --apply i nie wolno
        // jej okroic. Ucinamy dopiero wtedy, gdy i tak zaraz nastapi STOP — wtedy pelna
        // lista niczego nie wnosi, bo zaden zapis sie nie wykona.
        $tnij = $liczbaZmian > SAFETY_LIMIT;
        $pokazano = 0;
        foreach ($doZmiany as $z) {
            if ($tnij && $pokazano >= LISTA_PODGLAD) {
                $reszta = $liczbaZmian - $pokazano;
                raport("  ... oraz {$reszta} dalszych rekordow (lista skrocona do " . LISTA_PODGLAD . ",\n", $logFile);
                raport("      bo i tak nastapi STOP na bramce D5 i zaden zapis sie nie wykona)\n", $logFile);
                break;
            }
            raport("  gfx_id={$z['gfx_id']}  product_id={$z['product_id']}  {$z['stan_obecny']} -> {$z['stan_docelowy']}\n", $logFile);
            $pokazano++;
        }
    }
    raport("\n", $logFile);

    // --- Bramka D5 -------------------------------------------------------
    // Limit dotyczy FAKTYCZNYCH PRZEJSC STANU w tym uruchomieniu, nie populacji
    // rekordow 'missing'. Populacja rosnie monotonicznie (stan lepki), wiec limit
    // na niej wylaczylby mechanizm na stale. Liczone sa wszystkie kierunki,
    // takze powrot missing/suspect -> present.
    //
    // STOP na tej bramce jest sygnalem problemu z pokryciem sweepu, a NIE za ciasnym
    // progiem. Podniesienie limitu zamienia bezpieczne zatrzymanie w masowe,
    // bledne oznaczenie zdjec jako usuniete.
    if ($liczbaZmian > SAFETY_LIMIT) {
        raport("STOP: {$liczbaZmian} przejsc stanu przekracza limit " . SAFETY_LIMIT . ".\n", $logFile);
        raport("      Zaden zapis nie zostal wykonany. Wymagana analiza czlowieka.\n", $logFile);
        raport("      NIE podnosic limitu w reakcji na ten STOP — najpierw zbadac pokrycie\n", $logFile);
        raport("      ostatnich runow (sys_sync_runs.meta.coverage_ratio).\n", $logFile);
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
        UPDATE src_shoper_product_images
        SET source_state = :stan
        WHERE gfx_id = :gfx
          AND source_state <> :stan_check
          AND last_seen_run_id <=> :stempel
    ");

    $pdo->beginTransaction();
    $zmienione = 0;

    try {
        // Kontrola, czy swiat nie ruszyl sie od momentu klasyfikacji.
        $r0Teraz = (int) $pdo->query("
            SELECT id FROM sys_sync_runs
            WHERE status = 'complete' AND source = 'shoper' AND entity = 'product_images'
            ORDER BY id DESC LIMIT 1
        ")->fetchColumn();

        if ($r0Teraz !== $r0) {
            throw new RuntimeException("R0 zmienil sie w trakcie ({$r0} -> {$r0Teraz}). Rollback.");
        }

        foreach ($doZmiany as $z) {
            $ok = $update->execute([
                ':stan' => $z['stan_docelowy'],
                ':gfx' => $z['gfx_id'],
                ':stan_check' => $z['stan_docelowy'],
                ':stempel' => $z['stempel'],
            ]);
            if ($ok === false) {
                throw new RuntimeException("UPDATE nie powiodl sie dla gfx_id={$z['gfx_id']}");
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

    // Audyt: sys_logs ma niesc konkretne gfx_id, nie same liczniki.
    // D5 ogranicza liste do <= 20 pozycji, wiec koszt jest znikomy.
    // Blad audytu nie moze przewrocic kodu wyjscia po udanym commicie.
    try {
        $logger->info('shoper_reconcile_product_images', 'RECONCILE_OK', [
            'r0' => $r0,
            'r1' => $r1,
            'present' => $liczbaPresent,
            'suspect' => $liczbaSuspect,
            'missing' => $liczbaMissing,
            'zmienione' => $zmienione,
            'zdjecia' => $doZmiany,
        ], $czas);
    } catch (Throwable $e) {
        raport("UWAGA: zapis do sys_logs nie powiodl sie. Zmiany w src_shoper_product_images SA zapisane.\n", $logFile);
    }

    return 0;
}

// --- Uruchomienie -------------------------------------------------------
$lock = null;
$exitCode = 1;

try {
    $exitCode = wykonaj($applyMode, $logFile, $start, $lock);
} catch (Throwable $e) {
    // Na stderr trafia komunikat generyczny. Pelna tresc wyjatku idzie WYLACZNIE
    // do pliku: wyjatki PDO przy nieudanym polaczeniu niosa uzytkownika i host bazy,
    // a stderr moze trafic do maila crona.
    $zapisano = @file_put_contents($logFile, "BLAD: " . $e->getMessage() . "\n", FILE_APPEND);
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
    // Zmierzone repro dla TEJ struktury ramek (harness ze stubem CronLock
    // rzucajacym z release(), 2026-08-19). Kod NIE zalezy od
    // zend.exception_ignore_args — zmierzone przy obu ustawieniach:
    //
    //   wariant                          ignore_args=Off   ignore_args=On
    //   bez zadnej z trzech czesci             exit 255         exit 255
    //   sam try/catch wokol release()          exit 255         exit 255
    //   komplet (a)+(b)+(c)                    exit 1           exit 1
    //
    // Drugi wiersz jest powodem, dla ktorego czesci NIE WOLNO przenosic osobno.
    // Przy ignore_args=Off czesc (b) jest load-bearing samodzielnie; przy On
    // wystarczaja (a)+(c). Komplet dziala przy obu, wiec kod nie musi znac
    // ustawienia hostingu — i nie zna.
    unset($e);
} finally {
    // release() wykonuje SELECT RELEASE_LOCK, wiec przy zerwanym polaczeniu rzuca
    // PDOException — a wyjatek z bloku finally NIE jest lapany przez ten sam try.
    // Bez tego opakowania konczyloby sie to uncaught fatal: kod wyjscia 255 zamiast 1
    // oraz stack trace na stderr.
    // Uwaga na zakres: to jest blad ZAPYTANIA na istniejacym polaczeniu
    // ("MySQL server has gone away"), a NIE blad polaczenia — komunikat
    // "Access denied for user ..." przy NAWIAZYWANIU polaczenia produkuje
    // new PDO(...) w lib/Db.php, a jego tresc zamyka glowny catch wyzej.
    // Stawka jest wiec mylacy kod wyjscia i halas w logu, nie ujawnienie
    // poswiadczen. (MySQL potrafi tez odmowic na poziomie zapytania —
    // "UPDATE command denied to user ..." — i taki komunikat rowniez niesie
    // uzytkownika i host. Tu jest polykany, wiec nigdzie nie trafia.)
    //
    // Polkniecie jest bezpieczne, bo blokada wygasa razem z sesja MySQL.
    // TRIPWIRE: to zdanie jest prawdziwe TYLKO dlatego, ze lib/Db.php nie uzywa
    // PDO::ATTR_PERSISTENT. Przy polaczeniu trwalym sesja przezywa proces,
    // a polkniety blad release() zamienia sie w wyciekla blokade nazwana,
    // ktora zablokuje kazdy kolejny przebieg kodem 6 — bez sladu w logach.
    //
    // UWAGA ARCHITEKTONICZNA: to jest obejscie lokalne. WLASCIWA naprawa lezy
    // w lib/CronLock.php (try/catch w __destruct()) i dotyczy WSZYSTKICH cronow —
    // `new CronLock` wystepuje w 12 plikach, a piec fetcherow nie wola release()
    // jawnie, wiec ich JEDYNA sciezka zwolnienia blokady to wlasnie rzucajacy
    // destruktor. Po naprawie u zrodla komplet (a)+(b)+(c) staje sie zbedny.
    // Pozycja zapisana w docs/06_BACKLOG_NOW.md — nie zostawiac jej wylacznie
    // w komentarzu pliku, ktory przy ekstrakcji zniknie.
    if ($lock !== null) {
        try {
            $lock->release();
        } catch (Throwable $ignorowany) {
            // Swiadomie polykany: na tym etapie nie ma juz czego ratowac,
            // a kod wyjscia musi pozostac ten ustalony wyzej.
            //
            // ZNANY KOSZT, zmierzony 2026-08-19: finally wykonuje sie TAKZE
            // po return 0. Gdy polaczenie padnie juz PO udanym commicie,
            // przed zmiana bylo: uncaught fatal i exit 255 mimo poprawnego
            // zapisu; po zmianie jest: exit 0 i ZERO sladu — ani na stderr,
            // ani w pliku logu. Kod wyjscia jest merytorycznie poprawny
            // (commit sie wykonal), ale sygnal o padzie polaczenia ginie.
            // Swiadomie NIE dopisano tu logowania: blizniak dla stockow ma
            // identyczny niemy catch, a celem taska bylo wyrownanie kopii,
            // nie stworzenie nowej delty. Do rozstrzygniecia przy ekstrakcji,
            // dla obu kopii naraz.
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
