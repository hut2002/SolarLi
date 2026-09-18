-- =====================================================================
-- 001_create_tables.sql — MPN / PRODUCT IDENTITY, FAZA A (CREATE TABLE)
-- =====================================================================
-- Zrodlo prawdy schematu: frozen design v4.2/v4.2.1/v4.2.2 + implementation
-- DDL plan v1 sekcja 3.3 (skorygowany planem v2). 7 tabel + widok (003).
-- Nazwy status/action/reason zgodne z kodem lib/identity/** (G1/G1-b/S5/S6):
--   IdentityDecisionPlan::ACTIONS, IdentityRecomputeHead::I7_COLUMNS,
--   SqlIdentityState::T_*, SqlIdentityDecisionWriter (kolumny decisions).
--
-- Silnik / MariaDB 11.4:
--   ENGINE=InnoDB, DEFAULT CHARSET=utf8mb4 (jawny), ROW_FORMAT=DYNAMIC.
--   Kolumny generowane PERSISTENT + UNIQUE: idem_key, dedup_key, active_key.
--   RTRIM(char) w idem_key/dedup_key: MariaDB #1901 odrzuca PERSISTENT
--   wyrazenie nad CHAR bez jawnego RTRIM (padding CHAR jest niedeterministyczny).
--   typ id/FK = BIGINT UNSIGNED (== products.id, sys_sync_runs.id — LIVE FACT
--   z briefu; runtime potwierdzi identity_schema_check na LIVE DB).
--   Bez kolumny `dimension` (E-1). Zero ALTER na istniejacych tabelach.
--
-- FAZA A tworzy TYLKO FK do tabel istniejacych (products, sys_sync_runs) i FK
-- "w dol" bez cyklu; FK tworzace cykle -> 002_add_fk.sql. Rollback: 900.
-- Idempotencja: CREATE TABLE IF NOT EXISTS (rerun bez zmian).
-- =====================================================================

-- ---------- A1 manufacturers ----------
CREATE TABLE IF NOT EXISTS manufacturers (
    id             bigint unsigned NOT NULL AUTO_INCREMENT,
    canonical_name varchar(128)    NOT NULL,
    entity_role    enum('MANUFACTURER','IMPORTER_BRAND','DISTRIBUTOR','SUPPLIER','UNVERIFIED') NOT NULL,
    role_evidence_json json        NULL,
    is_active      tinyint         NOT NULL DEFAULT 1,
    notes          text            NULL,
    created_at     datetime        NOT NULL,
    updated_at     datetime        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_manufacturers_name (canonical_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- ---------- A2 manufacturer_aliases ----------
CREATE TABLE IF NOT EXISTS manufacturer_aliases (
    id              bigint unsigned NOT NULL AUTO_INCREMENT,
    manufacturer_id bigint unsigned NOT NULL,
    alias           varchar(128)    NOT NULL,
    alias_key       varchar(128)    NOT NULL,
    match_kind      enum('SUPPLIER_PRODUCER_LABEL','BRAND_TOKEN','MODEL_PREFIX','OFFICIAL_DOMAIN') NOT NULL,
    supplier_scope  varchar(32)     NOT NULL DEFAULT '',
    source          enum('seed_live_map','validation_lexicon','operator','auto_proposed') NOT NULL,
    is_active       tinyint         NOT NULL DEFAULT 1,
    note            varchar(255)    NULL,
    created_at      datetime        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_alias_key (alias_key, match_kind, supplier_scope),
    CONSTRAINT fk_alias_manufacturer FOREIGN KEY (manufacturer_id)
        REFERENCES manufacturers (id) ON DELETE RESTRICT,
    CONSTRAINT ck_alias_domain CHECK
        (match_kind <> 'OFFICIAL_DOMAIN' OR alias_key REGEXP '^([a-z0-9-]+\\.)+[a-z0-9-]+$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- ---------- A3 product_identity (GLOWA) ----------
CREATE TABLE IF NOT EXISTS product_identity (
    id                   bigint unsigned NOT NULL AUTO_INCREMENT,
    supplier_id          varchar(32)     NOT NULL,
    source_product_ref   varchar(64)     NOT NULL,
    product_id           bigint unsigned NOT NULL,
    revision             int unsigned    NOT NULL DEFAULT 0,
    identity_fingerprint char(64)        NOT NULL,
    rules_version        varchar(64)     NOT NULL,
    registry_hash        char(64)        NOT NULL,
    availability_state   varchar(16)     NOT NULL,
    manufacturer_type    enum('EXTERNAL','OWN_PROVED','OWN_CANDIDATE','UNKNOWN') NOT NULL,
    manufacturer_id      bigint unsigned NULL,
    identity_class       enum('EXTERNAL_MANUFACTURER_MPN','SUPPLIER_OWN_PRODUCT_CODE','NO_MPN','UNKNOWN') NOT NULL,
    verification_status  enum('PENDING','AUTO_CANDIDATE','REVIEW','UNKNOWN','ACCEPTED','NO_MPN','REJECTED') NOT NULL,
    accepted_code        varchar(64)     NULL,
    accepted_source_type enum('operator','auto') NULL,
    accepted_policy_path  varchar(40)    NULL,
    accepted_evidence_id bigint unsigned NULL,
    accepted_decision_id bigint unsigned NULL,
    accepted_at          datetime        NULL,
    component_codes_json json            NULL,
    confidence           decimal(3,2)    NULL,
    reason_code          varchar(40)     NULL,
    suggested_action     varchar(40)     NULL,
    retry_after_signal   varchar(64)     NULL,
    last_evaluation_id   bigint unsigned NULL,
    last_evaluated_at    datetime        NULL,
    freshness_checked_at datetime        NULL,
    projection_status    enum('PENDING','OK','CONFLICT','ERROR') NOT NULL DEFAULT 'PENDING',
    projection_error     varchar(40)     NULL,
    projected_at         datetime        NULL,
    created_at           datetime        NOT NULL,
    updated_at           datetime        NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_pi_supplier_ref (supplier_id, source_product_ref),
    UNIQUE KEY uq_pi_product (product_id),
    KEY ix_pi_status (verification_status),
    KEY ix_pi_manufacturer (manufacturer_id),
    KEY ix_pi_projection (projection_status),
    CONSTRAINT fk_pi_product FOREIGN KEY (product_id)
        REFERENCES products (id) ON DELETE RESTRICT,
    CONSTRAINT fk_pi_manufacturer FOREIGN KEY (manufacturer_id)
        REFERENCES manufacturers (id) ON DELETE RESTRICT,
    CONSTRAINT ck_pi_pending CHECK
        ((verification_status = 'PENDING') = (last_evaluation_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- ---------- A4 product_identity_evaluations ----------
CREATE TABLE IF NOT EXISTS product_identity_evaluations (
    id             bigint unsigned NOT NULL AUTO_INCREMENT,
    identity_id    bigint unsigned NOT NULL,
    run_id         bigint unsigned NULL,
    run_state      enum('DONE','FAILED') NOT NULL,
    fail_reason    varchar(40)     NULL,
    triage         enum('NEW','CHANGED','REVERIFY','IDENTITY_MISSING') NOT NULL,
    trigger_ref    varchar(80)     NOT NULL DEFAULT '',
    identity_fingerprint char(64)  NOT NULL,
    rules_version  varchar(64)     NOT NULL,
    registry_hash  char(64)        NOT NULL,
    policy_version varchar(32)     NOT NULL,
    base_evaluation_id bigint unsigned NOT NULL DEFAULT 0,
    result_status  enum('AUTO_CANDIDATE','REVIEW','UNKNOWN','ACCEPTED_BY_POLICY','WITHDRAWN') NULL,
    resolved_manufacturer_type enum('EXTERNAL','OWN_PROVED','OWN_CANDIDATE','UNKNOWN') NULL,
    resolved_manufacturer_id bigint unsigned NULL,
    resolved_identity_class enum('EXTERNAL_MANUFACTURER_MPN','SUPPLIER_OWN_PRODUCT_CODE','NO_MPN','UNKNOWN') NULL,
    selected_candidate_id bigint unsigned NULL,
    selected_evidence_id bigint unsigned NULL,
    policy_path    varchar(40)     NULL,
    component_codes_json json      NULL,
    reason_code    varchar(40)     NULL,
    suggested_action varchar(40)   NULL,
    retry_after_signal varchar(64) NULL,
    confidence     decimal(3,2)    NULL,
    input_snapshot_json json       NOT NULL,
    started_at     datetime        NOT NULL,
    finished_at    datetime        NOT NULL,
    idem_key       varchar(64) AS (IF(run_state = 'DONE',
                       SHA2(CONCAT_WS('|', identity_id, RTRIM(identity_fingerprint), rules_version,
                            triage, trigger_ref, base_evaluation_id), 256),
                       NULL)) PERSISTENT,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ev_idem (idem_key),
    UNIQUE KEY uq_ev_id_identity (id, identity_id),
    KEY ix_ev_identity_id (identity_id, id),
    CONSTRAINT fk_ev_identity FOREIGN KEY (identity_id)
        REFERENCES product_identity (id) ON DELETE RESTRICT,
    CONSTRAINT fk_ev_run FOREIGN KEY (run_id)
        REFERENCES sys_sync_runs (id) ON DELETE RESTRICT,
    CONSTRAINT fk_ev_res_manufacturer FOREIGN KEY (resolved_manufacturer_id)
        REFERENCES manufacturers (id) ON DELETE RESTRICT,
    CONSTRAINT ck_ev_failed_status CHECK ((run_state = 'FAILED') = (result_status IS NULL)),
    CONSTRAINT ck_ev_failed_reason CHECK ((run_state = 'FAILED') = (fail_reason IS NOT NULL)),
    CONSTRAINT ck_ev_selected_pair CHECK (selected_evidence_id IS NULL OR selected_candidate_id IS NOT NULL),
    CONSTRAINT ck_ev_selected_status CHECK
        ((selected_candidate_id IS NOT NULL OR selected_evidence_id IS NOT NULL)
         <= (result_status IN ('ACCEPTED_BY_POLICY','AUTO_CANDIDATE'))),
    CONSTRAINT ck_ev_withdrawn CHECK
        ((result_status = 'WITHDRAWN')
         <= (selected_candidate_id IS NULL AND selected_evidence_id IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- ---------- A5 product_identity_candidates ----------
CREATE TABLE IF NOT EXISTS product_identity_candidates (
    id             bigint unsigned NOT NULL AUTO_INCREMENT,
    evaluation_id  bigint unsigned NOT NULL,
    identity_id    bigint unsigned NOT NULL,
    candidate_code varchar(64)     NOT NULL,
    candidate_key  varchar(64)     NOT NULL,
    candidate_source enum('local_sku','local_name','name_token','name_pattern','description','attachment_pdf','operator') NOT NULL,
    designation_role enum('SYSTEM','COMPONENT','BASE') NULL,
    origin_evidence_id bigint unsigned NULL,
    generator_version varchar(32)  NOT NULL,
    confidence     decimal(3,2)    NULL,
    status         enum('PROPOSED','REJECTED','SELECTED','SUPERSEDED') NOT NULL,
    status_by      enum('pipeline','operator') NOT NULL,
    status_at      datetime        NOT NULL,
    rejection_reason varchar(40)   NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_cand_eval_key (evaluation_id, candidate_key, candidate_source),
    UNIQUE KEY uq_cand_id_eval (id, evaluation_id),
    UNIQUE KEY uq_cand_id_identity (id, identity_id),
    KEY ix_cand_key (candidate_key),
    CONSTRAINT fk_cand_evaluation FOREIGN KEY (evaluation_id, identity_id)
        REFERENCES product_identity_evaluations (id, identity_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- ---------- A6 product_identity_evidence ----------
CREATE TABLE IF NOT EXISTS product_identity_evidence (
    id             bigint unsigned NOT NULL AUTO_INCREMENT,
    evaluation_id  bigint unsigned NOT NULL,
    identity_id    bigint unsigned NOT NULL,
    candidate_id   bigint unsigned NULL,
    discovery_evidence_id bigint unsigned NULL,
    source_type    enum('local_sku','local_name','local_description','supplier_page','supplier_attachment',
                        'manufacturer_site','manufacturer_datasheet','distributor_site','allegro_public',
                        'allegro_api_catalog','supplier_feed','operator','brand_resolution') NOT NULL,
    source_url     varchar(1024)   NULL,
    final_url      varchar(1024)   NULL,
    document_hash  char(64)        NULL,
    result         enum('FOUND','NOT_FOUND','UNAVAILABLE','BLOCKED','NOT_ATTEMPTED') NOT NULL,
    tier           enum('A','B','C','D','E') NULL,
    polarity       enum('FOR','AGAINST') NULL,
    match_kind     enum('MATCH_EXACT','MATCH_FAMILY','MATCH_BASE_ONLY','MATCH_SUFFIX_DIFF','NO_MATCH','REFUSE') NULL,
    extracted_string varchar(255)  NULL,
    extraction_method varchar(40)  NULL,
    variant_match_basis varchar(255) NULL,
    is_official_source tinyint     NULL,
    trust_rule_version varchar(16) NULL,
    attempt_count  smallint unsigned NOT NULL DEFAULT 1,
    checked_at     datetime        NULL,
    note           varchar(255)    NULL,
    dedup_key      char(64) AS (SHA2(CONCAT_WS('|', source_type,
                       COALESCE(RTRIM(document_hash), source_url, ''),
                       COALESCE(candidate_id, 0), result), 256)) PERSISTENT,
    PRIMARY KEY (id),
    UNIQUE KEY uq_evd_eval_dedup (evaluation_id, dedup_key),
    UNIQUE KEY uq_evd_id_eval (id, evaluation_id),
    UNIQUE KEY uq_evd_id_identity (id, identity_id),
    UNIQUE KEY uq_evd_id_candidate (id, candidate_id),
    KEY ix_evd_identity_checked (identity_id, checked_at),
    KEY ix_evd_hash (document_hash),
    KEY ix_evd_url (source_url(191)),
    KEY ix_evd_hash_identity (document_hash, identity_id, result),
    CONSTRAINT fk_evd_evaluation FOREIGN KEY (evaluation_id, identity_id)
        REFERENCES product_identity_evaluations (id, identity_id) ON DELETE RESTRICT,
    CONSTRAINT fk_evd_discovery FOREIGN KEY (discovery_evidence_id, evaluation_id)
        REFERENCES product_identity_evidence (id, evaluation_id) ON DELETE RESTRICT,
    CONSTRAINT ck_evd_match_kind CHECK ((candidate_id IS NOT NULL) = (match_kind IS NOT NULL)),
    CONSTRAINT ck_evd_polarity CHECK (polarity IS NULL OR candidate_id IS NOT NULL),
    CONSTRAINT ck_evd_nomatch CHECK (match_kind <> 'NO_MATCH' OR polarity IS NULL OR polarity = 'AGAINST'),
    CONSTRAINT ck_evd_tier CHECK (result = 'FOUND' OR tier IS NULL),
    CONSTRAINT ck_evd_not_attempted CHECK ((result = 'NOT_ATTEMPTED') = (checked_at IS NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;

-- ---------- A7 product_identity_decisions ----------
CREATE TABLE IF NOT EXISTS product_identity_decisions (
    id             bigint unsigned NOT NULL AUTO_INCREMENT,
    identity_id    bigint unsigned NOT NULL,
    action         enum('ACCEPT_CANDIDATE','SET_CODE','MARK_NO_MPN','CONFIRM_OWN_ROLE','REJECT_CANDIDATE','REOPEN') NOT NULL,
    value          varchar(64)     NULL,
    candidate_id   bigint unsigned NULL,
    evidence_id    bigint unsigned NULL,
    manufacturer_id bigint unsigned NULL,
    is_own_code    tinyint         NOT NULL DEFAULT 0,
    decided_by     varchar(64)     NOT NULL,
    decided_at     datetime        NOT NULL,
    decided_on_fingerprint char(64) NOT NULL,
    decided_on_rules varchar(64)   NOT NULL,
    decided_on_revision int unsigned NOT NULL,
    decided_on_evaluation_id bigint unsigned NOT NULL,
    evidence_snapshot_json json    NOT NULL,
    status         enum('ACTIVE','SUPERSEDED_PENDING_REVIEW','REPLACED','REVOKED','RECORDED') NOT NULL,
    status_at      datetime        NOT NULL,
    status_reason  varchar(40)     NULL,
    superseded_by_evaluation_id bigint unsigned NULL,
    replaced_by_decision_id bigint unsigned NULL,
    revoked_by_decision_id bigint unsigned NULL,
    note           text            NULL,
    active_key     varchar(48) AS (IF(status = 'ACTIVE',
                       CONCAT(identity_id, ':', IF(action = 'CONFIRM_OWN_ROLE', 'ROLE', 'CODE')),
                       NULL)) PERSISTENT,
    PRIMARY KEY (id),
    UNIQUE KEY uq_dec_active (active_key),
    UNIQUE KEY uq_dec_id_identity (id, identity_id),
    KEY ix_dec_identity_action_status (identity_id, action, status),
    CONSTRAINT fk_dec_identity FOREIGN KEY (identity_id)
        REFERENCES product_identity (id) ON DELETE RESTRICT,
    CONSTRAINT fk_dec_candidate FOREIGN KEY (candidate_id, identity_id)
        REFERENCES product_identity_candidates (id, identity_id) ON DELETE RESTRICT,
    CONSTRAINT fk_dec_evidence FOREIGN KEY (evidence_id, identity_id)
        REFERENCES product_identity_evidence (id, identity_id) ON DELETE RESTRICT,
    CONSTRAINT fk_dec_superseded_by FOREIGN KEY (superseded_by_evaluation_id, identity_id)
        REFERENCES product_identity_evaluations (id, identity_id) ON DELETE RESTRICT,
    CONSTRAINT fk_dec_replaced_by FOREIGN KEY (replaced_by_decision_id, identity_id)
        REFERENCES product_identity_decisions (id, identity_id) ON DELETE RESTRICT,
    CONSTRAINT fk_dec_revoked_by FOREIGN KEY (revoked_by_decision_id, identity_id)
        REFERENCES product_identity_decisions (id, identity_id) ON DELETE RESTRICT,
    CONSTRAINT fk_dec_manufacturer FOREIGN KEY (manufacturer_id)
        REFERENCES manufacturers (id) ON DELETE RESTRICT,
    CONSTRAINT ck_dec_event CHECK ((action IN ('REJECT_CANDIDATE','REOPEN')) = (status = 'RECORDED')),
    CONSTRAINT ck_dec_superseded CHECK
        ((status = 'SUPERSEDED_PENDING_REVIEW') <= (superseded_by_evaluation_id IS NOT NULL)),
    CONSTRAINT ck_dec_replaced CHECK ((replaced_by_decision_id IS NOT NULL) <= (status = 'REPLACED')),
    CONSTRAINT ck_dec_revoked CHECK ((status = 'REVOKED') <= (revoked_by_decision_id IS NOT NULL)),
    CONSTRAINT ck_dec_candidate CHECK ((action IN ('ACCEPT_CANDIDATE','REJECT_CANDIDATE')) <= (candidate_id IS NOT NULL)),
    CONSTRAINT ck_dec_value CHECK ((action IN ('ACCEPT_CANDIDATE','SET_CODE')) = (value IS NOT NULL)),
    CONSTRAINT ck_dec_evidence_pair CHECK (evidence_id IS NULL OR candidate_id IS NOT NULL),
    CONSTRAINT ck_dec_role_manufacturer CHECK ((action = 'CONFIRM_OWN_ROLE') = (manufacturer_id IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 ROW_FORMAT=DYNAMIC;
