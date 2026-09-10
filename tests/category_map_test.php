<?php
declare(strict_types=1);
/**
 * Test mapowania kategorii Shoper -> Allegro (DEFAULT z mapy, OVERRIDE w products).
 *
 * Uruchomienie:  php tests/category_map_test.php
 *
 * ZERO dostępu do bazy, ZERO config.php, ZERO sieci. Dwie części:
 *
 *   A. LOGIKA CZYSTA — wybierzKategorieAllegro() ze skryptu backfillu:
 *      istniejąca wartość ma pierwszeństwo, override per produkt przed mapą,
 *      brak mapowania = null (nigdy zgadywana kategoria).
 *
 *   B. NIEZMIENNIKI PLIKÓW — kształt upsertu w cron/shoper_build_products.php
 *      (kolumna w INSERT, COALESCE w ON DUPLICATE KEY, kategoria poza source_hash,
 *      mapa czytana tylko dla is_active = 1) oraz kształt skryptu backfillu
 *      (UPDATE wyłącznie pod --apply i wyłącznie przy NULL, bez updated_at,
 *      bez Loggera, poprawna ścieżka do config.php z scripts/manual/).
 */

$sciezkaBuildera = __DIR__ . '/../cron/shoper_build_products.php';
$sciezkaBackfillu = __DIR__ . '/../scripts/manual/backfill_allegro_category.php';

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

// ---------------------------------------------------------------------------
// A. LOGIKA CZYSTA
// ---------------------------------------------------------------------------
echo "A. wybierzKategorieAllegro()\n";

define('BACKFILL_ALLEGRO_CATEGORY_NO_MAIN', true);
require $sciezkaBackfillu;

$map = [130 => '322024', 92 => '46107', 61 => '121600'];
$overrides = [6946 => '19167'];

sprawdz('NULL + mapa -> kategoria z mapy',
    wybierzKategorieAllegro(null, 5000, 130, $overrides, $map) === '322024');
sprawdz('pusty string traktowany jak NULL',
    wybierzKategorieAllegro('', 5000, 92, $overrides, $map) === '46107');
sprawdz('istniejaca wartosc = override, nic nie zmieniamy (null)',
    wybierzKategorieAllegro('322024', 5000, 92, $overrides, $map) === null);
sprawdz('istniejaca wartosc chroniona takze przy override per produkt',
    wybierzKategorieAllegro('147642', 6946, 137, $overrides, $map) === null);
sprawdz('override per produkt ma pierwszenstwo przed mapa',
    wybierzKategorieAllegro(null, 6946, 130, $overrides, $map) === '19167');
sprawdz('brak mapowania -> null (nie zgadujemy)',
    wybierzKategorieAllegro(null, 5000, 137, $overrides, $map) === null);
sprawdz('shoper_category_id = 0 -> null',
    wybierzKategorieAllegro(null, 5000, 0, $overrides, $map) === null);
sprawdz('pusta mapa i brak override -> null',
    wybierzKategorieAllegro(null, 5000, 130, [], []) === null);
sprawdz('BACKFILL_OVERRIDES zawiera wylacznie 6946 -> 19167',
    BACKFILL_OVERRIDES === [6946 => '19167'], var_export(BACKFILL_OVERRIDES, true));

// ---------------------------------------------------------------------------
// A1. bezpiecznyOpisWyjatku() — bez sekretow z PDOException (security-review A1)
// ---------------------------------------------------------------------------
echo "A1. bezpiecznyOpisWyjatku()\n";

$wyjatekPdo = new PDOException(
    "SQLSTATE[HY000] [1045] Access denied for user 'tajny_user'@'tajny.host.example' (using password: YES) dsn=mysql:host=tajny.host.example;dbname=tajna_baza"
);
$opis = bezpiecznyOpisWyjatku($wyjatekPdo);
sprawdz('opis zawiera klase wyjatku', str_contains($opis, 'PDOException'), $opis);
sprawdz('opis zawiera nazwe pliku i linie, bez sciezki',
    (bool) preg_match('/ w [A-Za-z0-9_.-]+\.php:\d+$/', $opis) && !str_contains($opis, DIRECTORY_SEPARATOR), $opis);
foreach (['tajny_user', 'tajny.host.example', 'tajna_baza', 'Access denied', 'SQLSTATE', 'dsn=', 'password'] as $sekret) {
    sprawdz("opis NIE zawiera '{$sekret}'", !str_contains($opis, $sekret), $opis);
}
sprawdz('opis nie zawiera trace', !str_contains($opis, '#0') && !str_contains($opis, '__construct'), $opis);

// ---------------------------------------------------------------------------
// B. NIEZMIENNIKI PLIKÓW — builder
// ---------------------------------------------------------------------------
echo "B1. cron/shoper_build_products.php\n";

$builder = (string) file_get_contents($sciezkaBuildera);
sprawdz('plik buildera istnieje i nie jest pusty', $builder !== '');

sprawdz('UPSERT ma allegro_category_id w liscie kolumn INSERT',
    str_contains($builder, 'stock, allegro_category_id, raw_json, availability_status, updated_at, created_at'));
sprawdz('UPSERT ma :allegro_category_id w VALUES',
    str_contains($builder, ':stock, :allegro_category_id, :raw_json, :availability_status, NOW(), NOW())'));
sprawdz('ON DUPLICATE KEY chroni istniejaca wartosc przez COALESCE',
    str_contains($builder, 'allegro_category_id = COALESCE(allegro_category_id, VALUES(allegro_category_id))'));
sprawdz('ON DUPLICATE KEY NIE nadpisuje kategorii wprost',
    !str_contains($builder, 'allegro_category_id = VALUES(allegro_category_id),'));
sprawdz('PATCH 3: kolejnosc raw_json, availability_status, updated_at, created_at zachowana',
    str_contains($builder, 'raw_json, availability_status, updated_at, created_at'));

sprawdz('mapa czytana z product_category_map_shoper_alg',
    str_contains($builder, 'FROM product_category_map_shoper_alg'));
sprawdz('mapa czytana wylacznie dla is_active = 1',
    (bool) preg_match('/FROM product_category_map_shoper_alg\s+WHERE is_active = 1/', $builder));
sprawdz('mapa pomija puste allegro_category_id',
    str_contains($builder, "AND allegro_category_id <> ''"));
sprawdz('klucz mapy = glowna kategoria $.category_id',
    str_contains($builder, "\$productData['category_id'] ?? 0"));
sprawdz('brak mapowania daje komunikat CATEGORY_UNMAPPED, nie blad',
    str_contains($builder, 'CATEGORY_UNMAPPED product_id=') && !str_contains($builder, "->error('shoper_build_products', 'CATEGORY_UNMAPPED'"));
sprawdz('bind :allegro_category_id w execute upsertu',
    str_contains($builder, "':allegro_category_id' => \$allegroCategoryId,"));

$liniaHasha = '';
foreach (explode("\n", $builder) as $linia) {
    if (str_contains($linia, '$sourceHash = sha1(')) {
        $liniaHasha = $linia;
        break;
    }
}
sprawdz('source_hash istnieje', $liniaHasha !== '');
sprawdz('kategoria NIE wchodzi do source_hash',
    $liniaHasha !== '' && !str_contains($liniaHasha, 'ategory'), $liniaHasha);

$pozMapa = strpos($builder, 'FROM product_category_map_shoper_alg');
$pozPetla = strpos($builder, 'foreach ($rawProducts as $rawProduct)');
if ($pozPetla === false) {
    $pozPetla = strpos($builder, '$dataJson = $rawProduct[');
}
sprawdz('mapa ladowana raz, przed petla produktow',
    $pozMapa !== false && $pozPetla !== false && $pozMapa < $pozPetla);

sprawdz('brak mapowania daje null, nie pusty string (COALESCE("") zablokowalby backfill na zawsze)',
    str_contains($builder, '$allegroCategoryId = $categoryMap[$shoperCategoryId] ?? null;'));
sprawdz('brak mapowania NIE przerywa builda (bez continue/return w bloku CATEGORY_UNMAPPED)',
    (bool) preg_match('/if \(\$allegroCategoryId === null\) \{\s*echo "CATEGORY_UNMAPPED[\s\S]*?\n\s*\}/', $builder, $blokUnmapped)
    && !preg_match('/\b(continue|return|exit)\b/', $blokUnmapped[0]));

$pozWybor = strpos($builder, '$allegroCategoryId = $categoryMap[');
$pozSkip = strpos($builder, 'echo "SKIP $shoperProductId (unchanged)\n";');
$pozExec = strpos($builder, '$stmtUpsert->execute([');
sprawdz('wybor kategorii stoi po bramce SKIP (unchanged) i przed execute upsertu',
    $pozWybor !== false && $pozSkip !== false && $pozExec !== false && $pozSkip < $pozWybor && $pozWybor < $pozExec);

// ---------------------------------------------------------------------------
// B. NIEZMIENNIKI PLIKÓW — backfill
// ---------------------------------------------------------------------------
echo "B2. scripts/manual/backfill_allegro_category.php\n";

$backfill = (string) file_get_contents($sciezkaBackfillu);

// Kod bez komentarzy — niezmienniki SQL badamy na kodzie, nie na opisie w nagłówku.
$backfillKod = (string) preg_replace('#/\*.*?\*/#s', '', $backfill);
$backfillKod = (string) preg_replace('#^\s*//.*$#m', '', $backfillKod);

sprawdz('bramka CLI (PHP_SAPI)', str_contains($backfill, "PHP_SAPI !== 'cli'"));
sprawdz('sciezka do config.php dwa poziomy w gore (docs/06 poz. 13)',
    str_contains($backfillKod, "require __DIR__ . '/../../config.php'") && !str_contains($backfillKod, "require __DIR__ . '/../config.php'"));
sprawdz('NIE laduje lib/Logger.php (DRY-RUN bez zapisu do sys_logs)',
    !preg_match('/require[^;]*Logger\.php/', $backfillKod));

// A1: polaczenie z baza w try/catch, bez wycieku komunikatu/trace wyjatku
sprawdz('A1: new Db(...) i ->pdo() stoja wewnatrz try',
    (bool) preg_match('/try \{\s*\$db = new Db\([^;]*\);\s*\$pdo = \$db->pdo\(\);\s*\} catch \(Throwable \$e\) \{/', $backfillKod));
sprawdz('A1: blad polaczenia konczy sie non-zero exit',
    (bool) preg_match('/\} catch \(Throwable \$e\) \{\s*echo "ERROR: polaczenie z baza[^;]*;\s*exit\(1\);/', $backfillKod));
sprawdz('A1: zaden catch nie wypisuje getMessage()',
    !str_contains($backfillKod, 'getMessage('));
sprawdz('A1: brak getTraceAsString()/getTrace()/getPrevious() w kodzie',
    !preg_match('/getTrace(AsString)?\(|getPrevious\(/', $backfillKod));
sprawdz('A1: oba catch uzywaja bezpiecznyOpisWyjatku()',
    substr_count($backfillKod, 'bezpiecznyOpisWyjatku($e)') === 2 && substr_count($backfillKod, 'catch (Throwable $e)') === 2);
sprawdz('A1: brak set_exception_handler/error_reporting hackow', !preg_match('/set_exception_handler|display_errors/', $backfillKod));
sprawdz('jedyny UPDATE dotyczy products.allegro_category_id',
    substr_count($backfillKod, 'UPDATE products') === 1 && substr_count($backfillKod, 'UPDATE ') === 1);
sprawdz('UPDATE pisze wylacznie przy NULL',
    (bool) preg_match('/UPDATE products\s+SET allegro_category_id = :cat\s+WHERE id = :id\s+AND allegro_category_id IS NULL/', $backfillKod));
sprawdz('UPDATE nie rusza updated_at',
    !preg_match('/SET[^;]*updated_at/i', $backfillKod));
sprawdz('brak INSERT/DELETE/ALTER w kodzie',
    !preg_match('/\b(INSERT|DELETE|ALTER|TRUNCATE|DROP)\b/', $backfillKod));

$pozDryRun = strpos($backfill, 'DRY-RUN ZAKONCZONY');
$pozUpdate = strpos($backfill, 'UPDATE products');
$pozApplyGuard = strpos($backfill, 'if (!$applyMode) {');
sprawdz('UPDATE stoi za bramka --apply',
    $pozDryRun !== false && $pozUpdate !== false && $pozApplyGuard !== false && $pozApplyGuard < $pozUpdate);
sprawdz('--apply przechodzi przez lock buildera',
    str_contains($backfillKod, "acquire('shoper_build_products'"));
$pozLock = strpos($backfillKod, "acquire('shoper_build_products'");
$pozKandydaci = strpos($backfillKod, 'FROM products');
sprawdz('lock buildera brany PRZED policzeniem planu (SELECT kandydatow)',
    $pozLock !== false && $pozKandydaci !== false && $pozLock < $pozKandydaci);
sprawdz('lock warunkowany trybem --apply (DRY-RUN bez GET_LOCK)',
    (bool) preg_match('/if \(\$applyMode\) \{\s*\$lock = new CronLock/', $backfillKod));
sprawdz('zapis w transakcji z rollbackiem przy rozjezdzie liczby wierszy',
    str_contains($backfill, 'beginTransaction()') && str_contains($backfill, 'rollBack()') && str_contains($backfill, '$written !== count($plan)'));
sprawdz('kandydaci wybierani wylacznie WHERE allegro_category_id IS NULL',
    (bool) preg_match('/FROM products\s+WHERE allegro_category_id IS NULL/', $backfill));
sprawdz('mapa czytana wylacznie dla is_active = 1',
    (bool) preg_match('/FROM product_category_map_shoper_alg\s+WHERE is_active = 1/', $backfill));

// ---------------------------------------------------------------------------
echo "\n==================================================\n";
echo "ZALICZONE: {$zaliczone}\n";
echo "BLEDY:     " . count($bledy) . "\n";
foreach ($bledy as $b) {
    echo "  - {$b}\n";
}
echo "==================================================\n";
exit($bledy === [] ? 0 : 1);
