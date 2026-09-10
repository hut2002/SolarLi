<?php
declare(strict_types=1);
/**
 * backfill_allegro_category.php — jednorazowe wypelnienie products.allegro_category_id
 * z mapy DEFAULT product_category_map_shoper_alg dla produktow, ktore maja NULL.
 *
 * Uruchomienie:
 *   php83 scripts/manual/backfill_allegro_category.php            # DRY-RUN, ZERO zapisu
 *   php83 scripts/manual/backfill_allegro_category.php --apply    # zapis — bramka 8 (CLAUDE.md)
 *
 * MODEL (decyzja operatora 2026-09-10):
 *   - product_category_map_shoper_alg = DEFAULT per GLOWNA kategoria Shoper ($.category_id)
 *   - istniejace products.allegro_category_id = OVERRIDE, ma pierwszenstwo i NIGDY
 *     nie jest nadpisywane (WHERE allegro_category_id IS NULL)
 *   - OVERRIDES ponizej = jawne wyjatki per produkt zatwierdzone przez operatora;
 *     stosowane PRZED mapa i rowniez tylko przy NULL
 *   - produkt bez mapowania zostaje NULL i jest wypisany do decyzji operatora
 *
 * Dlaczego nie builder: cron/shoper_build_products.php w trybie refresh pomija
 * produkty bez zmian w zrodle (SKIP unchanged po source_hash), wiec wiersz dopisany
 * do mapy nigdy nie dotarlby do istniejacych produktow bez pelnego rebuildu.
 *
 * NIE rusza: updated_at (znaczy "zmiana ze zrodla"), cen, stocku, raw_json.
 * NIE laduje lib/Logger.php (INSERT do sys_logs zlamalby DRY-RUN).
 * W trybie --apply bierze ten sam GET_LOCK co builder ('shoper_build_products'),
 * zeby nie pisac do products rownolegle z buildem.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

/**
 * Jawne wyjatki per produkt: shoper_product_id => allegro_category_id.
 * 6946 = AKUMULATOR LITOWY LiFePO4 IDEALAKKU 12.8V 500Ah (Shoper 137, agregaty)
 *        -> kategoria Allegro 19167 (decyzja operatora 2026-09-10).
 */
const BACKFILL_OVERRIDES = [
    6946 => '19167',
];

/**
 * Czysta logika wyboru kategorii — testowana w tests/category_map_test.php.
 * Zwraca kategorie do zapisania albo null (= zostaw NULL).
 */
function wybierzKategorieAllegro(?string $existing, int $shoperProductId, int $shoperCategoryId, array $overrides, array $map): ?string
{
    if ($existing !== null && $existing !== '') {
        return null; // override w products ma pierwszenstwo — nic nie zmieniamy
    }
    if (isset($overrides[$shoperProductId])) {
        return (string) $overrides[$shoperProductId];
    }
    if (isset($map[$shoperCategoryId])) {
        return (string) $map[$shoperCategoryId];
    }
    return null;
}

/**
 * Bezpieczny opis wyjatku do stdout/logu — testowany w tests/category_map_test.php.
 *
 * CELOWO bez getMessage() i bez trace: PDOException z lib/Db.php niesie DSN, uzytkownika
 * i host bazy (np. "Access denied for user 'x'@'host'"), a trace uncaught wyjatku
 * drukuje argumenty PDO::__construct, w tym prefiks hasla. Ta sama klasa defektu zostala
 * usunieta z buildera w 6586edc. Zostaje klasa wyjatku, nazwa pliku (bez sciezki) i linia.
 */
function bezpiecznyOpisWyjatku(Throwable $e): string
{
    return get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine();
}

// Plik dolaczony przez test: udostepnij funkcje i stale, nie uruchamiaj logiki.
if (defined('BACKFILL_ALLEGRO_CATEGORY_NO_MAIN')) {
    return;
}

$applyMode = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--apply') {
        $applyMode = true;
    } elseif ($arg === '--help' || $arg === '-h') {
        echo "Uzycie: php scripts/manual/backfill_allegro_category.php [--apply]\n";
        echo "  (bez flagi)  dry-run, ZERO zapisu do bazy\n";
        echo "  --apply      zapis allegro_category_id WYLACZNIE tam, gdzie jest NULL\n";
        exit(0);
    } else {
        fwrite(STDERR, "STOP: nieznany argument: {$arg}\n");
        exit(2);
    }
}

$mode = $applyMode ? 'APPLY' : 'DRY-RUN';
echo "=== backfill_allegro_category | " . date('Y-m-d H:i:s') . " | tryb: {$mode} ===\n";

// scripts/manual/ lezy dwa poziomy pod rootem aplikacji (docs/06 poz. 13).
$config = require __DIR__ . '/../../config.php';
require __DIR__ . '/../../lib/Db.php';
require __DIR__ . '/../../lib/CronLock.php';

// Polaczenie z baza w OSOBNYM try/catch: uncaught PDOException drukowalby DSN,
// uzytkownika, host i argumenty PDO::__construct (prefiks hasla) na stdout.
try {
    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
} catch (Throwable $e) {
    echo "ERROR: polaczenie z baza nie powiodlo sie (" . bezpiecznyOpisWyjatku($e) . ")\n";
    exit(1);
}
echo "baza: " . (string) ($config['db']['name'] ?? '(nieznana)') . "\n";

$lock = null;
$exitCode = 0;

try {
    // 0. W trybie --apply lock buildera bierzemy PRZED policzeniem planu, zeby
    //    builder nie wypelnil czesci wierszy miedzy SELECT-em a UPDATE-em
    //    (rozjazd rowCount przewrocilby caly przebieg rollbackiem).
    if ($applyMode) {
        $lock = new CronLock($pdo);
        if (!$lock->acquire('shoper_build_products', 0)) {
            echo "STOP: builder trzyma lock 'shoper_build_products' — nie pisze rownolegle z buildem.\n";
            $lock = null;
            exit(3);
        }
        echo "lock 'shoper_build_products': OK\n";
    }

    // 1. Mapa DEFAULT
    $map = [];
    $rows = $pdo->query("
        SELECT shoper_category_id, allegro_category_id
        FROM product_category_map_shoper_alg
        WHERE is_active = 1
          AND allegro_category_id IS NOT NULL
          AND allegro_category_id <> ''
    ")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $row) {
        $map[(int) $row['shoper_category_id']] = (string) $row['allegro_category_id'];
    }
    echo "mapa aktywna: " . count($map) . " wierszy; overrides: " . count(BACKFILL_OVERRIDES) . "\n";

    // 2. Kandydaci: wylacznie NULL
    $stmt = $pdo->query("
        SELECT id, shoper_product_id, allegro_category_id,
               CAST(JSON_UNQUOTE(JSON_EXTRACT(raw_json, '$.category_id')) AS UNSIGNED) AS shoper_category_id
        FROM products
        WHERE allegro_category_id IS NULL
        ORDER BY shoper_product_id
    ");
    $candidates = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $plan = [];        // id => allegro_category_id
    $perTarget = [];   // allegro_category_id => count
    $unmapped = [];    // shoper_category_id => [shoper_product_id, ...]
    $viaOverride = [];

    foreach ($candidates as $c) {
        $shoperProductId = (int) $c['shoper_product_id'];
        $shoperCategoryId = (int) $c['shoper_category_id'];
        $target = wybierzKategorieAllegro($c['allegro_category_id'], $shoperProductId, $shoperCategoryId, BACKFILL_OVERRIDES, $map);
        if ($target === null) {
            $unmapped[$shoperCategoryId][] = $shoperProductId;
            continue;
        }
        $plan[(int) $c['id']] = $target;
        $perTarget[$target] = ($perTarget[$target] ?? 0) + 1;
        if (isset(BACKFILL_OVERRIDES[$shoperProductId])) {
            $viaOverride[] = $shoperProductId;
        }
    }

    echo "produkty z NULL: " . count($candidates) . "\n";
    echo "do wypelnienia:  " . count($plan) . "\n";
    ksort($perTarget);
    foreach ($perTarget as $target => $n) {
        echo "  -> {$target}: {$n}\n";
    }
    if ($viaOverride !== []) {
        echo "  z override per produkt: " . implode(',', $viaOverride) . "\n";
    }
    echo "bez mapowania (zostaja NULL): " . array_sum(array_map('count', $unmapped)) . "\n";
    ksort($unmapped);
    foreach ($unmapped as $shoperCategoryId => $ids) {
        echo "  shoper_category_id={$shoperCategoryId}: " . count($ids) . " szt. (" . implode(',', $ids) . ")\n";
    }

    if (!$applyMode) {
        echo "DRY-RUN ZAKONCZONY. Zaden zapis do bazy nie zostal wykonany.\n";
    } elseif ($plan === []) {
        echo "APPLY: nic do zapisania.\n";
    } else {
        $upd = $pdo->prepare("
            UPDATE products
               SET allegro_category_id = :cat
             WHERE id = :id
               AND allegro_category_id IS NULL
        ");
        $pdo->beginTransaction();
        $written = 0;
        foreach ($plan as $id => $target) {
            $upd->execute([':cat' => $target, ':id' => $id]);
            $written += $upd->rowCount();
        }
        if ($written !== count($plan)) {
            $pdo->rollBack();
            echo "ROLLBACK: zapisano {$written} z " . count($plan) . " — stan zmienil sie w trakcie.\n";
            $exitCode = 4;
        } else {
            $pdo->commit();
            echo "APPLY: zapisano {$written} wierszy.\n";
            $left = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE allegro_category_id IS NULL")->fetchColumn();
            echo "pozostalo NULL: {$left}\n";
        }
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // Bez getMessage(): komunikaty PDO potrafia niesc user@host bazy.
    echo "ERROR: przebieg przerwany (" . bezpiecznyOpisWyjatku($e) . ")\n";
    $exitCode = 1;
} finally {
    if ($lock !== null) {
        $lock->release();
    }
}

exit($exitCode);
