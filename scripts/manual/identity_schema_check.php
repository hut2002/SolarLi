<?php
declare(strict_types=1);
/**
 * identity_schema_check.php — READ-ONLY weryfikator schematu tozsamosci (S2).
 *
 * Porownuje LIVE schemat (po 001+002+003) z oczekiwanym kontraktem z planu v1
 * sekcja 3.3 i wypisuje PASS/FAIL per obiekt. ZERO zapisu, ZERO DDL: uzywa
 * WYLACZNIE SHOW CREATE TABLE / SHOW CREATE VIEW / SHOW COLUMNS (plan v2 S2 —
 * bez information_schema, ktore bywa odrzucone uprawnieniami).
 *
 * POLACZENIE: skrypt laczy sie polaczeniem z config.php (lib/Db.php) — tym
 * samym, ktorego uzywa aplikacja/integrator na hostingu. To NIE jest konto
 * xeto7t_cloude z MySQL Shell (tamten kanal nalezy do Claude, nie do tego
 * skryptu). Skrypt wykonuje wylacznie statementy klasy SHOW (READ-ONLY): nie
 * robi INSERT/UPDATE/DELETE ani DDL; wystarcza mu prawo SHOW na tych obiektach.
 *
 * Tryby:
 *   php83 scripts/manual/identity_schema_check.php            # nazwy: PASS/FAIL per obiekt
 *   php83 scripts/manual/identity_schema_check.php --expect   # + kontrakt v1 3.3:
 *                                                             #   typy krytyczne, nullability,
 *                                                             #   default, STORED vs VIRTUAL,
 *                                                             #   ON DELETE, tresc krytycznych CHECK
 *   php83 scripts/manual/identity_schema_check.php --help
 *
 * FAIL-CLOSED: brak tabeli/widoku, brakujaca/niezgodna kolumna/wiez, blad
 * polaczenia albo zapytania => exit 1. exit 0 wylacznie gdy WSZYSTKO PASS.
 *
 * ZERO SEKRETOW: wyjatki opisywane bez getMessage()/trace (PDOException niesie
 * DSN, uzytkownika, host, prefiks hasla) — jak scripts/manual/backfill_allegro_category.php.
 *
 * DEFERRED do MariaDB runtime contract testu (E2/G3, LIVE DDL): faktyczna
 * wykonalnosc DDL, cykle FK, semantyka IF NOT EXISTS / IF EXISTS przy rerunie,
 * doslowna (znormalizowana) tresc wyrazen CHECK oraz auto-indeksy zakladane
 * przez MariaDB pod FK. Dlatego --expect sprawdza OBECNOSC i WLASCIWOSCI
 * nazwanych obiektow, a wykrywanie NADMIARU obiektow/kolumn robi test statyczny
 * na 001 (identity_schema_check_test.php), nie ten weryfikator na LIVE.
 *
 * Kontrakt (identity_schema_expected / identity_schema_expected_deep) jest
 * wspoldzielony z testem tests/identity_schema_check_test.php (zero-DB): jedno
 * zrodlo nazw i wlasciwosci.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit(7);
}

/**
 * Oczekiwany kontrakt schematu (plan v1 sekcja 3.3). Nazwy kolumn i obiektow =
 * "gole" (bez backtickow). Konsument dopasowuje BACKTICKOWO (SHOW CREATE i
 * source .sql wrapuja nazwe w `...`), wiec dopasowanie jest EXACT-TOKEN: nazwa
 * nie moze byc maskowana przez dluzszy prefiks (np. fk_dec_evidence vs
 * fk_dec_evidence_candidate, ix_evd_hash vs ix_evd_hash_identity).
 * 'objects' = nazwane UNIQUE/KEY/FK/CHECK. 'generated' = kolumny generowane.
 *
 * @return array{tables: array<string, array{columns: list<string>, objects: list<string>, generated: list<string>}>, view: array{name: string, columns: list<string>}}
 */
function identity_schema_expected(): array
{
    return [
        'tables' => [
            'manufacturers' => [
                'columns' => [
                    'id', 'canonical_name', 'entity_role', 'role_evidence_json',
                    'is_active', 'notes', 'created_at', 'updated_at',
                ],
                'objects' => ['uq_manufacturers_name'],
                'generated' => [],
            ],
            'manufacturer_aliases' => [
                'columns' => [
                    'id', 'manufacturer_id', 'alias', 'alias_key', 'match_kind',
                    'supplier_scope', 'source', 'is_active', 'note', 'created_at',
                ],
                'objects' => ['uq_alias_key', 'fk_alias_manufacturer', 'ck_alias_domain'],
                'generated' => [],
            ],
            'product_identity' => [
                'columns' => [
                    'id', 'supplier_id', 'source_product_ref', 'product_id', 'revision',
                    'identity_fingerprint', 'rules_version', 'registry_hash', 'availability_state',
                    'manufacturer_type', 'manufacturer_id', 'identity_class', 'verification_status',
                    'accepted_code', 'accepted_source_type', 'accepted_policy_path',
                    'accepted_evidence_id', 'accepted_decision_id', 'accepted_at',
                    'component_codes_json', 'confidence', 'reason_code', 'suggested_action',
                    'retry_after_signal', 'last_evaluation_id', 'last_evaluated_at',
                    'freshness_checked_at', 'projection_status', 'projection_error',
                    'projected_at', 'created_at', 'updated_at',
                ],
                'objects' => [
                    'uq_pi_supplier_ref', 'uq_pi_product', 'ix_pi_status', 'ix_pi_manufacturer',
                    'ix_pi_projection', 'fk_pi_product', 'fk_pi_manufacturer', 'ck_pi_pending',
                    'fk_pi_last_eval', 'fk_pi_accepted_evidence', 'fk_pi_accepted_decision',
                ],
                'generated' => [],
            ],
            'product_identity_evaluations' => [
                'columns' => [
                    'id', 'identity_id', 'run_id', 'run_state', 'fail_reason', 'triage',
                    'trigger_ref', 'identity_fingerprint', 'rules_version', 'registry_hash',
                    'policy_version', 'base_evaluation_id', 'result_status',
                    'resolved_manufacturer_type', 'resolved_manufacturer_id',
                    'resolved_identity_class', 'selected_candidate_id', 'selected_evidence_id',
                    'policy_path', 'component_codes_json', 'reason_code', 'suggested_action',
                    'retry_after_signal', 'confidence', 'input_snapshot_json', 'started_at',
                    'finished_at', 'idem_key',
                ],
                'objects' => [
                    'uq_ev_idem', 'uq_ev_id_identity', 'ix_ev_identity_id', 'fk_ev_identity',
                    'fk_ev_run', 'fk_ev_res_manufacturer', 'ck_ev_failed_status',
                    'ck_ev_failed_reason', 'ck_ev_selected_pair', 'ck_ev_selected_status',
                    'ck_ev_withdrawn', 'fk_ev_selected_candidate', 'fk_ev_selected_evidence',
                    'fk_ev_selected_pair',
                ],
                'generated' => ['idem_key'],
            ],
            'product_identity_candidates' => [
                'columns' => [
                    'id', 'evaluation_id', 'identity_id', 'candidate_code', 'candidate_key',
                    'candidate_source', 'designation_role', 'origin_evidence_id',
                    'generator_version', 'confidence', 'status', 'status_by', 'status_at',
                    'rejection_reason',
                ],
                'objects' => [
                    'uq_cand_eval_key', 'uq_cand_id_eval', 'uq_cand_id_identity', 'ix_cand_key',
                    'fk_cand_evaluation', 'fk_cand_origin',
                ],
                'generated' => [],
            ],
            'product_identity_evidence' => [
                'columns' => [
                    'id', 'evaluation_id', 'identity_id', 'candidate_id', 'discovery_evidence_id',
                    'source_type', 'source_url', 'final_url', 'document_hash', 'result', 'tier',
                    'polarity', 'match_kind', 'extracted_string', 'extraction_method',
                    'variant_match_basis', 'is_official_source', 'trust_rule_version',
                    'attempt_count', 'checked_at', 'note', 'dedup_key',
                ],
                'objects' => [
                    'uq_evd_eval_dedup', 'uq_evd_id_eval', 'uq_evd_id_identity',
                    'uq_evd_id_candidate', 'ix_evd_identity_checked', 'ix_evd_hash', 'ix_evd_url',
                    'ix_evd_hash_identity', 'fk_evd_evaluation', 'fk_evd_discovery',
                    'ck_evd_match_kind', 'ck_evd_polarity', 'ck_evd_nomatch', 'ck_evd_tier',
                    'ck_evd_not_attempted', 'fk_evd_candidate',
                ],
                'generated' => ['dedup_key'],
            ],
            'product_identity_decisions' => [
                'columns' => [
                    'id', 'identity_id', 'action', 'value', 'candidate_id', 'evidence_id',
                    'manufacturer_id', 'is_own_code', 'decided_by', 'decided_at',
                    'decided_on_fingerprint', 'decided_on_rules', 'decided_on_revision',
                    'decided_on_evaluation_id', 'evidence_snapshot_json', 'status', 'status_at',
                    'status_reason', 'superseded_by_evaluation_id', 'replaced_by_decision_id',
                    'revoked_by_decision_id', 'note', 'active_key',
                ],
                'objects' => [
                    'uq_dec_active', 'uq_dec_id_identity', 'ix_dec_identity_action_status',
                    'fk_dec_identity', 'fk_dec_candidate', 'fk_dec_evidence',
                    'fk_dec_superseded_by', 'fk_dec_replaced_by', 'fk_dec_revoked_by',
                    'fk_dec_manufacturer', 'ck_dec_event', 'ck_dec_superseded', 'ck_dec_replaced',
                    'ck_dec_revoked', 'ck_dec_candidate', 'ck_dec_value', 'ck_dec_evidence_pair',
                    'ck_dec_role_manufacturer', 'fk_dec_evidence_candidate',
                ],
                'generated' => ['active_key'],
            ],
        ],
        'view' => [
            'name' => 'v_identity_review_queue',
            'columns' => [
                'identity_id', 'product_id', 'supplier_id', 'source_product_ref', 'product_name',
                'product_url', 'identity_class', 'manufacturer_type', 'manufacturer_name',
                'verification_status', 'reason_for_review', 'suggested_action', 'confidence',
                'rules_version', 'revision', 'identity_fingerprint', 'last_evaluation_id',
                'last_evaluated_at', 'retry_after_signal', 'freshness_checked_at', 'last_triage',
                'candidate_code', 'evidence', 'search_attempts', 'pending_sources',
                'previous_operator_decision', 'decision_history',
            ],
        ],
    ];
}

/**
 * Gleboki kontrakt krytycznych wlasciwosci (plan v1 3.3, tryb --expect). Tylko
 * wlasciwosci istotne dla integralnosci — celowo NIE pelna kopia DDL:
 *   'types'    => nazwa kolumny => regex typu (tolerancyjny na display-width
 *                 int, np. bigint(20)); varchar/char/decimal — dlugosc DOKLADNA.
 *                 Kolumny JSON: MariaDB oddaje typ `json` w SHOW CREATE jako
 *                 longtext (utf8mb4_bin) + inline CHECK json_valid(<ta kolumna>),
 *                 wiec regex wymaga longtext I json_valid TEJ SAMEJ kolumny —
 *                 zwykly longtext bez json_valid to NIE kontrakt JSON.
 *   'not_null' => kolumny, ktore MUSZA byc NOT NULL.
 *   'defaults' => nazwa kolumny => regex wartosci DEFAULT.
 *   'stored'   => kolumny generowane, ktore MUSZA byc STORED (PERSISTENT), nie VIRTUAL.
 *   'checks'   => nazwa CHECK => lista tokenow (kolumny/enumy), ktore musza w nim wystapic.
 * Wlasciwosc globalna per tabela (poza mapa): zaden FK != ON DELETE CASCADE/SET NULL.
 *
 * @return array<string, array{types?: array<string,string>, not_null?: list<string>, defaults?: array<string,string>, stored?: list<string>, checks?: array<string, list<string>>}>
 */
function identity_schema_expected_deep(): array
{
    return [
        'manufacturers' => [
            'types' => ['id' => 'bigint(?:\(\d+\))?\s+unsigned', 'canonical_name' => 'varchar\(128\)'],
            'not_null' => ['canonical_name', 'entity_role', 'created_at', 'updated_at'],
        ],
        'manufacturer_aliases' => [
            'types' => [
                'id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'manufacturer_id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'alias_key' => 'varchar\(128\)',
            ],
            'not_null' => ['manufacturer_id', 'alias_key', 'match_kind'],
            'defaults' => ['supplier_scope' => "''"],
            'checks' => ['ck_alias_domain' => ['match_kind', 'OFFICIAL_DOMAIN', 'alias_key']],
        ],
        'product_identity' => [
            'types' => [
                'id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'product_id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'identity_fingerprint' => 'char\(64\)',
                'registry_hash' => 'char\(64\)',
                'accepted_code' => 'varchar\(64\)',
                'confidence' => 'decimal\(3,2\)',
            ],
            'not_null' => ['product_id', 'identity_fingerprint', 'registry_hash', 'verification_status'],
            'defaults' => ['projection_status' => "'PENDING'"],
            'checks' => ['ck_pi_pending' => ['verification_status', 'PENDING', 'last_evaluation_id']],
        ],
        'product_identity_evaluations' => [
            'types' => [
                'id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'identity_id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'identity_fingerprint' => 'char\(64\)',
                'idem_key' => 'varchar\(64\)',
                // JSON na MariaDB = longtext + inline CHECK json_valid(tej kolumny).
                'input_snapshot_json' => 'longtext\b.*\bjson_valid\(`input_snapshot_json`\)',
            ],
            'not_null' => ['identity_id', 'run_state', 'identity_fingerprint', 'input_snapshot_json'],
            'stored' => ['idem_key'],
            'checks' => ['ck_ev_failed_status' => ['run_state', 'FAILED', 'result_status']],
        ],
        'product_identity_candidates' => [
            'types' => [
                'id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'candidate_code' => 'varchar\(64\)',
                'candidate_key' => 'varchar\(64\)',
            ],
            'not_null' => ['evaluation_id', 'identity_id', 'candidate_code'],
        ],
        'product_identity_evidence' => [
            'types' => [
                'id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'document_hash' => 'char\(64\)',
                'dedup_key' => 'char\(64\)',
                'source_url' => 'varchar\(1024\)',
            ],
            'not_null' => ['evaluation_id', 'identity_id', 'source_type', 'result'],
            'stored' => ['dedup_key'],
            'checks' => ['ck_evd_not_attempted' => ['result', 'NOT_ATTEMPTED', 'checked_at']],
        ],
        'product_identity_decisions' => [
            'types' => [
                'id' => 'bigint(?:\(\d+\))?\s+unsigned',
                'value' => 'varchar\(64\)',
                'decided_by' => 'varchar\(64\)',
                'decided_on_fingerprint' => 'char\(64\)',
                // JSON na MariaDB = longtext + inline CHECK json_valid(tej kolumny).
                'evidence_snapshot_json' => 'longtext\b.*\bjson_valid\(`evidence_snapshot_json`\)',
                'active_key' => 'varchar\(48\)',
            ],
            'not_null' => ['identity_id', 'action', 'decided_by', 'evidence_snapshot_json', 'status'],
            'stored' => ['active_key'],
            'checks' => [
                'ck_dec_event' => ['REJECT_CANDIDATE', 'REOPEN', 'RECORDED'],
                'ck_dec_value' => ['ACCEPT_CANDIDATE', 'SET_CODE', 'value'],
            ],
        ],
    ];
}

/**
 * Bezpieczny opis wyjatku (bez getMessage/trace — inaczej wyciek DSN/hasla).
 */
function identity_schema_safe_ex(Throwable $e): string
{
    return get_class($e) . ' w ' . basename($e->getFile()) . ':' . $e->getLine();
}

/**
 * Zwraca liste igiel, ktorych NIE ma w SHOW CREATE (dopasowanie BACKTICKOWE,
 * exact-token). Uzywane dla kolumn ORAZ nazwanych obiektow (FK/UNIQUE/KEY/CHECK)
 * — kazda nazwa wystepuje w SHOW CREATE / source .sql jako `nazwa`, wiec prefiks
 * dluzszej nazwy nie maskuje krotszej.
 * @param list<string> $bareNames
 * @return list<string>
 */
function identity_schema_missing_backticked(string $haystack, array $bareNames): array
{
    $missing = [];
    foreach ($bareNames as $name) {
        if (strpos($haystack, '`' . $name . '`') === false) {
            $missing[] = $name;
        }
    }
    return $missing;
}

/**
 * Rozbija DDL na linie (SHOW CREATE trzyma kolumne / wiez w osobnej linii).
 * @return list<string>
 */
function identity_schema_lines(string $ddl): array
{
    return preg_split('/\r?\n/', $ddl) ?: [];
}

/**
 * Linia definicji kolumny (zaczyna sie od `col` + spacja). null gdy brak.
 * @param list<string> $lines
 */
function identity_schema_col_line(array $lines, string $col): ?string
{
    foreach ($lines as $ln) {
        if (preg_match('/^\s*`' . preg_quote($col, '/') . '`\s/', $ln) === 1) {
            return $ln;
        }
    }
    return null;
}

/**
 * Linia definicji nazwanego constraintu (CONSTRAINT `name` ...). null gdy brak.
 * @param list<string> $lines
 */
function identity_schema_constraint_line(array $lines, string $name): ?string
{
    foreach ($lines as $ln) {
        if (preg_match('/CONSTRAINT\s+`' . preg_quote($name, '/') . '`/', $ln) === 1) {
            return $ln;
        }
    }
    return null;
}

/**
 * Gleboka kontrola jednej tabeli (--expect): typy, nullability, default, STORED,
 * ON DELETE, tresc krytycznych CHECK. Zwraca liste problemow (puste = OK).
 * @param array{types?: array<string,string>, not_null?: list<string>, defaults?: array<string,string>, stored?: list<string>, checks?: array<string, list<string>>} $spec
 * @return list<string>
 */
function identity_schema_deep_problems(string $ddl, array $spec): array
{
    $lines = identity_schema_lines($ddl);
    $p = [];

    foreach ($spec['types'] ?? [] as $col => $typeRe) {
        $line = identity_schema_col_line($lines, $col);
        if ($line === null
            || preg_match('/^\s*`' . preg_quote($col, '/') . '`\s+' . $typeRe . '/i', $line) !== 1) {
            $p[] = "typ {$col} != oczekiwany";
        }
    }
    foreach ($spec['not_null'] ?? [] as $col) {
        $line = identity_schema_col_line($lines, $col);
        if ($line === null || stripos($line, 'NOT NULL') === false) {
            $p[] = "nullability {$col} (oczek. NOT NULL)";
        }
    }
    foreach ($spec['defaults'] ?? [] as $col => $defRe) {
        $line = identity_schema_col_line($lines, $col);
        if ($line === null || preg_match('/DEFAULT\s+' . $defRe . '/i', $line) !== 1) {
            $p[] = "default {$col}";
        }
    }
    foreach ($spec['stored'] ?? [] as $col) {
        $line = identity_schema_col_line($lines, $col);
        if ($line === null
            || stripos($line, 'GENERATED ALWAYS') === false
            || stripos($line, 'STORED') === false
            || stripos($line, 'VIRTUAL') !== false) {
            $p[] = "generowana {$col} (oczek. STORED/PERSISTENT, nie VIRTUAL)";
        }
    }
    foreach ($spec['checks'] ?? [] as $ck => $tokens) {
        $line = identity_schema_constraint_line($lines, $ck);
        if ($line === null || stripos($line, 'CHECK') === false) {
            $p[] = "CHECK {$ck} brak/niepoprawny";
            continue;
        }
        foreach ($tokens as $t) {
            if (stripos($line, $t) === false) {
                $p[] = "CHECK {$ck} brak tokenu {$t}";
            }
        }
    }
    // Wlasciwosc globalna: zaden FK nie moze byc ON DELETE CASCADE / SET NULL
    // (kontrakt: RESTRICT wszedzie; MariaDB nie emituje slowa RESTRICT jako
    // domyslnego, wiec kontrolujemy BRAK niebezpiecznych regul).
    foreach ($lines as $ln) {
        if (stripos($ln, 'FOREIGN KEY') !== false
            && (stripos($ln, 'ON DELETE CASCADE') !== false
                || stripos($ln, 'ON DELETE SET NULL') !== false)) {
            $p[] = 'FK z niebezpiecznym ON DELETE (oczek. RESTRICT)';
        }
    }
    return $p;
}

// Plik dolaczony przez test: udostepnij funkcje i kontrakt, nie uruchamiaj main.
if (defined('IDENTITY_SCHEMA_CHECK_NO_MAIN')) {
    return;
}

$deep = false;
foreach (array_slice($argv, 1) as $arg) {
    if ($arg === '--help' || $arg === '-h') {
        echo "Uzycie: php scripts/manual/identity_schema_check.php [--expect]\n";
        echo "  (domyslnie) READ-ONLY: SHOW CREATE TABLE/VIEW + SHOW COLUMNS; PASS/FAIL per obiekt.\n";
        echo "  --expect  dodatkowo kontrakt v1 3.3: typy, nullability, default, STORED, ON DELETE, CHECK.\n";
        echo "  exit 1 przy jakimkolwiek FAIL; exit 0 tylko gdy wszystko PASS.\n";
        exit(0);
    }
    if ($arg === '--expect') {
        $deep = true;
        continue;
    }
    fwrite(STDERR, "STOP: nieznany argument: {$arg}\n");
    exit(2);
}

echo '=== identity_schema_check | ' . date('Y-m-d H:i:s') . ' | READ-ONLY'
    . ($deep ? ' | --expect' : '') . " ===\n";

// scripts/manual/ lezy dwa poziomy pod rootem aplikacji.
$config = require __DIR__ . '/../../config.php';
require __DIR__ . '/../../lib/Db.php';

try {
    $db = new Db($config['db'] ?? []);
    $pdo = $db->pdo();
} catch (Throwable $e) {
    echo 'ERROR: polaczenie z baza nie powiodlo sie (' . identity_schema_safe_ex($e) . ")\n";
    exit(1);
}

$expected = identity_schema_expected();
$deepContract = identity_schema_expected_deep();
$fail = false;

foreach ($expected['tables'] as $table => $spec) {
    try {
        $stmt = $pdo->query('SHOW CREATE TABLE `' . $table . '`');
        $row = $stmt !== false ? $stmt->fetch(PDO::FETCH_NUM) : false;
    } catch (Throwable $e) {
        echo "[FAIL] tabela {$table}: brak albo blad SHOW CREATE (" . identity_schema_safe_ex($e) . ")\n";
        $fail = true;
        continue;
    }
    $ddl = is_array($row) ? (string) ($row[1] ?? '') : '';
    if ($ddl === '') {
        echo "[FAIL] tabela {$table}: pusty SHOW CREATE\n";
        $fail = true;
        continue;
    }

    $missCols = identity_schema_missing_backticked($ddl, $spec['columns']);
    $missObjs = identity_schema_missing_backticked($ddl, $spec['objects']);
    // Kolumny generowane: MariaDB pokazuje "GENERATED ALWAYS ... STORED" (PERSISTENT
    // jest normalizowane do STORED). Domyslnie: obecnosc nazwy + faktu generowania.
    $genMissing = [];
    foreach ($spec['generated'] as $gcol) {
        if (strpos($ddl, '`' . $gcol . '`') === false || stripos($ddl, 'GENERATED ALWAYS') === false) {
            $genMissing[] = $gcol;
        }
    }
    $engineOk = stripos($ddl, 'ENGINE=InnoDB') !== false;
    // Charset: DOKLADNY fragment DEFAULT CHARSET=utf8mb4 (opcja tabeli), a nie
    // sama obecnosc "utf8mb4" — inaczej kolumna JSON/CHARACTER SET utf8mb4 na
    // tabeli utf8mb3 dawalaby false PASS.
    $charsetOk = stripos($ddl, 'DEFAULT CHARSET=utf8mb4') !== false;

    $problems = [];
    if ($missCols !== []) {
        $problems[] = 'brak kolumn: ' . implode(', ', $missCols);
    }
    if ($missObjs !== []) {
        $problems[] = 'brak obiektow: ' . implode(', ', $missObjs);
    }
    if ($genMissing !== []) {
        $problems[] = 'brak kolumn generowanych: ' . implode(', ', $genMissing);
    }
    if (!$engineOk) {
        $problems[] = 'brak ENGINE=InnoDB';
    }
    if (!$charsetOk) {
        $problems[] = 'brak DEFAULT CHARSET=utf8mb4';
    }
    if ($deep && isset($deepContract[$table])) {
        $problems = array_merge($problems, identity_schema_deep_problems($ddl, $deepContract[$table]));
    }

    if ($problems === []) {
        echo "[PASS] tabela {$table} (" . count($spec['columns']) . ' kolumn, '
            . count($spec['objects']) . " nazwanych obiektow" . ($deep ? ', +expect' : '') . ")\n";
        continue;
    }
    $fail = true;
    echo "[FAIL] tabela {$table}\n";
    foreach ($problems as $problem) {
        echo '       ' . $problem . "\n";
    }
}

// Widok: istnienie przez SHOW CREATE VIEW (fail-closed), a kolumny WYNIKOWE
// przez SHOW COLUMNS (dokladny zbior kolumn widoku — nie substring SHOW CREATE,
// bo tam alias i zrodlo maja te sama nazwe `col` i usuniety alias nie zostalby
// wykryty). Oba to statementy klasy SHOW (READ-ONLY).
$view = $expected['view'];
$viewFail = false;
try {
    $stmt = $pdo->query('SHOW CREATE VIEW `' . $view['name'] . '`');
    $vrow = $stmt !== false ? $stmt->fetch(PDO::FETCH_NUM) : false;
    if (!is_array($vrow) || (string) ($vrow[1] ?? '') === '') {
        echo "[FAIL] widok {$view['name']}: brak albo pusty SHOW CREATE VIEW\n";
        $viewFail = true;
    }
} catch (Throwable $e) {
    echo "[FAIL] widok {$view['name']}: brak albo blad SHOW CREATE VIEW (" . identity_schema_safe_ex($e) . ")\n";
    $viewFail = true;
}

$actualViewCols = [];
if (!$viewFail) {
    try {
        $stmt = $pdo->query('SHOW COLUMNS FROM `' . $view['name'] . '`');
        $actualViewCols = $stmt !== false ? array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN, 0)) : [];
    } catch (Throwable $e) {
        echo "[FAIL] widok {$view['name']}: blad SHOW COLUMNS (" . identity_schema_safe_ex($e) . ")\n";
        $viewFail = true;
    }
}

$missViewCols = array_values(array_diff($view['columns'], $actualViewCols));
$extraViewCols = array_values(array_diff($actualViewCols, $view['columns']));
if (!$viewFail && $missViewCols === [] && $extraViewCols === []) {
    echo "[PASS] widok {$view['name']} (" . count($view['columns']) . " kolumn)\n";
} else {
    $fail = true;
    if (!$viewFail) {
        echo "[FAIL] widok {$view['name']}\n";
    }
    if ($missViewCols !== []) {
        echo '       brak kolumn: ' . implode(', ', $missViewCols) . "\n";
    }
    if ($extraViewCols !== []) {
        echo '       nadmiarowe kolumny: ' . implode(', ', $extraViewCols) . "\n";
    }
}

echo $fail ? "WYNIK: FAIL\n" : "WYNIK: PASS\n";
exit($fail ? 1 : 0);
