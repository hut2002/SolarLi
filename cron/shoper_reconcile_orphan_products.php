<?php
declare(strict_types=1);

/**
 * Cron: shoper_reconcile_orphan_products.php
 *
 * PATCH 3, część B3 należąca POZA builder.
 *
 * Obsługuje DOKŁADNIE JEDEN przypadek: wiersz w `products`, który nie ma
 * odpowiednika w `src_shoper_products`. Takiego wiersza nie dotknie żaden
 * przebieg buildera — pętla buildera jest napędzana z `src_shoper_products`
 * (`SELECT ... FROM src_shoper_products WHERE product_id > :last_id`), więc
 * produkt bez wiersza w RAW jest dla niej nieosiągalny w KAŻDYM trybie.
 *
 * PODZIAŁ WŁASNOŚCI (G5=B3) — strukturalny, nie umowny:
 *
 *   właściciel = builder   <=>  products.shoper_product_id ISTNIEJE w src_shoper_products
 *   właściciel = ten plik  <=>  products.shoper_product_id NIE ISTNIEJE w src_shoper_products
 *
 * Wiersz nie może jednocześnie mieć i nie mieć odpowiednika w RAW, więc zbiory
 * są rozłączne z definicji. Warunek `r.product_id IS NULL` w zapytaniu niżej
 * JEST tym kontraktem — nie wolno go rozluźnić. W szczególności ten plik
 * CELOWO NIE obsługuje produktów odciętych przez SKIP_INCOMPLETE_STOCKS:
 * one mają wiersz w RAW, więc należą do buildera, który od PATCH 3 zapisuje
 * im status PRZED bramką skipu.
 *
 * DLACZEGO NIE MA ŚCIEŻKI POWROTNEJ: jeżeli produkt wróci do źródła, dostanie
 * wiersz w `src_shoper_products` przy najbliższym sweepie i tym samym przestanie
 * być sierotą — od tej chwili właścicielem jest builder i to on ustawi
 * 'present'. Dopisanie tu odwrotnej reguły stworzyłoby drugiego pisarza
 * tego samego wiersza, czyli dokładnie to, czemu B3 ma zapobiegać.
 *
 * AKCJA (G1=A2, G2, G3=D2, G4=C1):
 *   availability_status = 'missing'
 *   stock = 0
 *   NIE RUSZAMY: purchase_price_net, allegro_price_gross, price_gross,
 *                raw_json, sku, name, allegro_category_id, created_at
 *
 * Ceny zostają świadomie: to jedyne dane potrzebne do wznowienia oferty, gdy
 * produkt wróci (docs/08_PRODUCT_REQUIREMENTS.md §15), a publikację i tak
 * blokuje INVALID_OFFER_STOCK w warstwie kanału.
 *
 * 'suspect' NIE WYSTĘPUJE w tym pliku i nie jest to przeoczenie. Stan 'suspect'
 * wynika z porównania stempli dwóch kompletnych runów, a sierota nie ma
 * wiersza w RAW, więc nie ma stempla — nie da się jej zaklasyfikować inaczej
 * niż jako nieobecną w źródle.
 *
 * Tryby:
 *   (domyślnie)  dry-run — ZERO zapisu do bazy, także do sys_logs
 *   --apply      tryb zapisu — ZABLOKOWANY do czasu zatwierdzenia polityki limitu
 *
 * Kody wyjścia:
 *   0  sukces
 *   1  nieoczekiwany wyjątek
 *   2  błędny argument
 *   5  przekroczony safety limit
 *   6  LOCKED — inna instancja już działa
 *   7  uruchomienie spoza CLI
 *
 * Kod 8 (--apply zablokowany brakiem zatwierdzonej polityki limitu) istniał
 * między 2026-08-19 a 2026-08-20 i został usunięty wraz z zatwierdzeniem
 * SAFETY_LIMIT = 1. Numer pozostaje wolny — nie używać go ponownie do czegoś innego.
 */

// --- Bramka CLI ---------------------------------------------------------
// Katalog aplikacji był w przeszłości osiągalny po HTTP. Ten skrypt nigdy
// nie może dać się wywołać przez przeglądarkę.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

/**
 * Bezwzględny limit liczby WIERSZY WYMAGAJĄCYCH ZAPISU w jednym uruchomieniu.
 *
 * NAZWA JEST PRECYZYJNA I TAKA MA POZOSTAĆ. To NIE jest licznik przejść
 * `availability_status`: wiersz kwalifikuje się do zapisu, gdy status różni się
 * od `missing` **ALBO** gdy `stock` jest niezerowy. Sierota już oznaczona jako
 * `missing`, ale z niewyzerowanym stockiem, wchodzi więc do limitu, mimo że jej
 * status się nie zmienia. Tak ma być — limit ogranicza ZAPISY, a nie zmiany
 * jednej kolumny. (Ta sama klasa nieprecyzyjności została wcześniej poprawiona
 * w builderze przy `$totalStatusWrites`, gdzie licznik dotyczy dokładnie
 * odwrotnej rzeczy: wyłącznie zmian wartości statusu.)
 *
 * Wartość zatwierdzona przez operatora `2026-08-20`. HUMAN_GATE zamknięty.
 *
 * ŚWIADOMIE NIE PRZENIESIONO tu `D5 = 20` z reconcilerów RAW. Tamten limit chroni
 * przed ubogim sweepem, który potrafi jednorazowo zgubić dziesiątki rekordów.
 * Tutaj obowiązuje inna zasada i z niej wynika `1`:
 *
 *   1. `products` ma DOKŁADNIE JEDNEGO twórcę wierszy — upsert w builderze,
 *      zasilany wyłącznie z `src_shoper_products` (0 innych `INSERT INTO products`
 *      w repo).
 *   2. Reconciliation NIGDY nie kasuje wierszy RAW — oznacza `source_state`.
 *   3. Zatem NOWA sierota może powstać wyłącznie przez ręczny `DELETE`
 *      ze `src_shoper_products`. Populacja jest strukturalnie zamrożona,
 *      nie rośnie organicznie. Zmierzona `2026-08-19`: `1` (produkt `6321`).
 *   4. Zapis jest jednorazowy per sierota (stan lepki, brak reguły powrotnej),
 *      więc po pierwszym `--apply` liczba wierszy do zmiany spada do `0`.
 *
 * Pułapka, która uzasadniała szeroki `D5` przy RAW — monotonicznie rosnąca
 * populacja `missing` — TUTAJ NIE WYSTĘPUJE, więc ciasny limit nie wyłącza
 * mechanizmu na stałe.
 *
 * PRZEKROCZENIE = anomalia wymagająca człowieka, NIE za ciasny próg.
 * Właściwą reakcją jest ustalenie, kto usunął wiersze z `src_shoper_products`.
 * PODNOSZENIE TEJ LICZBY W REAKCJI NA STOP JEST BŁĘDEM — dokładnie tak samo
 * jak przy `D5` w pozostałych reconcilerach.
 */
const SAFETY_LIMIT = 1;

$start = microtime(true);
$logFile = __DIR__ . '/../logs/shoper_reconcile_orphan_products.log';

// Katalog logow tworzymy TUTAJ, przed pierwszym raport() i przed blokiem catch,
// ktory tez pisze do $logFile. Wczesniej mkdir stal w wykonaj(), czyli PO pierwszym
// raport() — na swiezym srodowisku bez katalogu logs/ przebieg zaczynal sie od
// ostrzezenia "nie udalo sie zapisac", mimo ze katalog powstawal chwile pozniej.
if (!is_dir(__DIR__ . '/../logs')) {
    @mkdir(__DIR__ . '/../logs', 0775, true);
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
        echo "Uzycie: php shoper_reconcile_orphan_products.php [--apply]\n";
        echo "  (bez flagi)  dry-run, ZERO zapisu do bazy\n";
        echo "  --apply      tryb zapisu; ZABLOKOWANY do czasu zatwierdzenia polityki limitu\n";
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
    raport("\n=== shoper_reconcile_orphan_products | {$stempelCzasu} | tryb: {$mode} ===\n", $logFile);

    // Katalog logow powstaje na poziomie modulu, PRZED pierwszym raport().

    $config = require __DIR__ . '/../config.php';

    require __DIR__ . '/../lib/Db.php';
    require __DIR__ . '/../lib/CronLock.php';

    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();

    // Nazwa bazy tylko przy --apply. Sama nazwa nie jest sekretem, ale jest
    // metadana infrastruktury, a dry-run bywa wolany z crona. Do pliku idzie zawsze.
    $nazwaBazy = (string) ($config['db']['name'] ?? '(nieznana)');
    if ($applyMode) {
        raport("baza: {$nazwaBazy}\n", $logFile);
    } else {
        @file_put_contents($logFile, "baza: {$nazwaBazy}\n", FILE_APPEND);
    }

    // Logger CELOWO nie jest ładowany w dry-run: lib/Logger.php robi
    // INSERT INTO sys_logs, co złamałoby zasadę ZERO WRITE.
    $lock = new CronLock($pdo);
    if (!$lock->acquire('shoper_reconcile_orphan_products', 0)) {
        raport("LOCKED — inna instancja juz dziala\n", $logFile);
        return 6;
    }

    // --- Wyznaczenie zbioru sierot --------------------------------------
    // TO ZAPYTANIE JEST KONTRAKTEM WŁASNOŚCI. `r.product_id IS NULL` to jedyny
    // warunek, który gwarantuje rozłączność z builderem. Nie rozluźniać.
    $orphans = $pdo->query("
        SELECT p.id,
               p.shoper_product_id,
               p.availability_status,
               p.stock,
               p.purchase_price_net,
               p.allegro_price_gross,
               p.updated_at
        FROM products p
        LEFT JOIN src_shoper_products r ON r.product_id = p.shoper_product_id
        WHERE r.product_id IS NULL
        ORDER BY p.shoper_product_id
    ")->fetchAll(PDO::FETCH_ASSOC);

    $razemProducts = (int) $pdo->query("SELECT COUNT(*) FROM products")->fetchColumn();
    $liczbaSierot = count($orphans);

    $doZmiany = [];
    foreach ($orphans as $row) {
        $trzebaStatus = (string) $row['availability_status'] !== 'missing';
        $trzebaStock = (int) $row['stock'] !== 0;
        if ($trzebaStatus || $trzebaStock) {
            $doZmiany[] = [
                'id' => (int) $row['id'],
                'shoper_product_id' => (int) $row['shoper_product_id'],
                'status_z' => (string) $row['availability_status'],
                'stock_z' => (int) $row['stock'],
            ];
        }
    }

    // Nazwa mowi dokladnie to, co jest liczone: WIERSZE do zapisania, nie przejscia
    // statusu. Kwalifikacja wyzej ma dwa alternatywne warunki (status <> 'missing'
    // ALBO stock <> 0), wiec wiersz juz oznaczony jako 'missing', ale z niewyzerowanym
    // stockiem, tez tu wchodzi — mimo ze jego status sie nie zmieni.
    $liczbaWierszyDoZmiany = count($doZmiany);

    raport("--- ZAKRES (wlasciciel: TEN plik) ---\n", $logFile);
    raport("wierszy w products                   : {$razemProducts}\n", $logFile);
    raport("sierot (products bez wiersza w RAW)  : {$liczbaSierot}\n", $logFile);
    raport("zasieg buildera (reszta)             : " . ($razemProducts - $liczbaSierot) . "\n", $logFile);
    raport("czesc wspolna zasiegow               : 0  (gwarantowana przez r.product_id IS NULL)\n\n", $logFile);

    if ($liczbaSierot > 0) {
        raport("--- SIEROTY ---\n", $logFile);
        foreach ($orphans as $row) {
            raport(
                "  shoper_product_id={$row['shoper_product_id']}"
                . "  status={$row['availability_status']}"
                . "  stock={$row['stock']}"
                . "  ppn=" . ($row['purchase_price_net'] === null ? 'NULL' : $row['purchase_price_net'])
                . "  apg=" . ($row['allegro_price_gross'] === null ? 'NULL' : $row['allegro_price_gross'])
                . "  updated_at={$row['updated_at']}\n",
                $logFile
            );
        }
        raport("\n", $logFile);
    }

    raport("--- ZMIANY DO WYKONANIA ---\n", $logFile);
    raport("wierszy wymagajacych zapisu          : {$liczbaWierszyDoZmiany}  (limit: " . SAFETY_LIMIT . ")\n", $logFile);
    if ($doZmiany === []) {
        raport("brak — stan w bazie jest juz zgodny z klasyfikacja\n", $logFile);
    } else {
        foreach ($doZmiany as $z) {
            raport(
                "  shoper_product_id={$z['shoper_product_id']}"
                . "  availability_status: {$z['status_z']} -> missing"
                . "  stock: {$z['stock_z']} -> 0\n",
                $logFile
            );
        }
    }
    raport("\n", $logFile);

    // --- Bramka safety limitu -------------------------------------------
    // Limit dotyczy WIERSZY WYMAGAJACYCH ZAPISU w tym uruchomieniu, nie populacji
    // sierot. Populacja jest lepka: sierota przestaje nia byc dopiero wtedy, gdy
    // produkt wroci do zrodla, wiec limit na populacji wylaczylby mechanizm na stale.
    if ($liczbaWierszyDoZmiany > SAFETY_LIMIT) {
        raport("STOP: {$liczbaWierszyDoZmiany} wierszy do zapisu przekracza limit " . SAFETY_LIMIT . ".\n", $logFile);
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

    // NOT EXISTS w WHERE powtarza kontrakt wlasnosci NA POZIOMIE ZAPISU.
    // Zbior sierot powstal poza transakcja, a fetcher produktow ma WLASNA nazwe
    // blokady, wiec moze rownolegle wstawic wiersz do src_shoper_products —
    // produkt przestaje wtedy byc sierota i nalezy juz do buildera.
    // Warunek na availability_status/stock daje idempotencje: powtorny --apply
    // trafia w 0 wierszy. Niezgodnosc licznikow -> rollback.
    //
    // updated_at USTAWIAMY swiadomie: to jest realna zmiana wiersza products
    // i musi byc widoczna. Ta sama decyzja co na sciezce statusu w builderze.
    // Uwaga: to NIE jest ta sama zasada co w reconcilerach RAW, gdzie updated_at
    // celowo sie nie rusza — tam kolumna znaczy "ostatnia zmiana danych ze zrodla".
    $update = $pdo->prepare("
        UPDATE products p
           SET p.availability_status = 'missing',
               p.stock = 0,
               p.updated_at = NOW()
         WHERE p.id = :id
           AND NOT EXISTS (
                 SELECT 1 FROM src_shoper_products r
                 WHERE r.product_id = p.shoper_product_id
               )
           AND (p.availability_status <> 'missing' OR p.stock <> 0)
    ");

    $pdo->beginTransaction();
    $zmienione = 0;

    try {
        foreach ($doZmiany as $z) {
            $ok = $update->execute([':id' => $z['id']]);
            if ($ok === false) {
                throw new RuntimeException("UPDATE nie powiodl sie dla shoper_product_id={$z['shoper_product_id']}");
            }
            $zmienione += $update->rowCount();
        }

        if ($zmienione !== count($doZmiany)) {
            throw new RuntimeException(
                "Niezgodnosc licznikow: zmieniono {$zmienione}, oczekiwano " . count($doZmiany)
                . ". Prawdopodobnie rownolegly fetcher dodal wiersz do src_shoper_products. Rollback."
            );
        }

        $pdo->commit();
    } catch (Throwable $e) {
        // inTransaction() jest obowiazkowe: rollBack() bez aktywnej transakcji
        // rzuca wlasny wyjatek i ZASTEPUJE pierwotna przyczyne komunikatem
        // "no active transaction", gubiac diagnostyke.
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    $czas = (int) round((microtime(true) - $start) * 1000);
    raport("APPLY ZAKONCZONY. Zmieniono {$zmienione} rekordow.\n", $logFile);
    raport("Czas: {$czas} ms\n", $logFile);

    // Audyt: sys_logs ma niesc konkretne shoper_product_id, nie same liczniki.
    // Blad audytu nie moze przewrocic kodu wyjscia po udanym commicie.
    try {
        $logger->info('shoper_reconcile_orphan_products', 'ORPHAN_RECONCILE_OK', [
            'products_razem' => $razemProducts,
            'sierot' => $liczbaSierot,
            'zmienione' => $zmienione,
            'produkty' => $doZmiany,
        ], $czas);
    } catch (Throwable $e) {
        raport("UWAGA: zapis do sys_logs nie powiodl sie. Zmiany w products SA zapisane.\n", $logFile);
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

    // NIE USUWAC. Bez tego blok finally nizej nie dziala.
    // Stack trace zapisuje WARTOSCI slotow argumentow z chwili rzutu; slot $lock
    // trzyma juz obiekt CronLock, wiec trace bierze na niego WLASNY refcount,
    // niezalezny od zmiennej $lock. Samo $lock = null w finally niczego wtedy
    // nie zwalnia — obiekt zyje w trace, a jego destruktor rzuca przy shutdownie,
    // poza jakimkolwiek try, dajac kod wyjscia 255 zamiast 1.
    // Czesci (a) try/catch wokol release(), (b) ten unset, (c) $lock = null
    // przenosi sie WYLACZNIE razem. Wzorzec: cron/shoper_reconcile_product_images.php.
    unset($e);
} finally {
    // release() wykonuje SELECT RELEASE_LOCK, wiec przy zerwanym polaczeniu rzuca
    // PDOException — a wyjatek z bloku finally NIE jest lapany przez ten sam try.
    // Polkniecie jest bezpieczne, bo blokada wygasa razem z sesja MySQL
    // (prawda dopoki lib/Db.php nie uzywa PDO::ATTR_PERSISTENT).
    if ($lock !== null) {
        try {
            $lock->release();
        } catch (Throwable $ignorowany) {
            // Swiadomie polykany: nie ma juz czego ratowac, a kod wyjscia
            // musi pozostac ten ustalony wyzej.
        }

        // TRZECIA czesc mechanizmu. Dziala TYLKO razem z unset($e) wyzej.
        // CronLock::release() ustawia $locked = false dopiero PO udanym execute(),
        // wiec gdy execute() rzuci, flaga zostaje true i __destruct() wola
        // release() PONOWNIE. Zniszczenie ostatniej referencji TUTAJ sprowadza
        // destruktor do wnetrza tego try.
        try {
            $lock = null;
        } catch (Throwable $ignorowanyDestruktor) {
            // j.w.
        }
    }
}

exit($exitCode);
