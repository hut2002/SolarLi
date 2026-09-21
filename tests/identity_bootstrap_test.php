<?php
declare(strict_types=1);
/**
 * Testy bootstrapu głowy product_identity (H0 / M2) — SqlIdentityBootstrap.
 *
 * Uruchomienie:  php -d extension=intl tests/identity_bootstrap_test.php
 *                (fingerprint przez adapter wymaga ext/intl)
 *
 * ZERO produkcyjnej bazy / config / sieci. PDO SQLite :memory: z product_identity odwzorowującym
 * więzy §3.3 A3: UNIQUE(supplier_id, source_product_ref), UNIQUE(product_id), CHECK ck_pi_pending
 * (PENDING <=> last_evaluation_id IS NULL). Poziom dowodu: runtime tested (SQLite); MariaDB DDL = S10.
 *
 * Pokrycie: pierwszy bootstrap -> jedna głowa PENDING z wartościami H0; drugi identyczny -> NO-OP
 * (zero duplikatu, stan bez zmian); istniejąca głowa (dowolny status) nie nadpisana; konflikt
 * uq_pi_supplier_ref / uq_pi_product -> fail-closed IdentityInvariantException, zero zapisu;
 * accepted_code nigdy w H0; last_evaluation_id NULL; brak automatycznego OWN_PROVED.
 */

require_once __DIR__ . '/../lib/identity/adapter/JelonekShoperIdentityAdapter.php';
require_once __DIR__ . '/../lib/identity/repo/SqlIdentityBootstrap.php';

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

/** @return string nazwa klasy wyjątku albo '' */
function rzuca(callable $fn): string
{
    try {
        $fn();
    } catch (\Throwable $e) {
        return get_class($e);
    }

    return '';
}

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    echo "FAIL  brak sterownika pdo_sqlite — testu nie da się wykonać\n";
    exit(1);
}
if (!class_exists(\Normalizer::class)) {
    echo "FAIL  brak ext/intl — uruchom: php -d extension=intl tests/identity_bootstrap_test.php\n";
    exit(1);
}

/** product_identity: kolumny + więzy §3.3 A3 istotne dla bootstrapu (SQLite). */
function baza(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('CREATE TABLE ' . SqlIdentityBootstrap::T_IDENTITY . ' (
        id INTEGER PRIMARY KEY, supplier_id TEXT NOT NULL, source_product_ref TEXT NOT NULL, product_id INTEGER NOT NULL,
        revision INTEGER NOT NULL DEFAULT 0, identity_fingerprint TEXT NOT NULL, rules_version TEXT NOT NULL, registry_hash TEXT NOT NULL,
        availability_state TEXT NOT NULL, manufacturer_type TEXT NOT NULL, manufacturer_id INTEGER, identity_class TEXT NOT NULL,
        verification_status TEXT NOT NULL, accepted_code TEXT, accepted_source_type TEXT, accepted_policy_path TEXT,
        accepted_evidence_id INTEGER, accepted_decision_id INTEGER, accepted_at TEXT, component_codes_json TEXT,
        confidence TEXT, reason_code TEXT, suggested_action TEXT, retry_after_signal TEXT,
        last_evaluation_id INTEGER, last_evaluated_at TEXT, freshness_checked_at TEXT,
        projection_status TEXT NOT NULL DEFAULT ' . "'PENDING'" . ', projection_error TEXT, projected_at TEXT,
        created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        UNIQUE (supplier_id, source_product_ref),
        UNIQUE (product_id),
        CHECK ((verification_status = ' . "'PENDING'" . ') = (last_evaluation_id IS NULL)))');

    return $pdo;
}

function liczGlowy(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM ' . SqlIdentityBootstrap::T_IDENTITY)->fetchColumn();
}

function glowa(PDO $pdo, int $id): ?array
{
    $r = $pdo->query('SELECT * FROM ' . SqlIdentityBootstrap::T_IDENTITY . ' WHERE id = ' . $id)->fetch(PDO::FETCH_ASSOC);

    return $r === false ? null : $r;
}

/** Wejście adaptera dla fabrykowanego produktu (raw_json inline). */
function wejscie(int $productId, int $shoperId, string $availability = 'present'): array
{
    $adapter = new JelonekShoperIdentityAdapter();
    $raw = [
        'code' => 'SKU-' . $shoperId, 'ean' => '', 'category_id' => 84, 'producer_name' => 'Trina Solar',
        'translations' => ['pl_PL' => ['name' => 'Panel ' . $shoperId, 'short_description' => 's', 'description' => 'd',
            'permalink' => 'https://www.jelonek.store/pl/p/x/' . $shoperId]],
    ];

    return $adapter->identityInput([
        'id' => $productId, 'shoper_product_id' => $shoperId, 'availability_status' => $availability,
        'raw_json' => json_encode($raw, JSON_UNESCAPED_UNICODE),
    ]);
}

// registry_hash = char(64) sha256 (bootstrap waliduje kształt 64-hex)
$REG = hash('sha256', 'registry-v1');
$REG2 = hash('sha256', 'registry-v2');

echo "== BOOTSTRAP H0 ==\n";

// T4 — pierwszy bootstrap -> jedna głowa PENDING z wartościami H0
$pdo = baza();
$boot = new SqlIdentityBootstrap($pdo);
$r1 = $boot->bootstrapHead(wejscie(15, 6792), $REG, 'cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2', '2026-09-21 10:00:00');
sprawdz('T4: status CREATED, created=true', ($r1['status'] ?? '') === 'CREATED' && ($r1['created'] ?? null) === true);
sprawdz('T4: dokładnie jedna głowa', liczGlowy($pdo) === 1);
$h = glowa($pdo, (int) $r1['identity_id']);
sprawdz('T4: verification_status = PENDING', $h['verification_status'] === 'PENDING');
sprawdz('T4: revision = 0', (int) $h['revision'] === 0);
sprawdz('T4: projection_status = PENDING', $h['projection_status'] === 'PENDING');
sprawdz('T4: manufacturer_type = UNKNOWN, identity_class = UNKNOWN', $h['manufacturer_type'] === 'UNKNOWN' && $h['identity_class'] === 'UNKNOWN');
sprawdz('T4: manufacturer_id = NULL', $h['manufacturer_id'] === null);
sprawdz('T4: supplier_id/source_product_ref/product_id', $h['supplier_id'] === 'jelonek_shoper' && $h['source_product_ref'] === '6792' && (int) $h['product_id'] === 15);
sprawdz('T4: availability_state literal (present)', $h['availability_state'] === 'present');
sprawdz('T4: rules_version zapisane, registry_hash zapisane', $h['rules_version'] === 'cand-v2|dec-v2|brand-v1|pdfnorm-v1|host-v2' && $h['registry_hash'] === $REG);
sprawdz('T4: identity_fingerprint = sha256 (64 hex)', is_string($h['identity_fingerprint']) && strlen($h['identity_fingerprint']) === 64);
sprawdz('T4: created_at = updated_at = przekazany now', $h['created_at'] === '2026-09-21 10:00:00' && $h['updated_at'] === '2026-09-21 10:00:00');
sprawdz('T4: rules_version domyślne = IdentityRulesVersion::current()',
    (function () use ($REG) {
        $p = baza();
        $b = new SqlIdentityBootstrap($p);
        $rr = $b->bootstrapHead(wejscie(15, 6792), $REG, null, '2026-09-21 10:00:00');

        return glowa($p, (int) $rr['identity_id'])['rules_version'] === IdentityRulesVersion::current();
    })());

// T8/T9/T10 — H0 nie tworzy accepted_*, last_evaluation_id NULL, brak OWN_PROVED
sprawdz('T8: accepted_code = NULL (nigdy w H0)', $h['accepted_code'] === null);
sprawdz('T8: accepted_source_type / accepted_at / accepted_decision_id = NULL',
    $h['accepted_source_type'] === null && $h['accepted_at'] === null && $h['accepted_decision_id'] === null);
sprawdz('T9: last_evaluation_id = NULL', $h['last_evaluation_id'] === null);
sprawdz('T10: manufacturer_type != OWN_PROVED (żadnego automatycznego OWN)', $h['manufacturer_type'] !== 'OWN_PROVED');

// T5 — drugi identyczny bootstrap -> NO-OP (zero duplikatu, stan bez zmian)
$przed = glowa($pdo, (int) $r1['identity_id']);
$r2 = $boot->bootstrapHead(wejscie(15, 6792), $REG2, 'inne-rules', '2026-09-21 12:00:00');
sprawdz('T5: status EXISTS, created=false', ($r2['status'] ?? '') === 'EXISTS' && ($r2['created'] ?? null) === false);
sprawdz('T5: to samo identity_id', (int) $r2['identity_id'] === (int) $r1['identity_id']);
sprawdz('T5: nadal jedna głowa (zero duplikatu)', liczGlowy($pdo) === 1);
sprawdz('T5: wiersz BEZ ZMIAN (nie nadpisano rules/registry/updated_at)', glowa($pdo, (int) $r1['identity_id']) == $przed);

// T6 — istniejąca głowa w INNYM statusie nie jest nadpisana
$pdo6 = baza();
$pdo6->exec('INSERT INTO ' . SqlIdentityBootstrap::T_IDENTITY . '
    (supplier_id, source_product_ref, product_id, revision, identity_fingerprint, rules_version, registry_hash,
     availability_state, manufacturer_type, identity_class, verification_status, last_evaluation_id, projection_status, created_at, updated_at)
    VALUES (' . "'jelonek_shoper','777',15,4,'oldfp','oldrules','oldreg','present','EXTERNAL','EXTERNAL_MANUFACTURER_MPN','REVIEW',9,'OK','2026-01-01 00:00:00','2026-01-01 00:00:00')");
$boot6 = new SqlIdentityBootstrap($pdo6);
$przed6 = glowa($pdo6, 1);
$r6 = $boot6->bootstrapHead(wejscie(15, 777), $REG, 'rv', '2026-09-21 10:00:00');
sprawdz('T6: EXISTS dla istniejącej głowy REVIEW', ($r6['status'] ?? '') === 'EXISTS');
sprawdz('T6: głowa NIE nadpisana (nadal REVIEW, revision 4, fp/last_evaluation_id bez zmian)', glowa($pdo6, 1) == $przed6);
sprawdz('T6: nadal jedna głowa', liczGlowy($pdo6) === 1);

// T7a — konflikt uq_pi_supplier_ref: ta sama para -> INNY product_id
$pdo7 = baza();
$boot7 = new SqlIdentityBootstrap($pdo7);
$boot7->bootstrapHead(wejscie(100, 500), $REG, 'rv', '2026-09-21 10:00:00');
$przed7 = glowa($pdo7, 1);
$exc7a = rzuca(fn() => $boot7->bootstrapHead(wejscie(999, 500), $REG, 'rv', '2026-09-21 10:00:00'));
sprawdz('T7a: (supplier,ref)=500 -> inny product_id => IdentityInvariantException', $exc7a === 'IdentityInvariantException');
sprawdz('T7a: zero zapisu (nadal jedna głowa)', liczGlowy($pdo7) === 1);
sprawdz('T7a: oryginał BEZ ZMIAN (pełny wiersz, nie tylko product_id)', glowa($pdo7, 1) == $przed7);

// T7b — konflikt uq_pi_product: ten sam product_id -> INNA para
$exc7b = rzuca(fn() => $boot7->bootstrapHead(wejscie(100, 999), $REG, 'rv', '2026-09-21 10:00:00'));
sprawdz('T7b: product_id=100 -> inna (supplier,ref) => IdentityInvariantException', $exc7b === 'IdentityInvariantException');
sprawdz('T7b: zero zapisu (nadal jedna głowa)', liczGlowy($pdo7) === 1);
sprawdz('T7b: brak wiersza dla ref=999', $pdo7->query('SELECT COUNT(*) FROM ' . SqlIdentityBootstrap::T_IDENTITY . " WHERE source_product_ref='999'")->fetchColumn() === '0' || (int) $pdo7->query('SELECT COUNT(*) FROM ' . SqlIdentityBootstrap::T_IDENTITY . " WHERE source_product_ref='999'")->fetchColumn() === 0);

// Fail-closed: PDO już w transakcji (registry_hash poprawny, żeby dojść do guardu transakcji)
$pdo8 = baza();
$pdo8->beginTransaction();
sprawdz('GUARD: bootstrap gdy PDO w transakcji -> IdentityInvariantException',
    rzuca(fn() => (new SqlIdentityBootstrap($pdo8))->bootstrapHead(wejscie(1, 1), $REG)) === 'IdentityInvariantException');
$pdo8->rollBack();

// Fail-closed: registry_hash zły kształt (puste / za krótkie / nie-hex / za długie) -> IdentityAdapterException, zero zapisu
foreach ([
    'puste' => '',
    'za krótkie' => 'RH',
    'nie-hex 64' => str_repeat('g', 64),
    'za długie 65' => str_repeat('a', 65),
    'wielkie hex' => str_repeat('A', 64),
    '64hex + \n' => str_repeat('a', 64) . "\n",
] as $etykieta => $zlyHash) {
    $p = baza();
    sprawdz("GUARD: registry_hash {$etykieta} -> IdentityAdapterException, zero zapisu",
        rzuca(fn() => (new SqlIdentityBootstrap($p))->bootstrapHead(wejscie(1, 1), $zlyHash)) === 'IdentityAdapterException' && liczGlowy($p) === 0);
}

// Fail-closed na błędzie SAMEGO INSERT-u (ścieżka catch + rollback): CHECK których guardy nie sprawdzają.
// Konflikt integralności (SQLSTATE 23000) klasyfikowany jak konflikt UNIQUE -> IdentityInvariantException.
$pdoC = baza();
$pdoC->exec('DROP TABLE ' . SqlIdentityBootstrap::T_IDENTITY);
$pdoC->exec('CREATE TABLE ' . SqlIdentityBootstrap::T_IDENTITY . ' (
    id INTEGER PRIMARY KEY, supplier_id TEXT NOT NULL, source_product_ref TEXT NOT NULL, product_id INTEGER NOT NULL,
    revision INTEGER NOT NULL, identity_fingerprint TEXT NOT NULL, rules_version TEXT NOT NULL, registry_hash TEXT NOT NULL,
    availability_state TEXT NOT NULL, manufacturer_type TEXT NOT NULL, identity_class TEXT NOT NULL,
    verification_status TEXT NOT NULL, last_evaluation_id INTEGER, projection_status TEXT NOT NULL,
    created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
    UNIQUE (supplier_id, source_product_ref), UNIQUE (product_id),
    CHECK (availability_state <> ' . "'BADAVAIL'" . '))');
$bootC = new SqlIdentityBootstrap($pdoC);
$excC = rzuca(fn() => $bootC->bootstrapHead(wejscie(1, 1, 'BADAVAIL'), $REG, 'rv', '2026-09-21 10:00:00'));
sprawdz('INSERT-FAIL: naruszenie CHECK przy INSERT -> IdentityInvariantException (SQLSTATE 23000)', $excC === 'IdentityInvariantException');
sprawdz('INSERT-FAIL: rollback -> zero wierszy', liczGlowy($pdoC) === 0);
sprawdz('INSERT-FAIL: transakcja zamknięta po wyjątku', $pdoC->inTransaction() === false);

echo "\n== WYNIK ==\n";
echo "PASS: {$zaliczone}\n";
if ($bledy !== []) {
    echo 'FAIL: ' . count($bledy) . "\n";
    foreach ($bledy as $b) {
        echo "  - {$b}\n";
    }
    exit(1);
}
echo "OK\n";
