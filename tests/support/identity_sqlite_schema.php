<?php
declare(strict_types=1);

/**
 * Testowy schemat identity w PDO SQLite :memory: — odwzorowanie SEMANTYKI więzów sql/identity/001-002
 * (UNIQUE, FK złożone, CHECK-i ck_*, kolumny generowane idem_key/dedup_key/active_key) w dialekcie SQLite
 * (CASE/|| zamiast IF/CONCAT_WS; sha jako zwykłe złączenie — UNIQUE działa tak samo).
 *
 * NIE jest kodem produkcyjnym ani źródłem prawdy o schemacie (źródło = sql/identity/001..003 + LIVE).
 * Używany przez tests/identity_evaluation_publisher_test.php i tests/identity_pilot_cli_test.php.
 */
function identity_sqlite_schema(): PDO
{
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');

    $pdo->exec("CREATE TABLE products (
        id INTEGER PRIMARY KEY, shoper_product_id INTEGER NOT NULL UNIQUE, sku TEXT, name TEXT,
        price_gross TEXT, purchase_price_net TEXT, allegro_price_gross TEXT, stock INTEGER, pricing_group TEXT,
        supplier_discount_pct TEXT, allegro_category_id TEXT, raw_json TEXT, updated_at TEXT,
        created_at TEXT NOT NULL DEFAULT '2026-01-01 00:00:00', availability_status TEXT NOT NULL DEFAULT 'present')");

    $pdo->exec("CREATE TABLE manufacturers (
        id INTEGER PRIMARY KEY, canonical_name TEXT NOT NULL UNIQUE, entity_role TEXT NOT NULL,
        role_evidence_json TEXT, is_active INTEGER NOT NULL DEFAULT 1, notes TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)");

    $pdo->exec("CREATE TABLE manufacturer_aliases (
        id INTEGER PRIMARY KEY, manufacturer_id INTEGER NOT NULL REFERENCES manufacturers(id), alias TEXT NOT NULL,
        alias_key TEXT NOT NULL, match_kind TEXT NOT NULL, supplier_scope TEXT NOT NULL DEFAULT '', source TEXT NOT NULL,
        is_active INTEGER NOT NULL DEFAULT 1, note TEXT, created_at TEXT NOT NULL,
        UNIQUE (alias_key, match_kind, supplier_scope))");

    $pdo->exec("CREATE TABLE product_identity (
        id INTEGER PRIMARY KEY, supplier_id TEXT NOT NULL, source_product_ref TEXT NOT NULL,
        product_id INTEGER NOT NULL REFERENCES products(id), revision INTEGER NOT NULL DEFAULT 0,
        identity_fingerprint TEXT NOT NULL, rules_version TEXT NOT NULL, registry_hash TEXT NOT NULL,
        availability_state TEXT NOT NULL,
        manufacturer_type TEXT NOT NULL CHECK (manufacturer_type IN ('EXTERNAL','OWN_PROVED','OWN_CANDIDATE','UNKNOWN')),
        manufacturer_id INTEGER REFERENCES manufacturers(id),
        identity_class TEXT NOT NULL CHECK (identity_class IN ('EXTERNAL_MANUFACTURER_MPN','SUPPLIER_OWN_PRODUCT_CODE','NO_MPN','UNKNOWN')),
        verification_status TEXT NOT NULL CHECK (verification_status IN ('PENDING','AUTO_CANDIDATE','REVIEW','UNKNOWN','ACCEPTED','NO_MPN','REJECTED')),
        accepted_code TEXT, accepted_source_type TEXT CHECK (accepted_source_type IS NULL OR accepted_source_type IN ('operator','auto')),
        accepted_policy_path TEXT, accepted_evidence_id INTEGER, accepted_decision_id INTEGER, accepted_at TEXT,
        component_codes_json TEXT, confidence TEXT, reason_code TEXT, suggested_action TEXT, retry_after_signal TEXT,
        last_evaluation_id INTEGER, last_evaluated_at TEXT, freshness_checked_at TEXT,
        projection_status TEXT NOT NULL DEFAULT 'PENDING' CHECK (projection_status IN ('PENDING','OK','CONFLICT','ERROR')),
        projection_error TEXT, projected_at TEXT, created_at TEXT NOT NULL, updated_at TEXT NOT NULL,
        UNIQUE (supplier_id, source_product_ref), UNIQUE (product_id),
        CHECK ((verification_status = 'PENDING') = (last_evaluation_id IS NULL)))");

    // sys_sync_runs: kolumny jak LIVE (information_schema 2026-09-23); FK fk_ev_run jak w 001.
    $pdo->exec("CREATE TABLE sys_sync_runs (
        id INTEGER PRIMARY KEY, cycle_id INTEGER, source TEXT NOT NULL, entity TEXT NOT NULL, started_at TEXT NOT NULL,
        finished_at TEXT, status TEXT NOT NULL, pages_total INTEGER, items_seen INTEGER, distinct_seen INTEGER,
        meta TEXT CHECK (meta IS NULL OR json_valid(meta)))");

    $pdo->exec("CREATE TABLE product_identity_evaluations (
        id INTEGER PRIMARY KEY, identity_id INTEGER NOT NULL REFERENCES product_identity(id), run_id INTEGER REFERENCES sys_sync_runs(id),
        run_state TEXT NOT NULL CHECK (run_state IN ('DONE','FAILED')), fail_reason TEXT,
        triage TEXT NOT NULL CHECK (triage IN ('NEW','CHANGED','REVERIFY','IDENTITY_MISSING')),
        trigger_ref TEXT NOT NULL DEFAULT '', identity_fingerprint TEXT NOT NULL, rules_version TEXT NOT NULL,
        registry_hash TEXT NOT NULL, policy_version TEXT NOT NULL, base_evaluation_id INTEGER NOT NULL DEFAULT 0,
        result_status TEXT CHECK (result_status IS NULL OR result_status IN ('AUTO_CANDIDATE','REVIEW','UNKNOWN','ACCEPTED_BY_POLICY','WITHDRAWN')),
        resolved_manufacturer_type TEXT, resolved_manufacturer_id INTEGER REFERENCES manufacturers(id), resolved_identity_class TEXT,
        selected_candidate_id INTEGER, selected_evidence_id INTEGER, policy_path TEXT, component_codes_json TEXT,
        reason_code TEXT, suggested_action TEXT, retry_after_signal TEXT, confidence TEXT,
        input_snapshot_json TEXT NOT NULL, started_at TEXT NOT NULL, finished_at TEXT NOT NULL,
        idem_key TEXT GENERATED ALWAYS AS (CASE WHEN run_state = 'DONE' THEN identity_id || '|' || rtrim(identity_fingerprint) || '|' || rules_version || '|' || triage || '|' || trigger_ref || '|' || base_evaluation_id ELSE NULL END) STORED,
        UNIQUE (idem_key), UNIQUE (id, identity_id),
        CHECK ((run_state = 'FAILED') = (result_status IS NULL)),
        CHECK ((run_state = 'FAILED') = (fail_reason IS NOT NULL)),
        CHECK (selected_evidence_id IS NULL OR selected_candidate_id IS NOT NULL),
        CHECK ((selected_candidate_id IS NOT NULL OR selected_evidence_id IS NOT NULL) <= (result_status IN ('ACCEPTED_BY_POLICY','AUTO_CANDIDATE'))),
        CHECK ((result_status = 'WITHDRAWN') <= (selected_candidate_id IS NULL AND selected_evidence_id IS NULL)))");

    $pdo->exec("CREATE TABLE product_identity_candidates (
        id INTEGER PRIMARY KEY, evaluation_id INTEGER NOT NULL, identity_id INTEGER NOT NULL,
        candidate_code TEXT NOT NULL CHECK (length(candidate_code) <= 64), candidate_key TEXT NOT NULL CHECK (length(candidate_key) <= 64),
        candidate_source TEXT NOT NULL CHECK (candidate_source IN ('local_sku','local_name','name_token','name_pattern','description','attachment_pdf','operator')),
        designation_role TEXT CHECK (designation_role IS NULL OR designation_role IN ('SYSTEM','COMPONENT','BASE')),
        origin_evidence_id INTEGER, generator_version TEXT NOT NULL, confidence TEXT,
        status TEXT NOT NULL CHECK (status IN ('PROPOSED','REJECTED','SELECTED','SUPERSEDED')),
        status_by TEXT NOT NULL CHECK (status_by IN ('pipeline','operator')), status_at TEXT NOT NULL, rejection_reason TEXT,
        UNIQUE (evaluation_id, candidate_key, candidate_source), UNIQUE (id, evaluation_id), UNIQUE (id, identity_id),
        FOREIGN KEY (evaluation_id, identity_id) REFERENCES product_identity_evaluations (id, identity_id))");

    $pdo->exec("CREATE TABLE product_identity_evidence (
        id INTEGER PRIMARY KEY, evaluation_id INTEGER NOT NULL, identity_id INTEGER NOT NULL, candidate_id INTEGER,
        discovery_evidence_id INTEGER,
        source_type TEXT NOT NULL CHECK (source_type IN ('local_sku','local_name','local_description','supplier_page','supplier_attachment','manufacturer_site','manufacturer_datasheet','distributor_site','allegro_public','allegro_api_catalog','supplier_feed','operator','brand_resolution')),
        source_url TEXT, final_url TEXT, document_hash TEXT,
        result TEXT NOT NULL CHECK (result IN ('FOUND','NOT_FOUND','UNAVAILABLE','BLOCKED','NOT_ATTEMPTED')),
        tier TEXT CHECK (tier IS NULL OR tier IN ('A','B','C','D','E')), polarity TEXT CHECK (polarity IS NULL OR polarity IN ('FOR','AGAINST')),
        match_kind TEXT CHECK (match_kind IS NULL OR match_kind IN ('MATCH_EXACT','MATCH_FAMILY','MATCH_BASE_ONLY','MATCH_SUFFIX_DIFF','NO_MATCH','REFUSE')),
        extracted_string TEXT, extraction_method TEXT, variant_match_basis TEXT, is_official_source INTEGER, trust_rule_version TEXT,
        attempt_count INTEGER NOT NULL DEFAULT 1, checked_at TEXT, note TEXT,
        dedup_key TEXT GENERATED ALWAYS AS (source_type || '|' || COALESCE(rtrim(document_hash), source_url, '') || '|' || COALESCE(candidate_id, 0) || '|' || result) STORED,
        UNIQUE (evaluation_id, dedup_key), UNIQUE (id, evaluation_id), UNIQUE (id, identity_id), UNIQUE (id, candidate_id),
        FOREIGN KEY (evaluation_id, identity_id) REFERENCES product_identity_evaluations (id, identity_id),
        FOREIGN KEY (candidate_id, evaluation_id) REFERENCES product_identity_candidates (id, evaluation_id),
        CHECK ((candidate_id IS NOT NULL) = (match_kind IS NOT NULL)),
        CHECK (polarity IS NULL OR candidate_id IS NOT NULL),
        CHECK (match_kind IS NULL OR match_kind <> 'NO_MATCH' OR polarity IS NULL OR polarity = 'AGAINST'),
        CHECK (result = 'FOUND' OR tier IS NULL),
        CHECK ((result = 'NOT_ATTEMPTED') = (checked_at IS NULL)))");

    $pdo->exec("CREATE TABLE product_identity_decisions (
        id INTEGER PRIMARY KEY, identity_id INTEGER NOT NULL REFERENCES product_identity(id),
        action TEXT NOT NULL CHECK (action IN ('ACCEPT_CANDIDATE','SET_CODE','MARK_NO_MPN','CONFIRM_OWN_ROLE','REJECT_CANDIDATE','REOPEN')),
        value TEXT, candidate_id INTEGER, evidence_id INTEGER, manufacturer_id INTEGER REFERENCES manufacturers(id),
        is_own_code INTEGER NOT NULL DEFAULT 0, decided_by TEXT NOT NULL, decided_at TEXT NOT NULL,
        decided_on_fingerprint TEXT NOT NULL, decided_on_rules TEXT NOT NULL, decided_on_revision INTEGER NOT NULL,
        decided_on_evaluation_id INTEGER NOT NULL, evidence_snapshot_json TEXT NOT NULL,
        status TEXT NOT NULL CHECK (status IN ('ACTIVE','SUPERSEDED_PENDING_REVIEW','REPLACED','REVOKED','RECORDED')),
        status_at TEXT NOT NULL, status_reason TEXT, superseded_by_evaluation_id INTEGER, replaced_by_decision_id INTEGER,
        revoked_by_decision_id INTEGER, note TEXT,
        active_key TEXT GENERATED ALWAYS AS (CASE WHEN status = 'ACTIVE' THEN identity_id || ':' || (CASE WHEN action = 'CONFIRM_OWN_ROLE' THEN 'ROLE' ELSE 'CODE' END) ELSE NULL END) STORED,
        UNIQUE (active_key), UNIQUE (id, identity_id),
        FOREIGN KEY (candidate_id, identity_id) REFERENCES product_identity_candidates (id, identity_id),
        FOREIGN KEY (evidence_id, identity_id) REFERENCES product_identity_evidence (id, identity_id),
        FOREIGN KEY (superseded_by_evaluation_id, identity_id) REFERENCES product_identity_evaluations (id, identity_id),
        CHECK ((action IN ('REJECT_CANDIDATE','REOPEN')) = (status = 'RECORDED')),
        CHECK ((status = 'SUPERSEDED_PENDING_REVIEW') <= (superseded_by_evaluation_id IS NOT NULL)),
        CHECK ((replaced_by_decision_id IS NOT NULL) <= (status = 'REPLACED')),
        CHECK ((status = 'REVOKED') <= (revoked_by_decision_id IS NOT NULL)),
        CHECK ((action IN ('ACCEPT_CANDIDATE','REJECT_CANDIDATE')) <= (candidate_id IS NOT NULL)),
        CHECK ((action IN ('ACCEPT_CANDIDATE','SET_CODE')) = (value IS NOT NULL)),
        CHECK (evidence_id IS NULL OR candidate_id IS NOT NULL),
        CHECK ((action = 'CONFIRM_OWN_ROLE') = (manufacturer_id IS NOT NULL)))");

    return $pdo;
}

/**
 * Wiersz products o kształcie jak LIVE (raw_json = string JSON), bez odniesień do konkretnego produktu pilota.
 * @param array<string, mixed> $raw nadpisania raw_json
 * @param array<string, mixed> $row nadpisania kolumn
 */
function identity_sqlite_insert_product(PDO $pdo, int $id, int $shoperId, array $raw = [], array $row = []): void
{
    $rawJson = array_replace_recursive([
        'code' => 'ABC-1000-X',
        'ean' => '',
        'category_id' => 84,
        'producer_name' => 'Producent Testowy',
        'translations' => ['pl_PL' => [
            'name' => 'Falownik Testowy ABC-1000-X 10kW, hybrydowy',
            'short_description' => 'krotki',
            'description' => '<p>opis</p>',
            'permalink' => 'https://example.invalid/p/' . $shoperId,
        ]],
    ], $raw);
    $cols = array_replace([
        'id' => $id, 'shoper_product_id' => $shoperId, 'sku' => $rawJson['code'], 'name' => $rawJson['translations']['pl_PL']['name'],
        'availability_status' => 'present', 'raw_json' => json_encode($rawJson, JSON_UNESCAPED_UNICODE),
    ], $row);
    $names = array_keys($cols);
    $pdo->prepare('INSERT INTO products (' . implode(', ', $names) . ') VALUES (' . implode(', ', array_fill(0, count($names), '?')) . ')')
        ->execute(array_values($cols));
}
