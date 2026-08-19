<?php
declare(strict_types=1);

/**
 * Test PATCH 3 — availability_status.
 *
 * Uruchomienie:  php tests/patch3_availability_test.php
 *
 * ZERO dostępu do bazy, ZERO config.php, ZERO sieci. Test składa się z dwóch części:
 *
 *   A. LOGIKA CZYSTA — mapowanie source_state -> availability_status oraz derywacja
 *      stocku. Ścieżka 'suspect' ma na produkcji populację 0 i nie da się jej
 *      przetestować na żywych danych, więc jest testowana WYŁĄCZNIE tutaj.
 *      To jest jedyne miejsce, które pilnuje decyzji G3=D2.
 *
 *   B. NIEZMIENNIKI PLIKÓW — kolejność bloków w cron/shoper_build_products.php
 *      oraz kształt zapytań. Cały PATCH 3 stoi na tym, że zapis statusu wykonuje
 *      się PRZED trzema bramkami wyjścia z iteracji. Przesunięcie go niżej nie
 *      wywoła żadnego błędu — po prostu cicho przestanie działać dla produktów,
 *      dla których powstał. Ten blok testów jest zabezpieczeniem właśnie przed tym.
 */

$sciezkaBuildera = __DIR__ . '/../cron/shoper_build_products.php';
$sciezkaSierot = __DIR__ . '/../cron/shoper_reconcile_orphan_products.php';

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

/**
 * Odwzorowanie mapowania z cron/shoper_build_products.php.
 * Zwraca [availability_status, czy_warn].
 */
function mapujStan(string $sourceState): array
{
    if ($sourceState === 'missing') {
        return ['missing', false];
    }
    if ($sourceState === 'suspect') {
        return ['suspect', false];
    }
    if ($sourceState === 'present') {
        return ['present', false];
    }
    return ['present', true];
}

/**
 * Odwzorowanie derywacji stocku z cron/shoper_build_products.php.
 * $stockZDerywacji to wartość policzona z flag active i ilości w stocku.
 */
function derywujStock(string $availabilityStatus, int $stockZDerywacji): int
{
    if ($availabilityStatus === 'missing') {
        return 0;
    }
    return $stockZDerywacji;
}

/**
 * BLOCKER 1 — odwzorowanie flagi $recoveryZMissing z buildera.
 * $poprzedni === null oznacza, że wiersza w products jeszcze nie ma.
 */
function czyRecovery(?string $poprzedni, string $nowy): bool
{
    return $poprzedni === 'missing' && $nowy === 'present';
}

/**
 * BLOCKER 1 — odwzorowanie bramki SKIP (unchanged) z buildera.
 * Zwraca true, gdy iteracja ma się urwać przed UPSERT-em.
 */
function czySkipUnchanged(string $mode, bool $hashRowny, bool $recovery, bool $stockRozniSie = false): bool
{
    return $mode === 'refresh' && !$recovery && !$stockRozniSie && $hashRowny;
}

/**
 * BLOCKER 2 — odwzorowanie licznika $totalStatusWrites.
 * Liczy WYŁĄCZNIE faktyczne zmiany WARTOŚCI availability_status.
 * $rowCount pochodzi z UPDATE-u, którego WHERE ma dwa alternatywne warunki,
 * więc sam w sobie nie świadczy o przejściu stanu.
 */
function liczStatusWrite(?string $poprzedni, string $nowy, bool $updateOk, int $rowCount): int
{
    if (!$updateOk) {
        return 0;
    }
    return ($poprzedni !== null && $poprzedni !== $nowy && $rowCount > 0) ? 1 : 0;
}

echo "=== A. LOGIKA CZYSTA ===\n";

// --- A1. Mapowanie stanów (G1=A2, G2, G7=E1) ---
sprawdz('present -> present', mapujStan('present') === ['present', false]);
sprawdz('suspect -> suspect', mapujStan('suspect') === ['suspect', false]);
sprawdz('missing -> missing', mapujStan('missing') === ['missing', false]);

// Fail-open na wartości nieznanej. Schemat kolumny nie ma CHECK, więc literówka
// w słowniku jest realnym scenariuszem — i nie może cicho wygasić produktu.
sprawdz('pusty string -> present + WARN', mapujStan('') === ['present', true]);
sprawdz('literowka "missng" -> present + WARN', mapujStan('missng') === ['present', true]);
sprawdz('wielkosc liter ma znaczenie: "MISSING" -> present + WARN', mapujStan('MISSING') === ['present', true]);
sprawdz('"orphan" (odrzucona wartosc G2) -> present + WARN', mapujStan('orphan') === ['present', true]);

// --- A2. Derywacja stocku (G3=D2, G4=C1) ---
// TO JEST NAJWAŻNIEJSZY TEST CAŁEGO PLIKU. Decyzja G3=D2 mówi wprost:
// 'suspect' zmienia status, ale NIE zeruje stocku. Przy progu pokrycia 0.9 run
// może dostać 'complete', gubiąc do ~85 produktów z 850 — zerowanie na 'suspect'
// zdjęłoby ze sprzedaży produkty, które żyją.
sprawdz('missing zeruje stock (bylo 426)', derywujStock('missing', 426) === 0);
sprawdz('missing zeruje stock (bylo 1)', derywujStock('missing', 1) === 0);
sprawdz('missing przy stocku juz 0 zostaje 0', derywujStock('missing', 0) === 0);
sprawdz('SUSPECT NIE zeruje stocku (7 -> 7)', derywujStock('suspect', 7) === 7);
sprawdz('SUSPECT NIE zeruje stocku (426 -> 426)', derywujStock('suspect', 426) === 426);
sprawdz('present nie rusza stocku (12 -> 12)', derywujStock('present', 12) === 12);
sprawdz('nieznany stan (fail-open jako present) nie zeruje stocku', derywujStock(mapujStan('cokolwiek')[0], 55) === 55);

// --- A3. Przypadki kontrolne PATCH 3, stan RAW zmierzony 2026-08-19 ---
$przypadki = [
    // shoper_product_id => [source_state w RAW, stock przed derywacja, oczekiwany status, oczekiwany stock]
    6544 => ['missing', 0, 'missing', 0],
    6672 => ['missing', 0, 'missing', 0],
    6675 => ['missing', 0, 'missing', 0],
    5116 => ['present', 0, 'present', 0],
    6949 => ['present', 3, 'present', 3],
    6950 => ['present', 3, 'present', 3],
];
foreach ($przypadki as $pid => [$src, $stockPrzed, $oczStatus, $oczStock]) {
    [$status] = mapujStan($src);
    $stock = derywujStock($status, $stockPrzed);
    sprawdz("przypadek {$pid}: {$src} -> {$oczStatus}, stock {$oczStock}", $status === $oczStatus && $stock === $oczStock, "otrzymano {$status}/{$stock}");
}

echo "\n=== A4. RECOVERY I LICZNIK (BLOCKER 1 + BLOCKER 2, review 2026-08-19) ===\n";

// --- TEST A: previous=missing, new=present, sourceHash unchanged ---
// Bez obejscia produkt wracalby ze statusem 'present' i stockiem 0 NA STALE:
// UPSERT stoi za bramka hasha, a hash jest identyczny jak przed znikniecem.
sprawdz('A. missing -> present to recovery', czyRecovery('missing', 'present') === true);
sprawdz('A. recovery OMIJA SKIP unchanged mimo rownego hasha', czySkipUnchanged('refresh', true, czyRecovery('missing', 'present')) === false);
sprawdz('A. tryb build i tak nie skipuje po hashu', czySkipUnchanged('build', true, false) === false);
// Obejscie ma dzialac RAZ: po odbudowie poprzedni status to juz 'present'.
sprawdz('A. po odbudowie kolejny przebieg wraca do SKIP unchanged', czySkipUnchanged('refresh', true, czyRecovery('present', 'present')) === true);
sprawdz('A. recovery odbudowuje stock (derywacja present nie zeruje)', derywujStock('present', 12) === 12);
sprawdz('A. recovery jest liczone jako przejscie stanu', liczStatusWrite('missing', 'present', true, 1) === 1);

// --- TEST B: previous=missing, new=missing, stock=7 ---
// UPDATE trafia w wiersz (drugi czlon WHERE: stock <> 0), wiec rowCount = 1,
// ale WARTOSC statusu sie nie zmienila. Licznik MUSI zostac na 0.
sprawdz('B. missing -> missing zeruje stock 7 -> 0', derywujStock('missing', 7) === 0);
sprawdz('B. missing -> missing NIE podbija licznika mimo rowCount=1', liczStatusWrite('missing', 'missing', true, 1) === 0);
sprawdz('B. present -> missing PODBIJA licznik', liczStatusWrite('present', 'missing', true, 1) === 1);

// --- TEST C: previous=present, new=present, hash unchanged ---
sprawdz('C. present -> present przy rownym hashu nadal SKIP unchanged', czySkipUnchanged('refresh', true, czyRecovery('present', 'present')) === true);
sprawdz('C. present -> present nie podbija licznika', liczStatusWrite('present', 'present', true, 0) === 0);
sprawdz('C. zmieniony hash i tak nie skipuje', czySkipUnchanged('refresh', false, false) === false);

// --- TEST D: suspect ---
// suspect nigdy nie wyzerowal stocku, wiec suspect -> present NIE potrzebuje
// force rebuildu; wymuszanie go byloby niepotrzebnym unieważnianiem cache.
sprawdz('D. suspect -> present to NIE jest recovery', czyRecovery('suspect', 'present') === false);
sprawdz('D. suspect -> present NIE omija SKIP unchanged', czySkipUnchanged('refresh', true, czyRecovery('suspect', 'present')) === true);
sprawdz('D. suspect nie zeruje stocku (7 -> 7)', derywujStock('suspect', 7) === 7);
sprawdz('D. present -> suspect jest przejsciem stanu', liczStatusWrite('present', 'suspect', true, 1) === 1);

// --- TEST E: nowy produkt ---
// Wiersza jeszcze nie ma, wiec UPDATE trafia w 0 wierszy. Status ustawia INSERT.
// To NIE jest przejscie stanu i nie moze podbijac licznika.
sprawdz('E. nowy produkt: brak poprzedniego statusu, licznik 0', liczStatusWrite(null, 'present', true, 0) === 0);
sprawdz('E. nowy produkt jako missing tez nie podbija licznika', liczStatusWrite(null, 'missing', true, 0) === 0);
sprawdz('E. nowy produkt nie jest recovery', czyRecovery(null, 'present') === false);

// --- Odpornosc licznika ---
sprawdz('licznik: nieudany UPDATE nie liczy przejscia', liczStatusWrite('present', 'missing', false, 1) === 0);
sprawdz('licznik: wyscig (rowCount=0) nie liczy przejscia', liczStatusWrite('present', 'missing', true, 0) === 0);

echo "\n=== A5. SCENARIUSZ Z DRUGIEGO REVIEW — recovery przerwane przez skip stockow ===\n";

// Pelny scenariusz, ktory omijala sama flaga recovery:
//
//   1. products: availability_status='missing', stock=0
//   2. produkt wraca do zrodla jako source_state='present'
//   3. PRZEBIEG 1: status zapisany jako 'present' PRZED bramka stockow,
//      ale glowny stock nadal 'missing' -> SKIP_INCOMPLETE_STOCKS,
//      UPSERT sie NIE wykonuje, products.stock zostaje 0
//   4. PRZEBIEG 2: stock jest juz 'present' i derywacja daje 12
//   5. source_hash nadal ten sam
//   6. builder MUSI ominac SKIP i zapisac stock=12
//
// Kluczowa pulapka: w przebiegu 2 poprzedni status to juz 'present',
// wiec recoveryZMissing = false i sama flaga recovery NIE POMAGA.

// --- PRZEBIEG 1 ---
$p1Recovery = czyRecovery('missing', 'present');
sprawdz('A5.1 przebieg 1 jest recovery', $p1Recovery === true);
// Iteracja i tak urywa sie na skipie stockow, wiec stock w products zostaje 0.
$stockWProductsPo1 = 0;

// --- PRZEBIEG 2 ---
$p2Recovery = czyRecovery('present', 'present');
sprawdz('A5.2 przebieg 2 NIE jest juz recovery', $p2Recovery === false);

$stockWyliczonyW2 = 12;
$p2StockRozniSie = ($stockWProductsPo1 !== $stockWyliczonyW2);
sprawdz('A5.3 wyliczony stock rozni sie od zapisanego (0 vs 12)', $p2StockRozniSie === true);

// Dowod regresji: BEZ nowego warunku builder zrobilby SKIP i stock zostalby 0 na stale.
sprawdz('A5.4 bez warunku o stocku bylby SKIP (dowod blockera)', czySkipUnchanged('refresh', true, $p2Recovery, false) === true);

// Z warunkiem: bramka przepuszcza iteracje do UPSERT-u.
sprawdz('A5.5 z warunkiem o stocku NIE MA SKIP mimo rownego hasha', czySkipUnchanged('refresh', true, $p2Recovery, $p2StockRozniSie) === false);
sprawdz('A5.6 po zapisie 12 kolejny przebieg wraca do SKIP', czySkipUnchanged('refresh', true, false, (12 !== 12)) === true);

// Warunek jest waski: przy zgodnym stocku i rownym hashu SKIP dziala normalnie.
sprawdz('A5.7 zgodny stock nie wymusza rebuildu', czySkipUnchanged('refresh', true, false, false) === true);
// products.stock = NULL traktujemy jako roznice — wiersz jest nieokreslony, wiec UPSERT.
sprawdz('A5.8 stock NULL w products wymusza rebuild', czySkipUnchanged('refresh', true, false, (null !== 0)) === false);
// Ta sama pulapka dla produktu wygaszanego: status juz missing, ale stock jeszcze niezerowy.
sprawdz('A5.9 status missing przy stocku 7 w products wymusza rebuild', czySkipUnchanged('refresh', true, false, (7 !== 0)) === false);

echo "\n=== B. NIEZMIENNIKI cron/shoper_build_products.php ===\n";

$builder = (string) file_get_contents($sciezkaBuildera);
sprawdz('plik buildera odczytany', $builder !== '');

/** Pozycja pierwszego wystąpienia; -1 gdy brak. */
function poz(string $haystack, string $needle): int
{
    $p = strpos($haystack, $needle);
    return $p === false ? -1 : $p;
}

// KOTWICE CELOWO WSKAZUJA WYKONYWALNE LINIE, NIE KOMENTARZE. Pierwsza wersja
// tego testu kotwiczyla bramke hasha na samym '(unchanged)' i trafiala we
// wlasny komentarz przy $stmtStatus, ktory stoi WYZEJ — test dawal falszywy FAIL.
$pZapisStatusu = poz($builder, '$stmtStatus->execute(');
$pBramkaStockow = poz($builder, 'SKIP_INCOMPLETE_STOCKS product_id=');
$pBramkaHasha = poz($builder, 'echo "SKIP $shoperProductId (unchanged)');
$pUpsert = poz($builder, '$stmtUpsert->execute(');
$pDerywacjaStocku = poz($builder, "if (\$availabilityStatus === 'missing') {");
$pFiltrZdjec = poz($builder, '$staleImageGfxIds[] =');

sprawdz('zapis statusu istnieje', $pZapisStatusu > 0);
sprawdz('bramka SKIP_INCOMPLETE_STOCKS istnieje', $pBramkaStockow > 0);
sprawdz('bramka SKIP (unchanged) istnieje', $pBramkaHasha > 0);
sprawdz('UPSERT istnieje', $pUpsert > 0);

// Sedno PATCH 3. Każda z tych trzech nierówności, gdy przestanie być prawdziwa,
// zamienia patch w cichy no-op dla produktów 6544 / 6672 / 6675.
sprawdz('zapis statusu PRZED bramka stockow', $pZapisStatusu > 0 && $pZapisStatusu < $pBramkaStockow);
sprawdz('zapis statusu PRZED bramka hasha', $pZapisStatusu > 0 && $pZapisStatusu < $pBramkaHasha);
sprawdz('zapis statusu PRZED UPSERT-em', $pZapisStatusu > 0 && $pZapisStatusu < $pUpsert);
sprawdz('derywacja stocku PRZED UPSERT-em', $pDerywacjaStocku > 0 && $pDerywacjaStocku < $pUpsert);

// --- B2. Kształt zapytania statusu ---
// EMULATE_PREPARES => false zabrania powtórzonego nazwanego parametru. Sklejenie
// :st1..:st4 w jedno :st daje Invalid parameter number na pierwszym produkcie,
// a plik ma jeden try/catch na cały przebieg — wywróciłoby to CAŁY build.
// Sprawdzamy WYLACZNIE tresc SQL-a, nie caly plik. Poprzednia wersja testu
// liczyla wystapienia w calym pliku i trafiala w prose komentarza (":st konczy sie",
// ":st1..:st4 ZAMIAST CZTERECH RAZY :st:"), dajac falszywy FAIL.
$sqlStatusu = '';
if (preg_match('/\$stmtStatus\s*=\s*\$pdo->prepare\("(.*?)"\);/s', $builder, $m)) {
    $sqlStatusu = $m[1];
}
sprawdz('udalo sie wyodrebnic SQL statementu statusu', $sqlStatusu !== '');

foreach (['st1', 'st2', 'st3', 'st4'] as $ph) {
    sprawdz("SQL statusu uzywa :{$ph} dokladnie raz", substr_count($sqlStatusu, ':' . $ph) === 1);
}
// EMULATE_PREPARES => false: natywne prepare MySQL NIE POZWALA powtorzyc
// nazwanego parametru. Ten test pilnuje, zeby nikt nie "uproscil" :st1..:st4 do :st.
$golySt = preg_match_all('/:st(?![0-9])/', $sqlStatusu);
sprawdz('SQL statusu nie ma golego :st', $golySt === 0, "znaleziono {$golySt}");
sprawdz('SQL statusu ma dokladnie 5 placeholderow', preg_match_all('/:[a-z0-9_]+/i', $sqlStatusu) === 5);

sprawdz('statement statusu ma warunek na zmiane statusu', str_contains($builder, 'availability_status <> :st3'));
sprawdz('statement statusu ma warunek na stock przy missing', str_contains($builder, ":st4 = 'missing' AND stock <> 0"));
sprawdz('statement statusu zeruje stock tylko dla missing', str_contains($builder, "stock = IF(:st2 = 'missing', 0, stock)"));
sprawdz('statement statusu to UPDATE, nie INSERT', str_contains($builder, 'UPDATE products') && !str_contains($builder, 'INSERT INTO products (shoper_product_id, sku, name, price_gross, purchase_price_net, allegro_price_gross, stock, raw_json, updated_at'));

// --- B3. UPSERT zna availability_status (nowe produkty) ---
sprawdz('UPSERT ma availability_status w liscie kolumn', str_contains($builder, 'raw_json, availability_status, updated_at, created_at'));
sprawdz('UPSERT ma :availability_status w VALUES', str_contains($builder, ':raw_json, :availability_status, NOW(), NOW()'));
sprawdz('UPSERT ma availability_status w ON DUPLICATE KEY', str_contains($builder, 'availability_status = VALUES(availability_status)'));
sprawdz('UPSERT binduje :availability_status', str_contains($builder, "':availability_status' => \$availabilityStatus"));

// --- B4. source_state NIE wchodzi do source_hash ---
// Decyzja z kontraktu: dodanie go unieważniłoby cache całego katalogu, żeby
// rozwiązać problem, który zapis przed bramką rozwiązuje bez kosztu.
$linieHasha = [];
foreach (explode("\n", $builder) as $linia) {
    if (str_contains($linia, '$sourceHash = sha1(')) {
        $linieHasha[] = $linia;
    }
}
sprawdz('istnieje dokladnie jedna linia liczaca sourceHash', count($linieHasha) === 1);
sprawdz('source_state NIE wchodzi do source_hash', count($linieHasha) === 1 && !str_contains($linieHasha[0], 'source_state') && !str_contains($linieHasha[0], 'availabilityStatus'));

// --- B5. SELECT petli czyta source_state ---
sprawdz('SELECT petli czyta source_state', str_contains($builder, 'SELECT product_id, data_json, data_hash, fetched_at, source_state'));

// --- B6. Licznik statusow jest ODDZIELNY od licznika upsertow ---
// $totalUpserts steruje zapisem last_id. Doliczanie do niego zapisow statusu
// przestawiloby postep trybu 'build'.
// --- B7. BLOCKER 1 w kodzie: bramka hasha zna recovery ---
// Sprawdzamy CZLON warunku, nie cala linie: pelny warunek bramki rosnie
// (recovery + roznica stocku), a ta asercja ma pilnowac wylacznie obecnosci recovery.
sprawdz('bramka hasha uwzglednia recovery', str_contains($builder, "'refresh' && !\$recoveryZMissing"));
sprawdz('flaga recovery liczona z poprzedniego statusu', str_contains($builder, "\$recoveryZMissing = (\$previousAvailability === 'missing' && \$availabilityStatus === 'present');"));
// Lista kolumn tego SELECT-a jest sprawdzana osobno w B7b — tu tylko jego istnienie.
sprawdz('istnieje odczyt poprzedniego stanu wiersza products', str_contains($builder, '$stmtPrevStatus = $pdo->prepare("SELECT availability_status'));
sprawdz('odczyt poprzedniego statusu PRZED zapisem statusu', poz($builder, '$stmtPrevStatus->execute(') < $pZapisStatusu);
sprawdz('sygnal FORCE_REBUILD_AFTER_RECOVERY', str_contains($builder, 'FORCE_REBUILD_AFTER_RECOVERY'));

// --- B7b. Drugi review: niezgodnosc stocku tez omija bramke hasha ---
sprawdz('bramka hasha uwzglednia roznice stocku', str_contains($builder, "if (\$mode === 'refresh' && !\$recoveryZMissing && !\$stockRozniSie) {"));
sprawdz('flaga roznicy stocku liczona z wyliczonego i zapisanego', str_contains($builder, '$stockRozniSie = ($wierszProductsIstnieje && $previousStock !== $stockQuantity);'));
sprawdz('odczyt poprzedniego stocku z products', str_contains($builder, 'SELECT availability_status, stock FROM products'));
sprawdz('sygnal FORCE_REBUILD_STOCK_MISMATCH', str_contains($builder, 'FORCE_REBUILD_STOCK_MISMATCH'));
sprawdz('flaga stocku liczona PO derywacji stocku', poz($builder, '$stockRozniSie = (') > $pDerywacjaStocku);
// Nowy warunek NIE MOZE byc obejsciem przez source_hash ani nowa kolumna.
sprawdz('nie dodano nowej kolumny/statusu trwalego', !str_contains($builder, 'stock_rebuild_needed') && !str_contains($builder, "'stale'"));

// --- B7c. Komentarz przy stmtStatus nie klamie juz o rowCount ---
sprawdz('komentarz nie twierdzi, ze rowCount = liczba przejsc', !str_contains($builder, 'rowCount() jest rowny liczbie FAKTYCZNYCH przejsc stanu'));
sprawdz('komentarz ostrzega przed uproszczeniem do rowCount', str_contains($builder, 'rowCount() TEGO statementu NIE JEST liczba przejsc availability_status'));
// Zakres obejscia ma pozostac WASKI: tylko missing -> present, tylko bramka hasha.
sprawdz('recovery nie rozszerza sie na suspect', !str_contains($builder, "=== 'suspect' && \$availabilityStatus === 'present'"));

// --- B8. BLOCKER 2 w kodzie: licznik z poprzedniej wartosci, nie z rowCount ---
sprawdz('licznik NIE jest slepym rowCount', !str_contains($builder, '$totalStatusWrites += $statusChanged') && !str_contains($builder, '$totalStatusWrites += $statusRowCount'));
sprawdz('licznik wyprowadzony z poprzedniej wartosci statusu', str_contains($builder, '$statusZmieniony = ($previousAvailability !== null'));
sprawdz('licznik wymaga potwierdzonego trafienia UPDATE', str_contains($builder, '&& $statusRowCount > 0);'));
sprawdz('wynik execute() statusu jest sprawdzany jawnie', str_contains($builder, 'if ($statusOk === false) {'));
sprawdz('zerowanie stocku bez zmiany statusu ma osobny sygnal', str_contains($builder, 'AVAILABILITY_STOCK_FORCED'));
// Regex, nie str_contains: literal z zaszytym "\n" i wcieciem jest wrazliwy
// na koncowki linii (CRLF vs LF) i na zmiane wciecia — dawalby falszywy FAIL.
sprawdz('inkrementacja licznika strzezona przez $statusZmieniony', preg_match('/if \(\$statusZmieniony\) \{\s*\$totalStatusWrites\+\+;/', $builder) === 1);

sprawdz('istnieje osobny licznik $totalStatusWrites', str_contains($builder, '$totalStatusWrites = 0;'));
sprawdz('licznik statusow nie inkrementuje $totalUpserts', !str_contains($builder, '$totalUpserts += $statusChanged') && !str_contains($builder, '$totalUpserts++;' . "\n" . '            echo "AVAILABILITY_SET'));
sprawdz('licznik statusow jest raportowany', str_contains($builder, 'TOTAL_STATUS_WRITES:') && str_contains($builder, "'total_status_writes' => \$totalStatusWrites"));

echo "\n=== C. REGRESJA — czego PATCH 3 NIE MOZE RUSZYC ===\n";

// --- C1. Allowlista stockow (test regresji 5116) ---
sprawdz('allowlista $.stock.stock_id nadal obecna', str_contains($builder, "\$productData['stock']['stock_id']"));
sprawdz('allowlista $.options[] nadal obecna', str_contains($builder, "\$productData['options']"));
sprawdz('SKIP_INCOMPLETE_STOCKS nadal fail-closed', str_contains($builder, "if (\$stockAllowlistError !== null) {"));
sprawdz('missing_stock_rows nadal przerywa tryb build', str_contains($builder, "if (\$mode === 'build' && !\$skipMoznaKontynuowac) {"));
sprawdz('stale_stock_rows nadal NIE przerywa', str_contains($builder, '$skipMoznaKontynuowac = true;'));

// --- C2. Filtr martwych zdjec (D) ---
sprawdz('filtr zdjec D nadal obecny', $pFiltrZdjec > 0);
sprawdz('filtr zdjec reaguje tylko na missing', str_contains($builder, "if ((string) \$imgRow['source_state'] === 'missing') {"));
sprawdz('log STALE_IMAGES_FILTERED nadal obecny', str_contains($builder, 'STALE_IMAGES_FILTERED'));
sprawdz('log NO_IMAGES_AFTER_FILTER nadal obecny', str_contains($builder, 'NO_IMAGES_AFTER_FILTER'));
sprawdz('SELECT zdjec nadal czyta source_state', str_contains($builder, 'name, data_json, source_state'));

// --- C3. Pricing nietkniety ---
sprawdz('formula purchase_price_net nietknieta', str_contains($builder, "number_format(min(\$variantNetPrices) * 0.90, 2, '.', '')"));
sprawdz('fallback ceny z priceGross nietkniety', str_contains($builder, "number_format(((( float ) \$priceGross) / 1.23) * 0.90, 2, '.', '')") || str_contains($builder, "number_format(((\$priceGross === null) ? 0 : ((float) \$priceGross)) / 1.23 * 0.90, 2, '.', '')") || str_contains($builder, "(((float) \$priceGross) / 1.23) * 0.90"));
sprawdz('formula allegro_price_gross nietknieta', str_contains($builder, '$marginMultiplier * $vatMultiplier * $commissionMultiplier'));
sprawdz('derywacja stocku z flag active nietknieta', str_contains($builder, "if (\$productIsActive === '1' && \$stockIsActive === '1') {"));

echo "\n=== D. cron/shoper_reconcile_orphan_products.php ===\n";

$sierot = (string) file_get_contents($sciezkaSierot);
sprawdz('plik sierot odczytany', $sierot !== '');

// --- D1. Kontrakt wlasnosci B3 ---
sprawdz('predykat wlasnosci: LEFT JOIN + IS NULL', str_contains($sierot, 'LEFT JOIN src_shoper_products r ON r.product_id = p.shoper_product_id') && str_contains($sierot, 'WHERE r.product_id IS NULL'));
sprawdz('zapis powtarza kontrakt wlasnosci przez NOT EXISTS', str_contains($sierot, 'AND NOT EXISTS ('));
sprawdz('petla napedzana z products, nie z RAW', str_contains($sierot, 'FROM products p'));

// --- D2. Akcja: tylko status i stock (G4=C1) ---
sprawdz('ustawia availability_status = missing', str_contains($sierot, "p.availability_status = 'missing'"));
sprawdz('zeruje stock', str_contains($sierot, 'p.stock = 0'));
foreach (['purchase_price_net', 'allegro_price_gross', 'price_gross', 'raw_json', 'sku'] as $kolumna) {
    sprawdz("UPDATE NIE ustawia {$kolumna}", !str_contains($sierot, "p.{$kolumna} ="));
}

// --- D3. Idempotencja i fail-closed ---
sprawdz('warunek idempotencji w WHERE', str_contains($sierot, "AND (p.availability_status <> 'missing' OR p.stock <> 0)"));
sprawdz('kontrola licznikow przed commitem', str_contains($sierot, '$zmienione !== count($doZmiany)'));
sprawdz('rollBack strzezony przez inTransaction()', str_contains($sierot, 'if ($pdo->inTransaction()) {'));
sprawdz('hardening CronLock: try/catch wokol release()', str_contains($sierot, '$lock->release();') && str_contains($sierot, 'catch (Throwable $ignorowany)'));
sprawdz('hardening CronLock: unset($e)', str_contains($sierot, 'unset($e);'));
sprawdz('hardening CronLock: jawne $lock = null', str_contains($sierot, '$lock = null;'));
sprawdz('bramka CLI', str_contains($sierot, "if (PHP_SAPI !== 'cli') {"));
sprawdz('dry-run domyslny, --apply jawny', str_contains($sierot, '$applyMode = false;') && str_contains($sierot, "if (\$arg === '--apply') {"));
sprawdz('Logger nieladowany w dry-run', strpos($sierot, "require __DIR__ . '/../lib/Logger.php';") > strpos($sierot, 'if (!$applyMode) {'));

// --- D4. Polityka limitu: NIEZATWIERDZONA, apply zablokowany ---
// Polityka zatwierdzona przez operatora 2026-08-20: SAFETY_LIMIT = 1.
sprawdz('SAFETY_LIMIT ma zatwierdzona wartosc 1', str_contains($sierot, 'const SAFETY_LIMIT = 1;'));
sprawdz('bramka kodu 8 usunieta wraz z zatwierdzeniem', !str_contains($sierot, 'return 8;'));
sprawdz('brak martwej galezi SAFETY_LIMIT === null', !str_contains($sierot, 'SAFETY_LIMIT === null'));
sprawdz('NIE przeniesiono D5=20 bezrefleksyjnie', !str_contains($sierot, 'const SAFETY_LIMIT = 20;'));
sprawdz('przekroczenie limitu konczy sie kodem 5', str_contains($sierot, 'if ($liczbaWierszyDoZmiany > SAFETY_LIMIT) {') && str_contains($sierot, 'return 5;'));
// Cleanup po trzecim review: limit ogranicza WIERSZE DO ZAPISU, a nie przejscia
// statusu — wiersz juz 'missing' z niezerowym stockiem tez sie kwalifikuje.
// Nazewnictwo i raport maja to mowic wprost, zeby nikt nie czytal tego jak licznika
// przejsc (to jest osobna wielkosc, $totalStatusWrites w builderze).
sprawdz('limit nazwany jako wiersze do zapisu, nie przejscia', str_contains($sierot, 'limit liczby WIERSZY WYMAGAJĄCYCH ZAPISU'));
sprawdz('raport mowi "wierszy wymagajacych zapisu"', str_contains($sierot, 'wierszy wymagajacych zapisu'));
sprawdz('brak starej nazwy $liczbaZmian', !str_contains($sierot, '$liczbaZmian'));
sprawdz('raport nie nazywa limitu przejsciami stanu', !str_contains($sierot, 'liczba przejsc stanu'));
sprawdz('STOP mowi o wierszach do zapisu', str_contains($sierot, 'wierszy do zapisu przekracza limit'));
sprawdz('docblock tlumaczy dwa warunki kwalifikacji', str_contains($sierot, 'ALBO** gdy `stock` jest niezerowy'));
sprawdz('STOP na limicie nie wykonuje zapisu', str_contains($sierot, 'Zaden zapis nie zostal wykonany. Wymagana analiza czlowieka.'));
sprawdz('raport pokazuje limit obok liczby przejsc', str_contains($sierot, '(limit: " . SAFETY_LIMIT . ")'));

// Wartosc czytamy Z PLIKU, zeby test nie trzymal wlasnej kopii, ktora mogla
// by sie rozjechac z kodem po zmianie polityki.
$limitZPliku = null;
if (preg_match('/const SAFETY_LIMIT = (\d+);/', $sierot, $mLimit)) {
    $limitZPliku = (int) $mLimit[1];
}
sprawdz('udalo sie odczytac SAFETY_LIMIT z pliku', $limitZPliku !== null);
// Populacja sierot zmierzona 2026-08-19 wynosi 1, wiec limit przepuszcza
// dzisiejszy przypadek, a kazda nadwyzka zatrzymuje skrypt.
sprawdz('limit przepuszcza 1 wiersz do zapisu (dzisiejsza populacja)', $limitZPliku !== null && (1 > $limitZPliku) === false);
sprawdz('limit zatrzymuje 2 wiersze do zapisu', $limitZPliku !== null && (2 > $limitZPliku) === true);

echo "\n";
echo "==================================================\n";
echo "ZALICZONE: {$zaliczone}\n";
echo "BLEDY:     " . count($bledy) . "\n";
foreach ($bledy as $b) {
    echo "  - {$b}\n";
}
echo "==================================================\n";

exit($bledy === [] ? 0 : 1);
