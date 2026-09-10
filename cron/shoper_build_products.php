<?php
declare(strict_types=1);

/**
 * Cron: shoper_build_products.php
 *
 * Buduje/aktualizuje tabelę products na podstawie RAW z Shoper.
 * Obsługuje tryby:
 * - BUILD: nadrabianie nowych produktów (INSERT/UPSERT)
 * - REFRESH: aktualizacja istniejących (sprawdzanie hash zmian)
 *
 * WARUNEK DEPLOYU — TRZY tabele RAW, nie dwie.
 * Ten plik czyta kolumnę source_state z:
 *     src_shoper_products         (PATCH 3)
 *     src_shoper_product_images   (filtr martwych zdjęć, D)
 *     src_shoper_product_stocks   (guard nieświeżych stocków)
 * Wszystkie trzy kolumny istnieją już w bazie, więc PATCH 3 NIE wymaga migracji.
 * Ale wdrożenie tego pliku na hosting, gdzie którejkolwiek z nich brakuje,
 * wywróci CAŁY przebieg (`Unknown column`), a nie pojedynczy produkt:
 * lib/Db.php wyłącza emulację prepare, a plik ma jeden try i jeden catch
 * na cały przebieg. Kolejność: DDL trzech tabel -> weryfikacja read-only
 * trzech kolumn -> dopiero ten plik.
 *
 * CZWARTA zależność (mapowanie kategorii, 2026-09-10): tabela
 *     product_category_map_shoper_alg  (shoper_category_id, allegro_category_id, is_active)
 * czytana raz na starcie, przed bramką NO_WORK, w tym samym try/catch — jej brak
 * na hostingu wywraca CAŁY przebieg. Istnieje w bazie (utrzymywana ręcznie przez
 * operatora), więc nie wymaga migracji; przed deployem potwierdzić read-only.
 * Model: mapa = DEFAULT per kategoria Shoper, products.allegro_category_id = OVERRIDE
 * (COALESCE w upsercie; builder wypełnia wyłącznie NULL, nigdy nie nadpisuje).
 *
 * PATCH 3 — availability_status (decyzje operatora, 2026-08-19):
 *   G1=A2  kolumna odzwierciedla obecność produktu w źródle; wiersze products
 *          bez odpowiednika w RAW obsługuje ODRĘBNY skrypt, nie ten plik
 *   G2     słownik zamknięty: present / suspect / missing
 *   G3=D2  suspect -> status 'suspect', BEZ zerowania stocku
 *          missing -> status 'missing' + stock 0
 *          missing -> present (RECOVERY) omija bramkę SKIP (unchanged), żeby
 *          wyzerowany stock dało się odbudować normalnym UPSERT-em; source_hash
 *          pozostaje nietknięty. Szczegóły przy zmiennej $recoveryZMissing
 *   G4=C1  zerowany wyłącznie stock; ceny nietknięte
 *   G5=B3  właścicielem wiersza jest ten plik WYŁĄCZNIE wtedy, gdy produkt
 *          ma wiersz w src_shoper_products (pętla jedzie po tej tabeli)
 *   G7=E1  kolumna NIE opisuje $.translations.pl_PL.active — to osobna oś
 *   G8=H1  $.main_image poza zakresem
 */

// --- Bramka CLI ---------------------------------------------------------
// Katalog aplikacji był w przeszłości osiągalny po HTTP i NADAL nie został
// wyniesiony poza docroot. Ten plik jest jedynym pisarzem do tabeli products —
// wywołanie przez przeglądarkę uruchomiłoby pełny build z poświadczeniami
// z config.php, bez żadnej autoryzacji.
//
// Bramka stoi PRZED ob_start() i PRZED require config.php, czyli przed
// jakimkolwiek dostępem do bazy i przed odczytem sekretów. Nie przesuwać niżej.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

$startTime = microtime(true);
ob_start();

$config = require __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/Db.php';
require_once __DIR__ . '/../lib/Logger.php';
require_once __DIR__ . '/../lib/CronLock.php';

try {
    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
    $logger = new Logger($pdo);
    $lock = new CronLock($pdo);

    if (!$lock->acquire('shoper_build_products', 0)) {
        echo "LOCKED\n";
        $logger->info('shoper_build_products', 'LOCKED', ['status' => 'locked'], 0);
        exit(0);
    }

    $shoperBaseUrl = $config['shoper']['base_url'] ?? '';
    $limit = (int) ($config['shoper']['build_products_limit'] ?? 200);

    $allegroPricing = $config['allegro_pricing'] ?? [];
    $marginMultiplier = (float) ($allegroPricing['margin_multiplier'] ?? 1.20);
    $vatMultiplier = (float) ($allegroPricing['vat_multiplier'] ?? 1.23);
    $commissionMultiplier = (float) ($allegroPricing['commission_multiplier'] ?? 1.08);

    $logDir = __DIR__ . '/../logs';
    if (!is_dir($logDir)) {
        mkdir($logDir, 0755, true);
    }

    $stateFile = $logDir . '/.shoper_build_products_last_id.state';
    $producersMapFile = $logDir . '/shoper_producers_map.json';

    $producersMap = [];
    $producersMapExists = false;

    if (is_file($producersMapFile)) {
        $producersMapExists = true;
        $producersMapRaw = file_get_contents($producersMapFile);
        $producersMapData = json_decode((string) $producersMapRaw, true);

        if (
            json_last_error() === JSON_ERROR_NONE
            && is_array($producersMapData)
            && isset($producersMapData['map'])
            && is_array($producersMapData['map'])
        ) {
            $producersMap = $producersMapData['map'];
        }
    }

    // --- Mapa kategorii Shoper -> Allegro (product_category_map_shoper_alg) ---
    //
    // Tabela jest DEFAULT-em per kategoria Shoper, utrzymywanym recznie przez
    // operatora. Istniejace products.allegro_category_id jest OVERRIDE i ma
    // pierwszenstwo: upsert nizej uzywa COALESCE(allegro_category_id, VALUES(...)),
    // wiec builder WYLACZNIE wypelnia NULL, NIGDY nie nadpisuje istniejacej wartosci.
    // Klucz = GLOWNA kategoria produktu ($.category_id); $.categories[] jest ignorowane.
    // Kategoria NIE wchodzi do source_hash — produkt bez zmian w zrodle nie jest
    // przebudowywany tylko dlatego, ze operator dopisal wiersz do mapy (backfill
    // istniejacych: scripts/manual/backfill_allegro_category.php).
    $categoryMap = [];
    $stmtCategoryMap = $pdo->query("
        SELECT shoper_category_id, allegro_category_id
        FROM product_category_map_shoper_alg
        WHERE is_active = 1
          AND allegro_category_id IS NOT NULL
          AND allegro_category_id <> ''
    ");
    foreach ($stmtCategoryMap->fetchAll(PDO::FETCH_ASSOC) as $categoryMapRow) {
        $categoryMap[(int) $categoryMapRow['shoper_category_id']] = (string) $categoryMapRow['allegro_category_id'];
    }
    echo "CATEGORY_MAP_LOADED entries=" . count($categoryMap) . "\n";

    $mode = 'build';
    $lastId = 0;

    if (file_exists($stateFile)) {
        $stateContent = file_get_contents($stateFile);
        $stateData = json_decode((string) $stateContent, true);
        if (is_array($stateData)) {
            $mode = $stateData['mode'] ?? 'build';
            $lastId = (int) ($stateData['last_id'] ?? 0);
        }
    }

    echo "MODE: $mode\n";
    echo "LAST_ID: $lastId\n";
    echo "START_LIMIT: $limit\n";
    echo "PRODUCERS_MAP_FILE_EXISTS: " . ($producersMapExists ? '1' : '0') . "\n";
    echo "PRODUCERS_MAP_COUNT: " . count($producersMap) . "\n";

    $logFile = $logDir . '/shoper_build_products.log';
    file_put_contents($logFile, date('Y-m-d H:i:s') . " START mode=$mode limit=$limit last_id=$lastId producers_map_exists=" . ($producersMapExists ? '1' : '0') . " producers_map_count=" . count($producersMap) . "\n", FILE_APPEND);

    // PATCH 3: source_state jest TRZECIA kolumna stanu czytana przez ten plik
    // (obok :images i :stocks nizej). Kolumna istnieje w bazie od PATCH 1/2,
    // wiec PATCH 3 NIE wymaga migracji DDL — ale warunek deployu obejmuje
    // od teraz TRZY tabele RAW, nie dwie. Patrz naglowek pliku.
    $stmt = $pdo->prepare("
        SELECT product_id, data_json, data_hash, fetched_at, source_state
        FROM src_shoper_products
        WHERE product_id > :last_id
        ORDER BY product_id ASC
        LIMIT :limit
    ");
    $stmt->bindValue(':last_id', $lastId, PDO::PARAM_INT);
    $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
    $stmt->execute();
    $rawProducts = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalProducts = count($rawProducts);
    $totalUpserts = 0;
    $totalSkips = 0;
    // PATCH 3: licznik FAKTYCZNYCH przejsc availability_status w tym przebiegu.
    // CELOWO osobny od $totalUpserts. $totalUpserts steruje zapisem last_id
    // (szukaj: NEXT_LAST_ID_SAVED), wiec doliczanie do niego zapisow statusu
    // przestawiloby postep trybu 'build' — partia zlozona z samych skipow
    // zaczelaby przesuwac okno. Semantyka postepu ma pozostac bez zmian.
    $totalStatusWrites = 0;
    $maxProcessedId = 0;
    $lastSeenId = 0;

    if ($totalProducts === 0) {
        if ($mode === 'build') {
            echo "NO_WORK_BUILD (end reached)\n";
            $newState = ['mode' => 'refresh', 'last_id' => 0];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            echo "MODE_SWITCHED_TO: refresh\n";
        } else {
            echo "NO_WORK_REFRESH (end reached)\n";
            $newState = ['mode' => 'refresh', 'last_id' => 0];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            echo "REFRESH_RESTARTED_FROM: 0\n";
        }

        $endTime = microtime(true);
        $durationMs = (int) (($endTime - $startTime) * 1000);
        echo "DURATION_MS: $durationMs\n";

        file_put_contents($logFile, date('Y-m-d H:i:s') . " DONE NO_WORK duration_ms=$durationMs\n", FILE_APPEND);
        $logger->info('shoper_build_products', 'NO_WORK', ['mode' => $mode, 'last_id' => $lastId], $durationMs);

        exit(0);
    }

    $stmtCheck = $pdo->prepare("SELECT raw_json FROM products WHERE shoper_product_id = :pid LIMIT 1");

    // PATCH 3 / BLOCKER 1 (review 2026-08-19): POPRZEDNI availability_status.
    //
    // Odczyt musi nastapic PRZED $stmtStatus, bo po zapisie poprzedniej wartosci
    // juz nie ma. Sluzy dwóm rzeczom naraz i obie sa obowiazkowe:
    //   1. wykryciu recovery 'missing' -> 'present', ktore MUSI ominac bramke
    //      SKIP (unchanged), inaczej produkt wraca ze stockiem 0 na stale,
    //   2. policzeniu $totalStatusWrites z FAKTYCZNEJ zmiany wartosci statusu,
    //      a nie z rowCount(), ktory podnosi sie takze przy samym zerowaniu stocku.
    //
    // Osobny statement zamiast rozszerzenia $stmtCheck: $stmtCheck wykonuje sie
    // dopiero przy bramce hasha i WYLACZNIE w trybie 'refresh', a ta wartosc
    // jest potrzebna w obu trybach i o kilkaset linii wczesniej.
    // Koszt: jeden lookup po kluczu unikalnym na produkt.
    //
    // Kolumna `stock` doszla przy drugim review i sluzy trzeciej rzeczy:
    // porownaniu WYLICZONEGO stocku z tym, co faktycznie lezy w products.
    // Powod w komentarzu przy $stockRozniSie, przy bramce hasha.
    $stmtPrevStatus = $pdo->prepare("SELECT availability_status, stock FROM products WHERE shoper_product_id = :pid LIMIT 1");

    $stmtUpsert = $pdo->prepare("
        INSERT INTO products (shoper_product_id, sku, name, price_gross, purchase_price_net, allegro_price_gross, stock, allegro_category_id, raw_json, availability_status, updated_at, created_at)
        VALUES (:shoper_product_id, :sku, :name, :price_gross, :purchase_price_net, :allegro_price_gross, :stock, :allegro_category_id, :raw_json, :availability_status, NOW(), NOW())
        ON DUPLICATE KEY UPDATE
            sku = VALUES(sku),
            name = VALUES(name),
            price_gross = VALUES(price_gross),
            purchase_price_net = VALUES(purchase_price_net),
            allegro_price_gross = VALUES(allegro_price_gross),
            stock = VALUES(stock),
            allegro_category_id = COALESCE(allegro_category_id, VALUES(allegro_category_id)),
            raw_json = VALUES(raw_json),
            availability_status = VALUES(availability_status),
            updated_at = NOW()
    ");

    // PATCH 3 — propagacja stanu zrodla do products.availability_status.
    //
    // DLACZEGO OSOBNY STATEMENT, A NIE SAM UPSERT: upsert wyzej jest nieosiagalny
    // dla produktow odcietych przez SKIP_INCOMPLETE_STOCKS (szukaj: 'continue' w tym
    // bloku) oraz dla produktow, ktore w trybie 'refresh' wpadaja w SKIP (unchanged).
    // Dokladnie te produkty PATCH 3 ma oznaczyc — zapis wylacznie w upsercie bylby
    // cichym no-opem. Ten statement wykonuje sie PRZED obiema bramkami.
    //
    // DLACZEGO NIE source_state W source_hash: hash liczy sie z data_json, stockow,
    // zdjec, producenta i marki. Dolozenie do niego source_state uniewaznialoby cache
    // calego katalogu przy pierwszym przebiegu po wdrozeniu, zeby rozwiazac problem,
    // ktory ten statement rozwiazuje bez zadnego kosztu — bo stoi przed bramka hasha.
    //
    // DLACZEGO UPDATE, A NIE UPSERT: wiersz w products dla nowego produktu tworzy
    // wylacznie $stmtUpsert (z availability_status w liscie kolumn). Tutaj UPDATE
    // trafia w 0 wierszy i to jest poprawne — nie tworzymy wiersza bez ceny i nazwy.
    //
    // DLACZEGO WARUNEK W WHERE: bez niego kazdy przebieg 'refresh' przestawialby
    // updated_at wszystkim 853 wierszom, niszczac znaczenie tej kolumny.
    //
    // UWAGA — rowCount() TEGO statementu NIE JEST liczba przejsc availability_status.
    // WHERE ma DWA alternatywne warunki i drugi z nich (stock <> 0 przy statusie juz
    // rownym 'missing') podnosi rowCount bez zadnej zmiany statusu. Licznik
    // $totalStatusWrites jest dlatego wyprowadzany z POROWNANIA poprzedniej i nowej
    // wartosci statusu — szukaj: $statusZmieniony. Nie upraszczaj tego z powrotem
    // do samego rowCount().
    //
    // DLACZEGO :st1..:st4 ZAMIAST CZTERECH RAZY :st: lib/Db.php ustawia
    // PDO::ATTR_EMULATE_PREPARES => false, a natywne prepare MySQL NIE POZWALA
    // uzyc tego samego nazwanego parametru wielokrotnie. Sklejenie ich w jeden
    // :st konczy sie bledem 'Invalid parameter number' na pierwszym produkcie,
    // a plik ma jeden try/catch na caly przebieg — wiec wywrociloby CALY build.
    $stmtStatus = $pdo->prepare("
        UPDATE products
           SET availability_status = :st1,
               stock = IF(:st2 = 'missing', 0, stock),
               updated_at = NOW()
         WHERE shoper_product_id = :pid
           AND ( availability_status <> :st3
                 OR (:st4 = 'missing' AND stock <> 0) )
    ");

    // Stocki pobieramy wylacznie po stock_id z allowlisty produktu
    // ($.stock.stock_id + $.options[]). Liczba placeholderow zalezy od produktu,
    // wiec statement jest przygotowywany w petli.
    $stmtStocksAllowCache = [];

    $stmtOptionValue = $pdo->prepare("
        SELECT data_json
        FROM src_shoper_option_values
        WHERE option_value_id = :option_value_id
        LIMIT 1
    ");

    $stmtImages = $pdo->prepare("
        SELECT gfx_id, sort_order, is_main, is_hidden, extension, name, data_json, source_state
        FROM src_shoper_product_images
        WHERE product_id = :product_id
        ORDER BY sort_order ASC, gfx_id ASC
    ");

    foreach ($rawProducts as $rawProduct) {
        $productId = (int) $rawProduct['product_id'];

        if ($productId > $lastSeenId) {
            $lastSeenId = $productId;
        }

        // --- PATCH 3: propagacja availability_status -----------------------
        // POZYCJA W PETLI JEST CZESCIA KONTRAKTU. Ten blok stoi PRZED:
        //   - json_decode i jego 'continue' (nizej),
        //   - bramka SKIP_INCOMPLETE_STOCKS (szukaj: SKIP_INCOMPLETE_STOCKS),
        //   - bramka SKIP (unchanged) trybu 'refresh' (szukaj: '(unchanged)'),
        //   - samym UPSERT-em.
        // Kazde przesuniecie go nizej przywraca defekt, ktory PATCH 3 naprawia:
        // produkty 6321 / 6544 / 6672 / 6675 nie dochodza do zapisu.
        // Do dzialania potrzebuje wylacznie product_id i source_state — celowo
        // nie zalezy od poprawnosci data_json.
        //
        // MAPOWANIE (G1=A2, G3=D2, G7=E1):
        //   present -> present
        //   suspect -> suspect,  BEZ zerowania stocku
        //   missing -> missing + stock = 0
        //   wartosc nieznana -> present + WARN (fail-open)
        //
        // FAIL-OPEN przy wartosci nieznanej jest swiadomy i zgodny z reszta pliku
        // (identycznie w filtrze stockow i w filtrze zdjec): schemat kolumny nie ma
        // CHECK, wiec literowka w slowniku nie moze cicho wygasic produktu.
        //
        // G7=E1: kolumna opisuje WYLACZNIE obecnosc w zrodle. Flaga
        // $.translations.pl_PL.active to OSOBNA os (379 z 852 produktow ma tam 0)
        // i konsumuje ja wylacznie derywacja stocku nizej. NIE MIESZAC — zlanie obu
        // osi w jedna kolumne czyni ja nieinterpretowalna dla bramki publikacji.
        $rawSourceState = (string) ($rawProduct['source_state'] ?? '');
        if ($rawSourceState === 'missing') {
            $availabilityStatus = 'missing';
        } elseif ($rawSourceState === 'suspect') {
            $availabilityStatus = 'suspect';
        } elseif ($rawSourceState === 'present') {
            $availabilityStatus = 'present';
        } else {
            $availabilityStatus = 'present';
            echo "UNKNOWN_SOURCE_STATE product_id=$productId value=" . var_export($rawSourceState, true) . " -> traktuje jak present\n";
            $logger->warn('shoper_build_products', 'UNKNOWN_SOURCE_STATE', [
                'product_id' => $productId,
                'mode' => $mode,
                'source_state' => $rawSourceState,
            ], 0);
        }

        // POPRZEDNI stan wiersza products. null = wiersza jeszcze nie ma
        // (nowy produkt) — to NIE jest przejscie stanu, tylko INSERT nizej.
        $stmtPrevStatus->execute([':pid' => $productId]);
        $prevRow = $stmtPrevStatus->fetch(PDO::FETCH_ASSOC);
        $wierszProductsIstnieje = ($prevRow !== false && $prevRow !== null);
        $previousAvailability = $wierszProductsIstnieje
            ? (string) $prevRow['availability_status']
            : null;
        // NULL w kolumnie (jest nullable) traktujemy jako "nieznany", co przy
        // porownaniu ze zderywowana liczba da roznice i wymusi UPSERT — celowo.
        $previousStock = ($wierszProductsIstnieje && $prevRow['stock'] !== null)
            ? (int) $prevRow['stock']
            : null;

        // BLOCKER 1: recovery ze stanu 'missing'.
        //
        // Gdy produkt byl 'missing', jego stock zostal wyzerowany REGULA derywacji.
        // Po powrocie do zrodla source_state wraca na 'present', ale source_hash
        // liczy sie z data_json, stockow, zdjec, producenta i marki — a te moga byc
        // IDENTYCZNE jak przed znikniecem. Wtedy tryb 'refresh' dawal SKIP (unchanged),
        // wiec UPSERT sie nie wykonywal i wiersz zostawal ze statusem 'present'
        // ORAZ stockiem 0 — na stale, bo kolejne przebiegi widza ten sam hash.
        //
        // Ta flaga omija WYLACZNIE bramke hasha i WYLACZNIE dla przejscia
        // missing -> present. Nie dotykamy samego source_hash: dodanie do niego
        // source_state uniewaznialoby cache calego katalogu przy kazdej zmianie stanu.
        //
        // suspect -> present NIE wymaga tego obejscia: 'suspect' zgodnie z G3=D2
        // nigdy nie wyzerowal stocku, wiec nie ma czego odbudowywac.
        $recoveryZMissing = ($previousAvailability === 'missing' && $availabilityStatus === 'present');

        $statusOk = $stmtStatus->execute([
            ':st1' => $availabilityStatus,
            ':st2' => $availabilityStatus,
            ':pid' => $productId,
            ':st3' => $availabilityStatus,
            ':st4' => $availabilityStatus,
        ]);
        if ($statusOk === false) {
            throw new RuntimeException("UPDATE availability_status nie powiodl sie (product_id={$productId})");
        }
        $statusRowCount = $stmtStatus->rowCount();

        // BLOCKER 2: licznik liczy WYLACZNIE faktyczne zmiany WARTOSCI statusu.
        //
        // Samo rowCount() > 0 nie wystarcza, bo WHERE tego UPDATE-u ma DWA
        // alternatywne warunki: zmiane statusu ALBO wyzerowanie stocku przy
        // statusie juz rownym 'missing'. Drugi przypadek podnosi rowCount,
        // a NIE JEST przejsciem availability_status i nie moze byc tak raportowany.
        //
        // Warunek jest koniunkcja trzech rzeczy: znana poprzednia wartosc (wiersz
        // istnial), roznica wartosci oraz potwierdzone trafienie UPDATE-u. Trzeci
        // czlon chroni przed policzeniem przejscia, ktorego rownolegly proces
        // dokonal przed nami — wtedy UPDATE trafia w 0 wierszy.
        $statusZmieniony = ($previousAvailability !== null
            && $previousAvailability !== $availabilityStatus
            && $statusRowCount > 0);

        if ($statusZmieniony) {
            $totalStatusWrites++;
            echo "AVAILABILITY_CHANGED product_id=$productId {$previousAvailability} -> {$availabilityStatus}"
                . ($recoveryZMissing ? ' RECOVERY' : '') . "\n";
            $logger->info('shoper_build_products', 'AVAILABILITY_CHANGED', [
                'product_id' => $productId,
                'mode' => $mode,
                'z' => $previousAvailability,
                'na' => $availabilityStatus,
                'source_state' => $rawSourceState,
                'recovery' => $recoveryZMissing ? 1 : 0,
            ], 0);
        } elseif ($statusRowCount > 0) {
            // Status bez zmian, ale stock zostal doprowadzony do 0 dla wiersza
            // juz oznaczonego jako 'missing'. Sygnal idzie na stdout, CELOWO bez
            // wpisu do sys_logs i BEZ podbicia licznika — to korekta danych,
            // nie przejscie stanu.
            echo "AVAILABILITY_STOCK_FORCED product_id=$productId status=$availabilityStatus\n";
        }

        $dataJson = $rawProduct['data_json'];

        $productData = json_decode((string) $dataJson, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo "ERROR: Failed to decode JSON for product_id=$productId: " . json_last_error_msg() . "\n";
            $logger->error('shoper_build_products', 'JSON decode error', ['product_id' => $productId, 'error' => json_last_error_msg()], 0);
            continue;
        }

        $shoperProductId = $productId;
        $rawSku = (string) ($productData['code'] ?? '');
        $sku = $rawSku;
        $rawSkuLength = mb_strlen($rawSku, 'UTF-8');
        if ($rawSkuLength > 64) {
            $sku = mb_substr($rawSku, 0, 64, 'UTF-8');
            echo "SKU_TRUNCATED product_id=$productId original_len=$rawSkuLength stored_len=64\n";
        }

        $name = '';
        if (isset($productData['translations']['pl_PL']['name'])) {
            $name = (string) $productData['translations']['pl_PL']['name'];
        }
        if ($name === '') {
            $name = $sku !== '' ? $sku : "product_$productId";
        }

        $productIsActive = (string) ($productData['translations']['pl_PL']['active'] ?? '0');
        $producerId = (int) ($productData['producer_id'] ?? 0);
        $producerName = null;

        if ($producerId > 0 && isset($producersMap[(string) $producerId])) {
            $producerNameCandidate = trim((string) $producersMap[(string) $producerId]);
            $producerName = $producerNameCandidate !== '' ? $producerNameCandidate : null;
        }

        $brandSource = $producerName;
        $brandName = null;
        $brandMode = '';

        if ($producerName === null || trim((string) $producerName) === '') {
            $brandName = 'Solarli';
            $brandMode = 'fallback_solarli_no_producer';
        } elseif ($producerName === 'Sklep Jelonek-dystrybutor') {
            $brandName = 'Solarli';
            $brandMode = 'mapped_jelonek_to_solarli';
        } else {
            $brandName = $producerName;
            $brandMode = 'producer_as_brand';
        }

        // --- Allowlist stockow produktu ---
        // Zrodlem prawdy jest src_shoper_products.data_json:
        //   main stock -> $.stock.stock_id  (JSON string)
        //   warianty   -> $.options[]       (JSON array, elementy = stock_id int)
        // Stocki obecne w RAW, ale spoza allowlisty, sa ignorowane.
        $stockAllowlistError = null;
        $mainStockId = 0;
        $stockAllowlist = [];

        $mainStockIdRaw = $productData['stock']['stock_id'] ?? null;
        if (is_int($mainStockIdRaw) || (is_string($mainStockIdRaw) && ctype_digit($mainStockIdRaw))) {
            $mainStockId = (int) $mainStockIdRaw;
        }

        if ($mainStockId <= 0) {
            $stockAllowlistError = 'invalid_main_stock_id';
        } else {
            $stockAllowlist[] = $mainStockId;

            $optionStockIdsRaw = $productData['options'] ?? null;
            if (!is_array($optionStockIdsRaw) || !array_is_list($optionStockIdsRaw)) {
                $stockAllowlistError = 'invalid_options_type';
            } else {
                foreach ($optionStockIdsRaw as $optionStockIdRaw) {
                    $optionStockId = 0;
                    if (is_int($optionStockIdRaw) || (is_string($optionStockIdRaw) && ctype_digit($optionStockIdRaw))) {
                        $optionStockId = (int) $optionStockIdRaw;
                    }

                    if ($optionStockId <= 0) {
                        $stockAllowlistError = 'invalid_option_stock_id';
                        break;
                    }

                    $stockAllowlist[] = $optionStockId;
                }
            }
        }

        $stockRowsAllowed = [];
        // Wiersze obecne w RAW, ale oznaczone przez reconciliation jako nieobecne
        // w źródle. Celowo NIE trafiają do $stockRowsAllowed — dla buildera mają
        // znaczyć to samo co brak wiersza.
        $staleStockIds = [];
        // Nowy powód skipu NIE MOŻE przerywać trybu 'build'. Powód: stan 'missing'
        // jest lepki i cofa go wyłącznie osobny skrypt reconciliation, więc `break`
        // zatrzymałby postęp trybu 'build' na tym produkcie NA STAŁE — a tryb 'build'
        // nigdy nie doszedłby do NO_WORK_BUILD, czyli nigdy nie przełączyłby się
        // na 'refresh'. Istniejące powody skipu zachowują dotychczasowe zachowanie.
        $skipMoznaKontynuowac = false;

        if ($stockAllowlistError === null) {
            $stockAllowlist = array_values(array_unique($stockAllowlist));
            sort($stockAllowlist, SORT_NUMERIC);

            $allowCount = count($stockAllowlist);
            if (!isset($stmtStocksAllowCache[$allowCount])) {
                $placeholders = implode(',', array_fill(0, $allowCount, '?'));
                $stmtStocksAllowCache[$allowCount] = $pdo->prepare("
                    SELECT stock_id, data_json, source_state
                    FROM src_shoper_product_stocks
                    WHERE stock_id IN ($placeholders)
                    ORDER BY stock_id ASC
                ");
            }

            $stmtStocksAllow = $stmtStocksAllowCache[$allowCount];
            $stmtStocksAllow->execute($stockAllowlist);

            foreach ($stmtStocksAllow->fetchAll(PDO::FETCH_ASSOC) as $allowedStockRow) {
                $allowedStockId = (int) $allowedStockRow['stock_id'];

                // Reagujemy WYŁĄCZNIE na 'missing'. 'suspect' oznacza "nie widziany
                // w ostatnim kompletnym runie, ale widziany w poprzednim" — przy progu
                // pokrycia 0.9 run może dostać status 'complete', gubiąc do 127 stocków,
                // więc reakcja na 'suspect' wyłączyłaby z buildu produkty, które żyją.
                // Wartość nieznana (schemat nie ma CHECK) traktujemy jak 'present',
                // czyli zachowawczo: nieznany stan nie może cicho wygasić produktu.
                if ((string) $allowedStockRow['source_state'] === 'missing') {
                    $staleStockIds[] = $allowedStockId;
                    continue;
                }

                $stockRowsAllowed[$allowedStockId] = $allowedStockRow;
            }

            $missingStockIds = [];
            foreach ($stockAllowlist as $expectedStockId) {
                if (isset($stockRowsAllowed[$expectedStockId])) {
                    continue;
                }
                if (in_array($expectedStockId, $staleStockIds, true)) {
                    continue; // brak wiersza to co innego niz wiersz oznaczony
                }
                $missingStockIds[] = $expectedStockId;
            }

            // Kolejnosc ma znaczenie: faktyczny brak wiersza jest powazniejszy
            // i zachowuje dotychczasowa semantyke (z `break` w trybie 'build').
            if (!empty($missingStockIds)) {
                $stockAllowlistError = 'missing_stock_rows:' . implode(',', $missingStockIds);
            } elseif (!empty($staleStockIds)) {
                $stockAllowlistError = 'stale_stock_rows:' . implode(',', $staleStockIds);
                $skipMoznaKontynuowac = true;
            }
        }

        // Fail closed: bez kompletu oczekiwanych stockow nie liczymy czesciowego pricingu.
        if ($stockAllowlistError !== null) {
            echo "SKIP_INCOMPLETE_STOCKS product_id=$productId reason=$stockAllowlistError expected=" . implode(',', $stockAllowlist) . "\n";
            $logger->warn('shoper_build_products', 'SKIP_INCOMPLETE_STOCKS', [
                'product_id' => $productId,
                'mode' => $mode,
                'reason' => $stockAllowlistError,
                'main_stock_id' => $mainStockId,
                'expected_stock_ids' => $stockAllowlist,
                'stale_stock_ids' => $staleStockIds,
            ], 0);
            $totalSkips++;

            if ($mode === 'build' && !$skipMoznaKontynuowac) {
                break;
            }

            continue;
        }

        // Deterministyczna kolejnosc uzytych stockow (rosnaco po stock_id).
        ksort($stockRowsAllowed, SORT_NUMERIC);

        $priceGross = null;
        $purchasePriceNet = null;
        $allegroPriceGross = null;
        if (isset($productData['stock']['price'])) {
            $priceGross = (string) $productData['stock']['price'];
        }

        $stockQuantity = 0;
        $stocksJsonUsed = '';

        foreach ($stockRowsAllowed as $usedStockId => $usedStockRow) {
            $stocksJsonUsed .= '|' . $usedStockId . ':' . (string) $usedStockRow['data_json'];
        }

        $stockRow = $stockRowsAllowed[$mainStockId];
        $stockData = json_decode((string) $stockRow['data_json'], true);
        if (json_last_error() === JSON_ERROR_NONE) {
            if ($priceGross === null && isset($stockData['price'])) {
                $priceGross = (string) $stockData['price'];
            }

            $stockIsActive = (string) ($stockData['active'] ?? '0');
            if ($productIsActive === '1' && $stockIsActive === '1') {
                $stockQuantity = (int) ($stockData['stock'] ?? 0);
            } else {
                $stockQuantity = 0;
            }
        }

        // PATCH 3 (G3=D2, G4=C1): produkt nieobecny w zrodle ma stock 0.
        //
        // TO JEST REGULA DERYWACJI, NIE MUTACJA — i to jest cala pointa.
        // Upsert nizej ma stock = VALUES(stock), wiec jednorazowy zewnetrzny
        // UPDATE products SET stock = 0 zostalby cofniety przy najblizszym
        // buildzie. Wymuszenie liczy sie TUTAJ, przy kazdym przebiegu, wiec
        // przezywa dowolna liczbe rebuildow.
        //
        // Reaguje WYLACZNIE 'missing'. 'suspect' oznacza "nie widziany w ostatnim
        // kompletnym runie, ale widziany w poprzednim"; przy progu pokrycia 0.9 run
        // moze dostac status 'complete', gubiac do ~85 produktow, wiec zerowanie
        // na 'suspect' zdjeloby ze sprzedazy produkty, ktore zyja.
        //
        // Ceny NIE sa ruszane (G4=C1): purchase_price_net i allegro_price_gross sa
        // jedynymi danymi potrzebnymi do wznowienia oferty, gdy produkt wroci,
        // a publikacje i tak blokuje INVALID_OFFER_STOCK w warstwie kanalu.
        if ($availabilityStatus === 'missing') {
            $stockQuantity = 0;
        }

        $variantNetPrices = [];

        foreach ($stockRowsAllowed as $stockRowAll) {
            $stockDataAll = json_decode((string) $stockRowAll['data_json'], true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($stockDataAll)) {
                continue;
            }

            $optionsMap = $stockDataAll['options'] ?? [];
            if (!is_array($optionsMap)) {
                continue;
            }

            foreach ($optionsMap as $optionId => $optionValueIdRaw) {
                $optionValueId = (int) $optionValueIdRaw;
                if ($optionValueId <= 0) {
                    continue;
                }

                $stmtOptionValue->execute([':option_value_id' => $optionValueId]);
                $optionValueRow = $stmtOptionValue->fetch(PDO::FETCH_ASSOC);
                if (!$optionValueRow || empty($optionValueRow['data_json'])) {
                    continue;
                }

                $optionValueData = json_decode((string) $optionValueRow['data_json'], true);
                if (json_last_error() !== JSON_ERROR_NONE || !is_array($optionValueData)) {
                    continue;
                }

                $optionValueText = (string) ($optionValueData['translations']['pl_PL']['value'] ?? '');
                if ($optionValueText === '') {
                    continue;
                }

                if (preg_match('/-\s*([0-9]+(?:[.,][0-9]+)?)\s*zł(?:\/[[:alpha:].]+)?\s*netto/iu', $optionValueText, $m)) {
                    $netPrice = (float) str_replace(',', '.', $m[1]);
                    if ($netPrice > 0) {
                        $variantNetPrices[] = $netPrice;
                    }
                }
            }
        }

        if (!empty($variantNetPrices)) {
            $purchasePriceNet = number_format(min($variantNetPrices) * 0.90, 2, '.', '');
        } elseif ($priceGross !== null && (float) $priceGross > 0) {
            $purchasePriceNet = number_format((((float) $priceGross) / 1.23) * 0.90, 2, '.', '');
        }

        if ($purchasePriceNet !== null) {
            $allegroPriceGross = number_format(
                (float) $purchasePriceNet * $marginMultiplier * $vatMultiplier * $commissionMultiplier,
                2,
                '.',
                ''
            );
        }

        if ($priceGross === null) {
            $priceGross = '0.00';
        }

        $priceGross = str_replace(',', '.', (string) $priceGross);

        $stmtImages->execute([':product_id' => $productId]);
        $imageRows = $stmtImages->fetchAll(PDO::FETCH_ASSOC);

        $images = [];
        $imagesJsonUsed = '';
        // Zdjecia obecne w RAW, ale oznaczone przez reconciliation jako nieobecne
        // w zrodle. Celowo NIE trafiaja ani do $images, ani do $imagesJsonUsed —
        // dla buildera maja znaczyc to samo co brak wiersza.
        //
        // ZAKRES FILTRA: obejmuje WYLACZNIE $.integrator.images. Klucz $.main_image
        // pochodzi z src_shoper_products.data_json i przechodzi do products.raw_json
        // nieprzefiltrowany — moze wiec wskazywac martwy gfx_id. Nie zakladaj,
        // ze caly raw_json jest wolny od martwych zdjec — wolna jest jedna sciezka.
        // Stan na zweryfikowano 2026-08-19 (twierdzenie o DANYCH, nie o kodzie,
        // wiec moze sie zdezaktualizowac): main_image ma 0 czytelnikow w repo,
        // a produkty osiagalne przez ten filtr maja tam gfx_id zywy; martwy
        // main_image wystepuje wylacznie u 6544/6672/6675, czyli u produktow
        // odcietych wczesniej przez SKIP_INCOMPLETE_STOCKS.
        $staleImageGfxIds = [];

        foreach ($imageRows as $imgRow) {
            // Predykat identyczny jak w filtrze stockow wyzej (szukaj: SKIP_INCOMPLETE_STOCKS).
            // REAKCJA JEST ODWROTNA i to jest zamierzone. Kryterium rozstrzygajace,
            // przenosne na kolejne encje: fail-closed tam, gdzie niekompletne wejscie
            // psuje wartosc WYSTAWIANA NA ZEWNATRZ (cena), fail-open tam, gdzie psuje
            // wylacznie CACHE DETEKCJI ZMIAN (source_hash). Drugie naprawia kolejny run,
            // pierwszego nie naprawia nic. Uwaga na skrot mysli: zdjecia tez wchodza do
            // wartosci liczonej — do $sourceHash, patrz komentarz przy $imagesJsonUsed
            // nizej — ale nie do zadnej wartosci wystawianej na zewnatrz.
            // Nie kopiuj stad zalozenia o fail-closed i nie kopiuj tam zalozenia o fail-open.
            // 'suspect' oznacza "nie widziany w ostatnim kompletnym runie, ale widziany
            // w poprzednim" i nie jest rownoznaczny ze znikniecem ze zrodla. Wartosc
            // nieznana (schemat nie ma CHECK) traktujemy zachowawczo jak 'present':
            // nieznany stan nie moze cicho usunac zdjecia z katalogu.
            if ((string) $imgRow['source_state'] === 'missing') {
                $staleImageGfxIds[] = (int) $imgRow['gfx_id'];
                continue;
            }

            // KOLEJNOSC MA ZNACZENIE: wiersz odfiltrowany nie moze trafic do
            // $imagesJsonUsed. To ta akumulacja wchodzi do $sourceHash, wiec gdyby
            // martwy wiersz nadal do niej wchodzil, hash zostalby identyczny, tryb
            // 'refresh' dalby SKIP (unchanged) i naprawa nigdy nie dotarlaby do products.
            $imagesJsonUsed .= '|' . (string) $imgRow['data_json'];

            $gfxId = (int) $imgRow['gfx_id'];
            $imageName = (string) $imgRow['name'];
            $extension = (string) $imgRow['extension'];
            $isMain = (int) $imgRow['is_main'];
            $sortOrder = (int) $imgRow['sort_order'];

            $encodedName = rawurlencode(basename($imageName));
            $imageUrl = rtrim($shoperBaseUrl, '/') . "/environment/cache/images/productGfx_{$gfxId}_0_0/{$encodedName}";

            $images[] = [
                'gfx_id' => $gfxId,
                'url' => $imageUrl,
                'is_main' => $isMain,
                'sort_order' => $sortOrder,
                'extension' => $extension,
                'name' => $imageName,
            ];
        }

        $producerNameForHash = $producerName ?? '';
        $brandNameForHash = $brandName ?? '';
        $sourceHash = sha1($dataJson . '|' . $stocksJsonUsed . '|' . $imagesJsonUsed . '|' . $producerId . '|' . $producerNameForHash . '|' . $brandNameForHash);

        // BLOCKER 1: recovery 'missing' -> 'present' OMIJA te bramke.
        //
        // Powod jest waski i konkretny: stock wyzerowany regula derywacji odbudowuje
        // sie WYLACZNIE przez UPSERT, a UPSERT stoi za ta bramka. Produkt wracajacy
        // ze zrodla z niezmienionym data_json ma identyczny source_hash, wiec bez tego
        // warunku dostawalby status 'present' przy stocku 0 — i zostawal tak na stale,
        // bo kazdy kolejny przebieg widzi ten sam hash.
        //
        // ZAKRES OBEJSCIA JEST MINIMALNY I TAKI MA POZOSTAC:
        //   - dziala tylko dla przejscia missing -> present,
        //   - dziala tylko raz: po tym przebiegu poprzedni status to juz 'present',
        //     wiec kolejny przebieg wraca do normalnego SKIP (unchanged),
        //   - NIE zmienia source_hash. Dodanie do niego source_state uniewaznialoby
        //     cache calego katalogu, zeby rozwiazac przypadek dotyczacy pojedynczych
        //     wierszy.
        //
        // suspect -> present tego nie potrzebuje: 'suspect' nigdy nie zerowal stocku.
        //
        // BLOCKER z DRUGIEGO REVIEW: sama flaga recovery NIE WYSTARCZA.
        //
        // Scenariusz, ktory ja omija: produkt wraca ze zrodla, ale w TYM SAMYM
        // przebiegu jego stock ma jeszcze source_state = 'missing'. Status zapisuje sie
        // przed bramka stockow, wiec staje sie 'present', po czym iteracja urywa sie
        // na SKIP_INCOMPLETE_STOCKS i UPSERT nie odbudowuje stocku. W kolejnym
        // przebiegu poprzedni status to juz 'present', czyli recoveryZMissing = false,
        // a source_hash bywa niezmieniony — produkt zostawalby ze stockiem 0
        // mimo swiezego, dodatniego stocku w zrodle.
        //
        // Lekarstwo jest niezalezne od statusu i od hasha: porownujemy WYLICZONY
        // stock z tym, co faktycznie lezy w products. Roznica oznacza, ze wiersz jest
        // nieaktualny, wiec bramka hasha nie moze go przepuscic.
        //
        // Ten warunek jest w normalnej pracy MARTWY: zmiana ilosci w zrodle zmienia
        // data_json stocku, ten wchodzi do $stocksJsonUsed, a $stocksJsonUsed do hasha —
        // wiec hash i tak by sie rozjechal. Odpala sie wylacznie tam, gdzie hash
        // sie NIE zmienil, a wiersz mimo to jest nieswiezy, czyli po pominietym UPSERT-cie.
        // Nie wprowadza zadnego nowego trwalego stanu ani kolumny.
        $stockRozniSie = ($wierszProductsIstnieje && $previousStock !== $stockQuantity);

        if ($mode === 'refresh' && !$recoveryZMissing && !$stockRozniSie) {
            $stmtCheck->execute([':pid' => $shoperProductId]);
            $existingRow = $stmtCheck->fetch(PDO::FETCH_ASSOC);

            if ($existingRow) {
                $existingJson = json_decode((string) $existingRow['raw_json'], true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    $existingHash = $existingJson['integrator']['source_hash'] ?? '';
                    if ($existingHash === $sourceHash) {
                        echo "SKIP $shoperProductId (unchanged)\n";
                        $totalSkips++;
                        continue;
                    }
                }
            }
        } elseif ($mode === 'refresh' && $recoveryZMissing) {
            echo "FORCE_REBUILD_AFTER_RECOVERY product_id=$productId (pominieto bramke hasha, odbudowa stocku)\n";
        } elseif ($mode === 'refresh' && $stockRozniSie) {
            echo "FORCE_REBUILD_STOCK_MISMATCH product_id=$productId products_stock="
                . ($previousStock === null ? 'NULL' : $previousStock)
                . " wyliczony=$stockQuantity\n";
        }

        // Log celowo stoi PO bramce SKIP (unchanged), a nie zaraz po petli: opisuje
        // ZDARZENIE BUDOWY produktu, nie stan trwaly. Stan trwaly jest w kazdej chwili
        // do odczytania z src_shoper_product_images.source_state. Gdyby log stal przed
        // bramka, te same wiersze wracalyby do sys_logs przy KAZDYM przebiegu 'refresh'
        // w nieskonczonosc, mimo ze nic sie nie zmienia.
        //
        // CZEGO TEN SYGNAL NIE OBEJMUJE: produktow odcietych WCZESNIEJ. Produkt
        // skipowany na stale_stock_rows (blok SKIP_INCOMPLETE_STOCKS, :329-346)
        // i produkt bez wiersza w src_shoper_products nigdy tu nie dochodza,
        // wiec ich martwe zdjecia zostaja
        // w products.raw_json BEZ ZADNEGO wpisu w logu. Brak wpisow NIE oznacza
        // wiec "katalog czysty" — najgorsze przypadki sa z definicji ciche
        // i naprawia je dopiero PATCH 3.
        if (!empty($staleImageGfxIds)) {
            echo "STALE_IMAGES_FILTERED product_id=$productId gfx_ids=" . implode(',', $staleImageGfxIds) . " kept=" . count($images) . "\n";
            $logger->info('shoper_build_products', 'STALE_IMAGES_FILTERED', [
                'product_id' => $productId,
                'mode' => $mode,
                'stale_gfx_ids' => $staleImageGfxIds,
                'kept_images' => count($images),
            ], 0);

            // Produkt stracil WSZYSTKIE zdjecia. Swiadomie NIE jest to skip ani blad —
            // builder nie jest fail-closed na braku zdjec, a brak zdjecia blokuje
            // publikacje w warstwie kanalu (docs/08_PRODUCT_REQUIREMENTS.md par. 12),
            // nie w builderze. Konkretna twarda bramka w kodzie to dzis
            // cron/allegro_generate_offer_v2.php, kod bledu NO_VALID_IMAGES — blokada
            // wysylki przy count($filteredImageUrls) === 0 po sondzie sieciowej
            // filterReachableImageUrls(). Kod NO_IMAGES w tym samym pliku daje JEDYNIE
            // warning, wiec sam nie blokuje. Kto usunie stamtad sonde, musi zachowac
            // sprawdzenie licznika albo awansowac NO_IMAGES do bledu.
            // Kotwice celowo symboliczne, nie liniowe — numery linii w cudzym pliku
            // gnija po cichu przy pierwszej jego edycji.
            // Pusta lista zdjec nie jest zreszta stanem nowym: 33 produkty maja
            // integrator.images = [] juz dzis (zweryfikowano 2026-08-19).
            // Sam sygnal ma jednak nie byc cichy.
            if (empty($images)) {
                $logger->warn('shoper_build_products', 'NO_IMAGES_AFTER_FILTER', [
                    'product_id' => $productId,
                    'mode' => $mode,
                    'stale_gfx_ids' => $staleImageGfxIds,
                ], 0);
            }
        }

        if ($producerId > 0) {
            $productData['producer_id'] = $producerId;
        }
        $productData['producer_name'] = $producerName;
        $productData['brand_name'] = $brandName;

        $existingIntegrator = $productData['integrator'] ?? [];
        if (!is_array($existingIntegrator)) {
            $existingIntegrator = [];
        }

        $existingIntegrator['computed_stock'] = $stockQuantity;
        $existingIntegrator['computed_price_gross'] = $priceGross;
        $existingIntegrator['images'] = $images;
        $existingIntegrator['producer'] = [
            'producer_id' => $producerId > 0 ? $producerId : null,
            'producer_name' => $producerName,
        ];
        $existingIntegrator['brand'] = [
            'brand_name' => $brandName,
            'brand_source' => $brandSource,
            'brand_mode' => $brandMode,
        ];
        $existingIntegrator['source'] = 'shoper';
        $existingIntegrator['source_hash'] = $sourceHash;

        $productData['integrator'] = $existingIntegrator;

        $rawJson = json_encode($productData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (json_last_error() !== JSON_ERROR_NONE) {
            echo "ERROR: Failed to encode raw_json for product_id=$productId: " . json_last_error_msg() . "\n";
            $logger->error('shoper_build_products', 'JSON encode error', ['product_id' => $productId, 'error' => json_last_error_msg()], 0);
            continue;
        }

        // Kategoria Allegro z mapy DEFAULT po GLOWNEJ kategorii Shoper. Brak
        // mapowania NIE blokuje builda: wiersz dostaje NULL (istniejacy NULL
        // zostaje NULL), a komunikat pozwala operatorowi dopisac wiersz do mapy.
        // Istniejaca wartosc w products jest chroniona przez COALESCE w upsercie.
        $shoperCategoryId = (int) ($productData['category_id'] ?? 0);
        $allegroCategoryId = $categoryMap[$shoperCategoryId] ?? null;
        if ($allegroCategoryId === null) {
            echo "CATEGORY_UNMAPPED product_id=$productId shoper_category_id=$shoperCategoryId\n";
        }

        $stmtUpsert->execute([
            ':shoper_product_id' => $shoperProductId,
            ':sku' => $sku,
            ':name' => $name,
            ':price_gross' => $priceGross,
            ':purchase_price_net' => $purchasePriceNet,
            ':allegro_price_gross' => $allegroPriceGross,
            ':stock' => $stockQuantity,
            ':allegro_category_id' => $allegroCategoryId,
            ':raw_json' => $rawJson,
            // PATCH 3: potrzebne dla INSERT-u nowego produktu. $stmtStatus wyzej
            // jest UPDATE-em, wiec dla wiersza, ktory jeszcze nie istnieje, trafia
            // w 0 wierszy — bez tego pola nowy produkt dostawalby DEFAULT 'present'
            // niezaleznie od stanu zrodla.
            ':availability_status' => $availabilityStatus,
        ]);

        $totalUpserts++;

        if ($productId > $maxProcessedId) {
            $maxProcessedId = $productId;
        }

        $producerText = $producerName !== null ? $producerName : 'null';
        $brandText = $brandName !== null ? $brandName : 'null';
        echo "PRODUCT $shoperProductId SKU=$sku PRICE=$priceGross STOCK=$stockQuantity IMAGES=" . count($images) . " PRODUCER_ID=$producerId PRODUCER_NAME=$producerText BRAND_NAME=$brandText BRAND_MODE=$brandMode\n";
    }

    $savedState = false;
    $nextLastId = $lastId;

    if ($mode === 'build') {
        if ($totalUpserts > 0 && $maxProcessedId > 0) {
            $nextLastId = $maxProcessedId;
            $newState = ['mode' => 'build', 'last_id' => $nextLastId];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            $savedState = true;
        }
    } elseif ($mode === 'refresh') {
        if ($totalUpserts > 0 && $maxProcessedId > 0) {
            $nextLastId = $maxProcessedId;
            $newState = ['mode' => 'refresh', 'last_id' => $nextLastId];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            $savedState = true;
        } elseif ($totalProducts > 0) {
            $nextLastId = $lastSeenId;
            $newState = ['mode' => 'refresh', 'last_id' => $nextLastId];
            file_put_contents($stateFile, json_encode($newState), LOCK_EX);
            $savedState = true;
        }
    }

    echo "DONE\n";
    echo "TOTAL_PRODUCTS: $totalProducts\n";
    echo "TOTAL_UPSERTS: $totalUpserts\n";
    echo "TOTAL_SKIPS: $totalSkips\n";
    echo "TOTAL_STATUS_WRITES: $totalStatusWrites\n";
    if ($savedState) {
        echo "NEXT_LAST_ID_SAVED: $nextLastId\n";
    }

    $endTime = microtime(true);
    $durationMs = (int) (($endTime - $startTime) * 1000);
    echo "DURATION_MS: $durationMs\n";

    file_put_contents($logFile, date('Y-m-d H:i:s') . " DONE mode=$mode products=$totalProducts upserts=$totalUpserts skips=$totalSkips status_writes=$totalStatusWrites last_id=$nextLastId duration_ms=$durationMs\n", FILE_APPEND);

    $meta = [
        'mode' => $mode,
        'last_id' => $lastId,
        'total_products' => $totalProducts,
        'total_upserts' => $totalUpserts,
        'total_skips' => $totalSkips,
        // PATCH 3: liczba FAKTYCZNYCH przejsc availability_status. Celowo NIE wchodzi
        // do $totalUpserts — patrz komentarz przy deklaracji licznika.
        'total_status_writes' => $totalStatusWrites,
        'producers_map_exists' => $producersMapExists ? 1 : 0,
        'producers_map_count' => count($producersMap),
    ];
    if ($savedState) {
        $meta['next_last_id'] = $nextLastId;
    }

    $logger->info('shoper_build_products', 'OK', $meta, $durationMs);

} catch (Throwable $e) {
    $endTime = microtime(true);
    $durationMs = (int) (($endTime - $startTime) * 1000);

    // Treść wyjątku i stack trace NIE trafiają na stdout. Powód konkretny:
    // wyjątek z `new Db(...)` to PDOException niosąca w komunikacie użytkownika
    // bazy i host klienta ("Access denied for user '...'@'...'"), a ramka #0
    // stack trace'u to PDO->__construct(...) — przy zend.exception_ignore_args=Off
    // PHP wypisuje tam argumenty ucięte do 15 znaków, czyli login i PREFIKS HASŁA.
    // Wartości tej dyrektywy na hostingu nikt nie zmierzył. Stdout crona bywa
    // mailowany poza serwer plaintextem.
    //
    // $logFile jest przypisywany dopiero wewnątrz try, więc w tym bloku bywa
    // nieustawiony — ścieżkę wyliczamy tu ponownie, nie polegając na nim.
    $sciezkaLogu = __DIR__ . '/../logs/shoper_build_products.log';
    $szczegolyZapisane = @file_put_contents(
        $sciezkaLogu,
        "[" . date('Y-m-d H:i:s') . "] FATAL: " . $e->getMessage() . "\n",
        FILE_APPEND
    );
    if ($szczegolyZapisane === false) {
        echo "FATAL_ERROR: operacja przerwana. Nie udalo sie takze zapisac szczegolow do pliku logu.\n";
        echo "             Typ wyjatku: " . get_class($e) . "\n";
    } else {
        echo "FATAL_ERROR: operacja przerwana. Szczegoly w {$sciezkaLogu}\n";
    }

    // Awaryjne logowanie opakowane w OSOBNY try/catch: wyjątek rzucony wewnątrz
    // bloku catch nie jest łapany przez ten sam try. Gdy padło połączenie DB,
    // $logger->error() rzuciłby ponownie i skrypt zakończyłby się uncaught fatal
    // z pełnym komunikatem i stack trace na stderr, z kodem wyjścia 255 zamiast 1 —
    // czyli dokładnie tym, co ten blok powyżej usuwa ze stdout.
    //
    // Klucz 'trace' celowo USUNIĘTY także z sys_logs: baza jest uznana za
    // skompromitowaną, a trace niesie tam ten sam prefiks hasła co na stdout.
    if (isset($logger)) {
        try {
            $logger->error('shoper_build_products', 'Exception', [
                'mode' => $mode ?? 'unknown',
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ], $durationMs);
        } catch (Throwable $logException) {
            // Świadomie połykany i CELOWO bez treści: gdyby tu wypisać
            // $logException, wróciłby komunikat PDOException z użytkownikiem
            // i hostem bazy — czyli to, przed czym broni cały ten blok.
            @file_put_contents(
                $sciezkaLogu,
                "[" . date('Y-m-d H:i:s') . "] WARN: zapis do sys_logs nie powiodl sie (" . get_class($logException) . ")\n",
                FILE_APPEND
            );
        }
    }

    exit(1);
}

$output = ob_get_clean();
echo $output;
exit(0);