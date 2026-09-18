<?php
declare(strict_types=1);
/**
 * Test kontraktowy/statyczny DDL tozsamosci (S2) + weryfikatora identity_schema_check.php.
 *
 * Uruchomienie:  php tests/identity_schema_check_test.php
 *
 * ZERO bazy, ZERO config.php, ZERO sieci (konwencja repo, jak category_map_test.php).
 * Sprawdza SAM TEKST plikow sql/identity/*.sql i skryptu schema_check oraz spojnosc
 * miedzy oczekiwanym kontraktem (identity_schema_expected/_deep) a faktycznym DDL:
 *
 *   1. 001: dokladnie 7 CREATE TABLE o oczekiwanych nazwach; ENGINE=InnoDB,
 *      DEFAULT CHARSET=utf8mb4, ROW_FORMAT=DYNAMIC (po 7); 3 kolumny generowane
 *      PERSISTENT (idem_key, dedup_key, active_key); brak kolumny `dimension` (E-1).
 *   2. Kontrakt vs DDL (OBIE strony): kazda kolumna/obiekt kontraktu wystepuje w
 *      001/002 (EXACT-TOKEN, bez maskowania prefiksem), ORAZ 001 nie ma NADMIAROWEJ
 *      kolumny/CHECK poza kontraktem (odwrotny kierunek — R8).
 *   3. 002: dokladnie 9 FK FAZY B (B1..B9), wszystkie z IF NOT EXISTS.
 *   4. 003: jeden CREATE OR REPLACE VIEW, SQL SECURITY INVOKER, kolumny widoku;
 *      decision_history ma ORDER BY dh.id, brak falszywego komentarza o braku wsparcia.
 *   5. 900: DROP VIEW + 9 ALTER TABLE IF EXISTS ... DROP FK IF EXISTS + 7 DROP TABLE
 *      IF EXISTS; KOLEJNOSC rollbacku (view -> FK B9..B1 -> tabele A7..A1).
 *   6. schema_check.php: READ-ONLY (SHOW przez ->query, brak ->exec, brak
 *      information_schema), strict charset, SHOW COLUMNS dla widoku, guardy.
 *   7. MUTANTY/ADWERSARIALNE (R1..R8): kazdy defekt z review MUSI byc wykryty przez
 *      dokladnie te funkcje, ktorych uzywa weryfikator (masking FK/index, charset
 *      utf8mb3+JSON utf8mb4, usuniety alias/kolumna widoku, accepted_code varchar(8),
 *      VIRTUAL zamiast STORED, ON DELETE CASCADE, brak tokenu CHECK, nadmiar kol/CHECK).
 *
 * Poziom dowodu: statically reviewed (tekst DDL + kontrakt + mutanty na funkcjach
 * weryfikatora). Runtime DDL/constraints/generated/FK-cykle na MariaDB = DEFERRED
 * do przyszlego contract testu (LIVE DDL, E2/G3).
 */

define('IDENTITY_SCHEMA_CHECK_NO_MAIN', true);
require_once __DIR__ . '/../scripts/manual/identity_schema_check.php';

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

$sqlDir = __DIR__ . '/../sql/identity';
$f001 = (string) file_get_contents($sqlDir . '/001_create_tables.sql');
$f002 = (string) file_get_contents($sqlDir . '/002_add_fk.sql');
$f003 = (string) file_get_contents($sqlDir . '/003_view.sql');
$f900 = (string) file_get_contents($sqlDir . '/900_rollback.sql');
$check = (string) file_get_contents(__DIR__ . '/../scripts/manual/identity_schema_check.php');
$tablesAndFk = $f001 . "\n" . $f002;

/** Kolumna zdefiniowana w tekscie .sql: nazwa na poczatku wciecia linii + spacja. */
function kolumnaZdefiniowana(string $sql, string $col): bool
{
    return preg_match('/\n\s*' . preg_quote($col, '/') . '\s/', $sql) === 1;
}

/** Usun komentarze liniowe SQL (-- ...), by liczyc/skanowac SAM DDL, nie naglowek. */
function bezKomentarzy(string $sql): string
{
    return (string) preg_replace('/--[^\n]*/', '', $sql);
}

/** EXACT-TOKEN w gołym .sql: nazwa z granica slowa (prefiks nie maskuje). */
function tokenObecny(string $sql, string $name): bool
{
    return preg_match('/\b' . preg_quote($name, '/') . '\b/', $sql) === 1;
}

/**
 * Zwraca [tabela => cialo] dla kazdego CREATE TABLE (cialo = od '(' po nazwie do
 * ') ENGINE='). Dziala na DDL bez komentarzy.
 * @return array<string,string>
 */
function tabeleZBlokow(string $sql): array
{
    $out = [];
    if (preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(\w+)\s*\((.*?)\)\s*ENGINE=/s', $sql, $m, PREG_SET_ORDER)) {
        foreach ($m as $mm) {
            $out[$mm[1]] = $mm[2];
        }
    }
    return $out;
}

/**
 * Nazwy kolumn (gole) z ciala tabeli — pomija PRIMARY/UNIQUE/KEY/CONSTRAINT/FOREIGN
 * oraz linie kontynuacji wyrazen generowanych/CHECK (nie zaczynaja sie od `slowo spacja`).
 * @return list<string>
 */
function kolumnyTabeli(string $body): array
{
    $cols = [];
    foreach (preg_split('/\r?\n/', $body) ?: [] as $ln) {
        $ln = trim($ln);
        if ($ln === '' || preg_match('/^(PRIMARY\s+KEY|UNIQUE\s+KEY|KEY|CONSTRAINT|FOREIGN\s+KEY|REFERENCES)\b/i', $ln) === 1) {
            continue;
        }
        if (preg_match('/^(\w+)\s+\S/', $ln, $mm) === 1) {
            $cols[] = $mm[1];
        }
    }
    return $cols;
}

/** Nazwy CHECK (ck_*) z ciala tabeli. @return list<string> */
function checkiTabeli(string $body): array
{
    preg_match_all('/CONSTRAINT\s+(ck_\w+)\s+CHECK/i', $body, $m);
    return $m[1];
}

$f001code = bezKomentarzy($f001);
$expected = identity_schema_expected();
$deep = identity_schema_expected_deep();

// --- 1. 7 CREATE TABLE o oczekiwanych nazwach ---
preg_match_all('/CREATE TABLE IF NOT EXISTS\s+(\w+)/', $f001, $mTab);
$createdTables = $mTab[1];
$expTableNames = array_keys($expected['tables']);
sort($createdTables);
$expSorted = $expTableNames;
sort($expSorted);
sprawdz('001: dokladnie 7 CREATE TABLE', count($createdTables) === 7, 'jest ' . count($createdTables));
sprawdz('001: nazwy tabel == kontrakt', $createdTables === $expSorted, implode(',', $createdTables));

// --- 1b. engine / charset / row_format po 7 (DDL bez komentarzy) ---
sprawdz('001: ENGINE=InnoDB x7', substr_count($f001code, 'ENGINE=InnoDB') === 7, (string) substr_count($f001code, 'ENGINE=InnoDB'));
sprawdz('001: DEFAULT CHARSET=utf8mb4 x7 (jawny)', substr_count($f001code, 'DEFAULT CHARSET=utf8mb4') === 7, (string) substr_count($f001code, 'DEFAULT CHARSET=utf8mb4'));
sprawdz('001: ROW_FORMAT=DYNAMIC x7', substr_count($f001code, 'ROW_FORMAT=DYNAMIC') === 7, (string) substr_count($f001code, 'ROW_FORMAT=DYNAMIC'));

// --- 1c. kolumny generowane PERSISTENT ---
sprawdz('001: 3 kolumny PERSISTENT', substr_count($f001code, 'PERSISTENT') === 3, (string) substr_count($f001code, 'PERSISTENT'));
foreach (['idem_key', 'dedup_key', 'active_key'] as $g) {
    sprawdz("001: kolumna generowana {$g} (AS (...) PERSISTENT)",
        preg_match('/' . $g . '\s+\S.*\sAS\s*\(/', $f001code) === 1);
}

// --- 1c-bis. ERRATA #1901 (regression): idem_key/dedup_key MUSZA opakowac kolumne
//     CHAR w RTRIM. MariaDB #1901 odrzuca PERSISTENT wyrazenie nad CHAR bez jawnego
//     RTRIM (padding CHAR jest niedeterministyczny). Skan po DDL BEZ komentarzy
//     ($f001code), wiec naglowkowa wzmianka o RTRIM nie daje falszywego PASS.
//     Kontrakt: FAIL na wersji 001 sprzed hotfixa (identity_fingerprint / document_hash
//     bez RTRIM), PASS na obecnym hotfixie. Literaly RTRIM(<col>) wystepuja w DDL
//     wylacznie w tych dwoch wyrazeniach generowanych. ---
sprawdz('001 (#1901): idem_key opakowuje RTRIM(identity_fingerprint)',
    stripos($f001code, 'RTRIM(identity_fingerprint)') !== false);
sprawdz('001 (#1901): dedup_key opakowuje RTRIM(document_hash)',
    stripos($f001code, 'RTRIM(document_hash)') !== false);

// --- 1d. E-1: brak kolumny `dimension` w calym sql/identity (DDL bez komentarzy) ---
$dimHit = false;
foreach ([$f001, $f002, $f003, $f900] as $blob) {
    if (preg_match('/\bdimension\b/i', bezKomentarzy($blob)) === 1) {
        $dimHit = true;
    }
}
sprawdz('E-1: brak kolumny dimension w sql/identity', $dimHit === false);

// --- 2. Kontrakt (schema_expected) vs faktyczny DDL — OBIE strony ---
sprawdz('kontrakt: 7 tabel + widok', count($expected['tables']) === 7 && isset($expected['view']['name']));
$tables001 = tabeleZBlokow($f001code);
foreach ($expected['tables'] as $table => $spec) {
    // 2a. kazda kolumna kontraktu obecna
    $missCols = [];
    foreach ($spec['columns'] as $col) {
        if (!kolumnaZdefiniowana($f001, $col)) {
            $missCols[] = $col;
        }
    }
    sprawdz("DDL {$table}: wszystkie kolumny kontraktu obecne w 001", $missCols === [], implode(',', $missCols));

    // 2b. kazdy nazwany obiekt kontraktu obecny — EXACT-TOKEN (bez maskowania prefiksem)
    $missObj = [];
    foreach ($spec['objects'] as $obj) {
        if (!tokenObecny($tablesAndFk, $obj)) {
            $missObj[] = $obj;
        }
    }
    sprawdz("DDL {$table}: wszystkie nazwane obiekty kontraktu obecne (001+002, exact)", $missObj === [], implode(',', $missObj));

    foreach ($spec['generated'] as $g) {
        sprawdz("DDL {$table}: kolumna generowana {$g} obecna", kolumnaZdefiniowana($f001, $g));
    }

    // 2c. ODWROTNY KIERUNEK (R8): 001 nie ma NADMIAROWEJ kolumny ani CHECK poza kontraktem
    if (isset($tables001[$table])) {
        $actualCols = kolumnyTabeli($tables001[$table]);
        sort($actualCols);
        $expCols = $spec['columns'];
        sort($expCols);
        sprawdz("DDL {$table}: zbior kolumn == kontrakt (brak nadmiaru)", $actualCols === $expCols,
            'DDL=[' . implode(',', $actualCols) . '] kontrakt=[' . implode(',', $expCols) . ']');

        $actualCk = checkiTabeli($tables001[$table]);
        sort($actualCk);
        $expCk = array_values(array_filter($spec['objects'], static fn(string $o): bool => str_starts_with($o, 'ck_')));
        sort($expCk);
        sprawdz("DDL {$table}: zbior CHECK == kontrakt (brak nadmiaru)", $actualCk === $expCk,
            'DDL=[' . implode(',', $actualCk) . '] kontrakt=[' . implode(',', $expCk) . ']');
    } else {
        sprawdz("DDL {$table}: cialo tabeli sparsowane", false, 'brak bloku CREATE TABLE');
    }
}

// --- 3. 002: 9 FK FAZY B z IF NOT EXISTS ---
preg_match_all('/ADD CONSTRAINT\s+(\w+)\s+FOREIGN KEY IF NOT EXISTS/', $f002, $mB);
$fazaB = $mB[1];
$expFazaB = [
    'fk_evd_candidate', 'fk_cand_origin', 'fk_ev_selected_candidate', 'fk_ev_selected_evidence',
    'fk_ev_selected_pair', 'fk_pi_last_eval', 'fk_pi_accepted_evidence', 'fk_pi_accepted_decision',
    'fk_dec_evidence_candidate',
];
sprawdz('002: dokladnie 9 ADD CONSTRAINT FOREIGN KEY IF NOT EXISTS', count($fazaB) === 9, (string) count($fazaB));
$fazaBsorted = $fazaB;
sort($fazaBsorted);
$expBsorted = $expFazaB;
sort($expBsorted);
sprawdz('002: nazwy FK FAZY B == oczekiwane B1..B9', $fazaBsorted === $expBsorted, implode(',', $fazaBsorted));
sprawdz('002: brak ADD CONSTRAINT bez IF NOT EXISTS',
    substr_count($f002, 'ADD CONSTRAINT') === substr_count($f002, 'FOREIGN KEY IF NOT EXISTS'));
// R6: naglowek 002 nie twierdzi idempotencji jako faktu (DEFERRED do runtime)
sprawdz('002 (R6): idempotencja NIE deklarowana jako fakt', stripos($f002, 'NIE twierdzimy') !== false);
sprawdz('002 (R6): IF NOT EXISTS oznaczone jako DEFERRED do runtime', stripos($f002, 'DEFERRED do') !== false);

// --- 4. 003: widok ---
sprawdz('003: jeden CREATE OR REPLACE ... VIEW', substr_count($f003, 'VIEW v_identity_review_queue') === 1);
sprawdz('003: SQL SECURITY INVOKER', strpos($f003, 'SQL SECURITY INVOKER') !== false);
$missViewCols = [];
foreach ($expected['view']['columns'] as $c) {
    if (preg_match('/\bAS\s+' . preg_quote($c, '/') . '\b/', $f003) !== 1) {
        $missViewCols[] = $c;
    }
}
sprawdz('003: wszystkie kolumny widoku (AS <col>) obecne', $missViewCols === [], implode(',', $missViewCols));
// R4: decision_history deterministyczne + brak falszywego komentarza
sprawdz('003 (R4): decision_history ma ORDER BY dh.id', strpos($f003, 'ORDER BY dh.id') !== false);
sprawdz('003 (R4): brak falszywego komentarza "nie jest gwarantowana"', stripos($f003, 'nie jest gwarantowana') === false);

// --- 5. 900: rollback (R1: partial-safe + kolejnosc). Skanujemy SAM DDL (bez
//     komentarzy naglowka, ktore tez zawieraja frazy ALTER/DROP ... IF EXISTS). ---
$f900code = bezKomentarzy($f900);
sprawdz('900: DROP VIEW IF EXISTS widoku', strpos($f900code, 'DROP VIEW IF EXISTS v_identity_review_queue') !== false);
sprawdz('900 (R1): 9 ALTER TABLE IF EXISTS', substr_count($f900code, 'ALTER TABLE IF EXISTS') === 9, (string) substr_count($f900code, 'ALTER TABLE IF EXISTS'));
sprawdz('900 (R1): kazdy ALTER TABLE ma IF EXISTS',
    substr_count($f900code, 'ALTER TABLE ') === substr_count($f900code, 'ALTER TABLE IF EXISTS '),
    substr_count($f900code, 'ALTER TABLE ') . ' vs ' . substr_count($f900code, 'ALTER TABLE IF EXISTS '));
$dropFk = 0;
foreach ($expFazaB as $fk) {
    if (strpos($f900code, 'DROP FOREIGN KEY IF EXISTS ' . $fk) !== false) {
        $dropFk++;
    }
}
sprawdz('900: 9 DROP FOREIGN KEY IF EXISTS (FAZA B)', $dropFk === 9, (string) $dropFk);
$dropTab = 0;
foreach ($expTableNames as $t) {
    if (strpos($f900code, 'DROP TABLE IF EXISTS ' . $t . ';') !== false) {
        $dropTab++;
    }
}
sprawdz('900: 7 DROP TABLE IF EXISTS', $dropTab === 7, (string) $dropTab);

// 5b. KOLEJNOSC (R8): view < FK < tabele; FK w B9..B1; tabele w A7..A1
$posView = strpos($f900code, 'DROP VIEW IF EXISTS');
$posFirstFk = strpos($f900code, 'DROP FOREIGN KEY IF EXISTS');
$posFirstTab = strpos($f900code, 'DROP TABLE IF EXISTS');
sprawdz('900 (R8): DROP VIEW przed DROP FK przed DROP TABLE',
    $posView !== false && $posFirstFk !== false && $posFirstTab !== false
        && $posView < $posFirstFk && $posFirstFk < $posFirstTab);

// FK: odwrotna kolejnosc do 002 (B9..B1)
$fkReverse = array_reverse($expFazaB); // B9..B1
$fkOrdered = true;
$prev = -1;
foreach ($fkReverse as $fk) {
    $pos = strpos($f900code, 'DROP FOREIGN KEY IF EXISTS ' . $fk);
    if ($pos === false || $pos <= $prev) {
        $fkOrdered = false;
        break;
    }
    $prev = $pos;
}
sprawdz('900 (R8): DROP FK w kolejnosci B9..B1 (odwrotnej do 002)', $fkOrdered);

// Tabele: odwrotna kolejnosc do 001 (A7..A1 = dzieci przed rodzicami)
$tableReverse = array_reverse($mTab[1]); // A7..A1 (mTab[1] = kolejnosc z 001)
$tabOrdered = true;
$prev = -1;
foreach ($tableReverse as $t) {
    $pos = strpos($f900code, 'DROP TABLE IF EXISTS ' . $t . ';');
    if ($pos === false || $pos <= $prev) {
        $tabOrdered = false;
        break;
    }
    $prev = $pos;
}
sprawdz('900 (R8): DROP TABLE w kolejnosci A7..A1 (dzieci przed rodzicami)', $tabOrdered);

// --- 6. schema_check.php READ-ONLY + strict (R2/R3/R5) ---
sprawdz('schema_check: brak ->exec(', strpos($check, '->exec(') === false);
preg_match_all('/->query\(\s*[\'"]([^\'"]+)/', $check, $mQ);
$queries = $mQ[1];
$allShow = $queries !== [];
$noInfoSchema = true;
foreach ($queries as $q) {
    if (stripos($q, 'SHOW ') !== 0) {
        $allShow = false;
    }
    if (stripos($q, 'information_schema') !== false) {
        $noInfoSchema = false;
    }
}
sprawdz('schema_check: kazde ->query() to SHOW ...', $allShow, implode(' | ', $queries));
sprawdz('schema_check: zadne zapytanie nie uzywa information_schema (plan v2 S2)', $noInfoSchema);
sprawdz('schema_check: uzywa SHOW CREATE TABLE', strpos($check, 'SHOW CREATE TABLE') !== false);
sprawdz('schema_check: uzywa SHOW CREATE VIEW', strpos($check, 'SHOW CREATE VIEW') !== false);
sprawdz('schema_check (R3): uzywa SHOW COLUMNS dla widoku', strpos($check, 'SHOW COLUMNS FROM') !== false);
sprawdz('schema_check (R3): charset strict DEFAULT CHARSET=utf8mb4', strpos($check, "stripos(\$ddl, 'DEFAULT CHARSET=utf8mb4')") !== false);
sprawdz('schema_check (R3): brak luznego stripos(utf8mb4)', strpos($check, "stripos(\$ddl, 'utf8mb4')") === false);
sprawdz('schema_check: guard IDENTITY_SCHEMA_CHECK_NO_MAIN', strpos($check, 'IDENTITY_SCHEMA_CHECK_NO_MAIN') !== false);
sprawdz('schema_check: guard CLI (PHP_SAPI)', strpos($check, "PHP_SAPI !== 'cli'") !== false);
sprawdz('schema_check (R5): nie twierdzi, ze dziala kontem xeto7t_cloude', stripos($check, 'Dziala na koncie read-only (xeto7t_cloude)') === false);
sprawdz('schema_check (R5): opisuje polaczenie z config.php', stripos($check, 'config.php') !== false && stripos($check, 'NIE jest konto') !== false);
sprawdz('schema_check: obsluguje --expect', strpos($check, '--expect') !== false);

// ---------------------------------------------------------------------------
// --- 7. MUTANTY / ADWERSARIALNE — defekty z review MUSZA byc wykryte ---
// ---------------------------------------------------------------------------

// R2: masking FK/index prefiksem — funkcja weryfikatora nie moze go przepuscic
sprawdz('MUT R2: fk_dec_evidence NIE maskowany przez fk_dec_evidence_candidate',
    identity_schema_missing_backticked('CONSTRAINT `fk_dec_evidence_candidate` FOREIGN KEY', ['fk_dec_evidence']) === ['fk_dec_evidence']);
sprawdz('MUT R2: ix_evd_hash NIE maskowany przez ix_evd_hash_identity',
    identity_schema_missing_backticked('KEY `ix_evd_hash_identity` (`document_hash`)', ['ix_evd_hash']) === ['ix_evd_hash']);
sprawdz('MUT R2 (control): oba obecne -> brak brakow',
    identity_schema_missing_backticked('CONSTRAINT `fk_dec_evidence` FK, CONSTRAINT `fk_dec_evidence_candidate` FK', ['fk_dec_evidence', 'fk_dec_evidence_candidate']) === []);

// R3: charset — utf8mb3 z kolumna CHARACTER SET utf8mb4 to nadal FAIL
$charsetStrict = static fn(string $d): bool => stripos($d, 'DEFAULT CHARSET=utf8mb4') !== false;
$ddlUtf3 = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb3 ROW_FORMAT=DYNAMIC; -- `x` varchar(10) CHARACTER SET utf8mb4';
$ddlUtf4 = ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC';
sprawdz('MUT R3: utf8mb3 + JSON/kolumna utf8mb4 => FAIL charset', $charsetStrict($ddlUtf3) === false);
sprawdz('MUT R3 (control): DEFAULT CHARSET=utf8mb4 => PASS charset', $charsetStrict($ddlUtf4) === true);

// R3: usuniety alias/kolumna widoku (logika SHOW COLUMNS diff uzywana w skrypcie)
$viewCols = $expected['view']['columns'];
$actualBrakAlias = array_values(array_diff($viewCols, ['decision_history'])); // alias usuniety z widoku
sprawdz('MUT R3: usuniety alias widoku wykryty (missing)',
    array_values(array_diff($viewCols, $actualBrakAlias)) === ['decision_history']);
$actualNadmiar = array_merge($viewCols, ['nieoczekiwana_kolumna']);
sprawdz('MUT R3: nadmiarowa kolumna widoku wykryta (extra)',
    array_values(array_diff($actualNadmiar, $viewCols)) === ['nieoczekiwana_kolumna']);

// R7: typy krytyczne — accepted_code varchar(64) -> varchar(8) MUSI byc wykryte
$specAc = ['types' => ['accepted_code' => 'varchar\(64\)']];
sprawdz('MUT R7: accepted_code varchar(8) wykryte jako zly typ',
    identity_schema_deep_problems("  `accepted_code` varchar(8) DEFAULT NULL,", $specAc) !== []);
sprawdz('MUT R7 (control): accepted_code varchar(64) OK',
    identity_schema_deep_problems("  `accepted_code` varchar(64) DEFAULT NULL,", $specAc) === []);

// R7-b: kolumna JSON — MariaDB renderuje `json` jako longtext + inline CHECK
// json_valid(<ta kolumna>). Uzywamy DOKLADNIE regexu z kontraktu produkcyjnego
// (nie kopii), by test pilnowal tego, czego uzywa weryfikator na LIVE.
$jsonReEval = $deep['product_identity_evaluations']['types']['input_snapshot_json'] ?? '';
$jsonReDec = $deep['product_identity_decisions']['types']['evidence_snapshot_json'] ?? '';
sprawdz('R7-b: kontrakt input_snapshot_json wymaga longtext+json_valid (nie literalne json)',
    $jsonReEval !== '' && stripos($jsonReEval, 'longtext') !== false && stripos($jsonReEval, 'json_valid') !== false);
sprawdz('R7-b: kontrakt evidence_snapshot_json wymaga longtext+json_valid (nie literalne json)',
    $jsonReDec !== '' && stripos($jsonReDec, 'longtext') !== false && stripos($jsonReDec, 'json_valid') !== false);
$specJson = ['types' => ['input_snapshot_json' => $jsonReEval]];
// (control) LIVE-like: longtext utf8mb4_bin + CHECK json_valid(tej kolumny) => PASS
sprawdz('MUT R7-b (control): LIVE longtext + json_valid(col) => PASS',
    identity_schema_deep_problems(
        "  `input_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`input_snapshot_json`)),",
        $specJson) === []);
// (mutant) zwykly longtext BEZ json_valid => FAIL (nie wolno przepuscic jako JSON)
sprawdz('MUT R7-b: longtext bez json_valid => FAIL',
    identity_schema_deep_problems(
        "  `input_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL,",
        $specJson) !== []);
// (mutant) json_valid wskazuje INNA kolumne => FAIL (kontrakt = ta sama kolumna)
sprawdz('MUT R7-b: json_valid dla innej kolumny => FAIL',
    identity_schema_deep_problems(
        "  `input_snapshot_json` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`evidence_snapshot_json`)),",
        $specJson) !== []);
// (mutant) literalne `json` (np. rendering MySQL) => FAIL (kontrakt = reprezentacja MariaDB)
sprawdz('MUT R7-b: literalne json (bez longtext/json_valid) => FAIL',
    identity_schema_deep_problems("  `input_snapshot_json` json NOT NULL,", $specJson) !== []);

// R7: bigint tolerancja display-width, ale brak unsigned = FAIL
$specId = ['types' => ['id' => 'bigint(?:\(\d+\))?\s+unsigned']];
sprawdz('MUT R7 (control): id bigint(20) unsigned OK (display-width)',
    identity_schema_deep_problems("  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,", $specId) === []);
sprawdz('MUT R7: id bigint bez unsigned = FAIL',
    identity_schema_deep_problems("  `id` bigint(20) NOT NULL AUTO_INCREMENT,", $specId) !== []);

// R7: generated STORED vs VIRTUAL
$specGen = ['stored' => ['idem_key']];
sprawdz('MUT R7: generowana VIRTUAL zamiast STORED = FAIL',
    identity_schema_deep_problems("  `idem_key` varchar(64) GENERATED ALWAYS AS (sha2(1,256)) VIRTUAL,", $specGen) !== []);
sprawdz('MUT R7 (control): generowana STORED OK',
    identity_schema_deep_problems("  `idem_key` varchar(64) GENERATED ALWAYS AS (sha2(1,256)) STORED,", $specGen) === []);

// R7: ON DELETE CASCADE/SET NULL = FAIL (kontrakt: RESTRICT)
sprawdz('MUT R7: FK ON DELETE CASCADE = FAIL',
    identity_schema_deep_problems("  CONSTRAINT `fk_x` FOREIGN KEY (`c`) REFERENCES `t` (`id`) ON DELETE CASCADE,", []) !== []);
sprawdz('MUT R7: FK ON DELETE SET NULL = FAIL',
    identity_schema_deep_problems("  CONSTRAINT `fk_x` FOREIGN KEY (`c`) REFERENCES `t` (`id`) ON DELETE SET NULL,", []) !== []);
sprawdz('MUT R7 (control): FK bez ON DELETE (RESTRICT domyslny) OK',
    identity_schema_deep_problems("  CONSTRAINT `fk_x` FOREIGN KEY (`c`) REFERENCES `t` (`id`),", []) === []);

// R7: tresc krytycznego CHECK — brak tokenu = FAIL
$specCk = ['checks' => ['ck_pi_pending' => ['verification_status', 'PENDING', 'last_evaluation_id']]];
sprawdz('MUT R7: CHECK bez tokenu last_evaluation_id = FAIL',
    identity_schema_deep_problems("  CONSTRAINT `ck_pi_pending` CHECK (`verification_status` = 'PENDING'),", $specCk) !== []);
sprawdz('MUT R7 (control): CHECK z kompletem tokenow OK',
    identity_schema_deep_problems("  CONSTRAINT `ck_pi_pending` CHECK ((`verification_status` = 'PENDING') = (`last_evaluation_id` is null)),", $specCk) === []);

// R8: nadmiarowa kolumna / CHECK w 001 wykryta przez parser exactness
$mutBody = ($tables001['manufacturers'] ?? '') . "\n    extra_col varchar(8) NOT NULL,";
$mutCols = kolumnyTabeli($mutBody);
sort($mutCols);
$expManCols = $expected['tables']['manufacturers']['columns'];
sort($expManCols);
sprawdz('MUT R8: nadmiarowa kolumna w 001 wykryta (zbior != kontrakt)', $mutCols !== $expManCols && in_array('extra_col', $mutCols, true));

$mutBodyCk = ($tables001['manufacturer_aliases'] ?? '') . "\n    CONSTRAINT ck_extra CHECK (id > 0),";
$mutCk = checkiTabeli($mutBodyCk);
sprawdz('MUT R8: nadmiarowy CHECK w 001 wykryty', in_array('ck_extra', $mutCk, true));

// R7: deep contract pokrywa kazda tabele z kontraktu tabel
$deepBrak = array_values(array_diff(array_keys($expected['tables']), array_keys($deep)));
// manufacturers celowo bez checks/stored — ale ma byc w deep contract
sprawdz('R7: deep contract obejmuje wszystkie 7 tabel', $deepBrak === [], implode(',', $deepBrak));

// ---------------------------------------------------------------------------
echo "\n";
if ($bledy === []) {
    echo "WSZYSTKIE TESTY ZALICZONE ({$zaliczone})\n";
    exit(0);
}
echo count($bledy) . " BŁĘDÓW (zaliczone {$zaliczone}):\n";
foreach ($bledy as $b) {
    echo "  - {$b}\n";
}
exit(1);
