<?php
declare(strict_types=1);

/**
 * Test: shoper_producers_parse_test.php
 *
 * Cel: wersjonowany, bezposredni test trzech czystych funkcji paginacji
 * fetchera producentow Shopera:
 *   - extractListFromResponse()
 *   - extractPagesFromResponse()
 *   - extractCurrentPageFromResponse()
 * zdefiniowanych w cron/shoper_fetch_producers.php.
 *
 * ZERO dostepu do bazy, ZERO config.php, ZERO sieci.
 *
 * Technika: MARKER-EXTRACTION (docs/00 sekcja E). Test wczytuje zrodlo
 * produkcyjne, wycina blok miedzy markerami PRODUCERS-PARSE START/END
 * i wykonuje go przez eval(). Uruchamiany jest wiec PRAWDZIWY kod
 * produkcyjny - nie kopia ani mirror. Dzieki temu test i zrodlo nie maja
 * jak sie rozjechac: skasowanie/uproszczenie oslon (?? 1, > 0 ? : 1,
 * is_array) w zrodle natychmiast wywroci ten test.
 *
 * UWAGA: test WYKONUJE eval() wszystkiego miedzy markerami. Blok ma
 * zawierac WYLACZNIE czyste funkcje bez skutkow ubocznych. Wstawienie
 * tam kiedykolwiek require/zapisu/wywolania spowoduje wykonanie tego
 * przez harness.
 *
 * Powod istnienia: extractPagesFromResponse() steruje granica petli fetchu
 * (for ($page=1; $page<=$totalPages; ...)). Cicha regresja oslony
 * (np. (int)$json['pages'] bez ?? 1/floor) przy odpowiedzi API bez pola
 * pages daje $totalPages=0 -> zero pobranych producentow -> pusta mapa
 * -> builder traci rozwiazywanie producenta/marki bez zadnego bledu.
 *
 * Uruchomienie:
 *   php tests/shoper_producers_parse_test.php
 */

$zaliczone = 0;
$bledy = 0;

function sprawdz(string $nazwa, bool $warunek, string $szczegol = ''): void
{
    global $zaliczone, $bledy;
    if ($warunek) {
        $zaliczone++;
        echo "PASS  {$nazwa}\n";
    } else {
        $bledy++;
        echo "FAIL  {$nazwa}" . ($szczegol !== '' ? "  -> {$szczegol}" : '') . "\n";
    }
}

function stop(string $powod): void
{
    global $zaliczone, $bledy;
    echo "\nSTOP: {$powod}\n";
    echo "ZALICZONE {$zaliczone}   BLEDY {$bledy}\n";
    exit(1);
}

// --- Marker-extraction: wczytaj zrodlo i wytnij blok miedzy markerami ---

$sciezkaZrodla = __DIR__ . '/../cron/shoper_fetch_producers.php';

sprawdz(
    'zrodlo istnieje i jest czytelne',
    is_file($sciezkaZrodla) && is_readable($sciezkaZrodla),
    $sciezkaZrodla
);

$src = (string) @file_get_contents($sciezkaZrodla);
sprawdz('zrodlo niepuste', $src !== '');

$markerStart = '// PRODUCERS-PARSE START';
$markerEnd = '// PRODUCERS-PARSE END';

$posStart = strpos($src, $markerStart);
$posEnd = strpos($src, $markerEnd);

// Rozroznij dokladny powod, zeby komunikat nie klamal (np. brak samego END).
if ($posStart === false && $posEnd === false) {
    sprawdz('oba markery obecne i w poprawnej kolejnosci', false, 'brak obu markerow');
    stop('brak markera START oraz END - nie da sie wykonac prawdziwego kodu');
}
if ($posStart === false) {
    sprawdz('oba markery obecne i w poprawnej kolejnosci', false, 'brak markera START');
    stop('brak markera START - nie da sie wykonac prawdziwego kodu');
}
if ($posEnd === false) {
    sprawdz('oba markery obecne i w poprawnej kolejnosci', false, 'brak markera END');
    stop('brak markera END - nie da sie wykonac prawdziwego kodu');
}
if ($posEnd <= $posStart) {
    sprawdz('oba markery obecne i w poprawnej kolejnosci', false, 'END przed START');
    stop('markery w zlej kolejnosci - nie da sie wykonac prawdziwego kodu');
}
sprawdz('oba markery obecne i w poprawnej kolejnosci', true);

// Wytnij TYLKO tresc miedzy markerami (po linii START, przed linia END).
$odKonca = $posStart + strlen($markerStart);
$blok = substr($src, $odKonca, $posEnd - $odKonca);

// Sanity: blok zawiera trzy definicje funkcji. STOP przy braku ktorejkolwiek,
// zeby nie eval'owac niepelnego bloku i nie konczyc na niejasnym fatalu.
$wymaganeFunkcje = [
    'extractListFromResponse',
    'extractPagesFromResponse',
    'extractCurrentPageFromResponse',
];

$brakWBloku = [];
foreach ($wymaganeFunkcje as $fn) {
    // Dokladna granica nazwy: `function <fn>(` - rename na <fn>X nie przejdzie.
    $obecna = (bool) preg_match('/\bfunction\s+' . preg_quote($fn, '/') . '\s*\(/', $blok);
    sprawdz("blok zawiera {$fn}", $obecna);
    if (!$obecna) {
        $brakWBloku[] = $fn;
    }
}
if ($brakWBloku !== []) {
    stop('blok markera nie zawiera funkcji: ' . implode(', ', $brakWBloku));
}

// Wykonaj PRAWDZIWY kod produkcyjny.
eval($blok);

$brakPoEval = [];
foreach ($wymaganeFunkcje as $fn) {
    $ok = function_exists($fn);
    sprawdz("{$fn} zdefiniowana po eval", $ok);
    if (!$ok) {
        $brakPoEval[] = $fn;
    }
}
if ($brakPoEval !== []) {
    stop('funkcje nie zaladowaly sie z bloku: ' . implode(', ', $brakPoEval));
}

// --- Kontrakt: extractPagesFromResponse (steruje petla fetchu) ---

sprawdz('pages: normalny {pages:3} -> 3', extractPagesFromResponse(['pages' => 3]) === 3);
sprawdz('pages: brak klucza -> 1 (fail-safe petli)', extractPagesFromResponse([]) === 1,
    'wartosc=' . var_export(extractPagesFromResponse([]), true));
sprawdz('pages: 0 -> 1 (floor)', extractPagesFromResponse(['pages' => 0]) === 1);
sprawdz('pages: ujemne -5 -> 1 (floor)', extractPagesFromResponse(['pages' => -5]) === 1);
sprawdz('pages: string "5" -> 5 (cast int)', extractPagesFromResponse(['pages' => '5']) === 5);
sprawdz('pages: float 2.9 -> 2 (cast trunc)', extractPagesFromResponse(['pages' => 2.9]) === 2);
sprawdz('pages: null -> 1', extractPagesFromResponse(['pages' => null]) === 1);

// --- Kontrakt: extractCurrentPageFromResponse ---

sprawdz('page: normalny {page:4} -> 4', extractCurrentPageFromResponse(['page' => 4]) === 4);
sprawdz('page: brak klucza -> 1', extractCurrentPageFromResponse([]) === 1);
sprawdz('page: 0 -> 1 (floor)', extractCurrentPageFromResponse(['page' => 0]) === 1);
sprawdz('page: ujemne -2 -> 1 (floor)', extractCurrentPageFromResponse(['page' => -2]) === 1);
sprawdz('page: string "7" -> 7 (cast int)', extractCurrentPageFromResponse(['page' => '7']) === 7);

// --- Kontrakt: extractListFromResponse ---

$lista = extractListFromResponse(['list' => [['producer_id' => 36, 'name' => 'ABB']]]);
sprawdz('list: normalna lista zwrocona 1:1',
    is_array($lista) && count($lista) === 1 && ($lista[0]['name'] ?? null) === 'ABB');

sprawdz('list: brak klucza -> []', extractListFromResponse([]) === []);
sprawdz('list: non-array (string) -> []', extractListFromResponse(['list' => 'x']) === []);
sprawdz('list: non-array (int) -> []', extractListFromResponse(['list' => 5]) === []);
sprawdz('list: non-array (bool) -> []', extractListFromResponse(['list' => true]) === []);
sprawdz('list: pusta lista -> []', extractListFromResponse(['list' => []]) === []);

$assoc = extractListFromResponse(['list' => ['36' => 'ABB', '37' => 'Deye']]);
sprawdz('list: tablica asocjacyjna zachowana',
    is_array($assoc) && ($assoc['36'] ?? null) === 'ABB' && ($assoc['37'] ?? null) === 'Deye');

// --- Inwariant wiring: produkcyjna petla nadal uzywa tych funkcji ---
// (czyta zrodlo, nie eval - wychwyci odpiecie funkcji od petli fetchu;
//  KOMPLEMENT, nie glowny dowod - glowne asercje sa wyzej na realnym kodzie)

sprawdz('wiring: petla uzywa extractPagesFromResponse($json) do granicy',
    strpos($src, '$totalPages = extractPagesFromResponse($json)') !== false);
sprawdz('wiring: petla uzywa extractListFromResponse($json)',
    strpos($src, 'extractListFromResponse($json)') !== false);
sprawdz('wiring: petla uzywa extractCurrentPageFromResponse($json)',
    strpos($src, 'extractCurrentPageFromResponse($json)') !== false);

// --- Podsumowanie ---

echo "\nZALICZONE {$zaliczone}   BLEDY {$bledy}\n";
exit($bledy === 0 ? 0 : 1);
