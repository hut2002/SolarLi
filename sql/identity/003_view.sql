-- =====================================================================
-- 003_view.sql — MPN / PRODUCT IDENTITY, FAZA C (kolejka jako odczyt)
-- =====================================================================
-- Uruchamiane PO 001 + 002. v_identity_review_queue: jeden wiersz per glowa
-- w stanie AUTO_CANDIDATE|REVIEW|UNKNOWN (PENDING/REJECTED/ACCEPTED/NO_MPN
-- poza kolejka). Kontrakt kolumn: plan v1 sekcja 3.3 (C).
--
-- SQL SECURITY INVOKER (NOTE-6: brak zaleznosci od konta DEFINER).
-- CREATE OR REPLACE VIEW -> idempotencja (rerun bez zmian).
--
-- Zrodla pol potwierdzone LIVE kodem (nie zgadywane):
--   product_name = products.name (kolumna istnieje: cron/products_enrich_
--     attributes.php, cron/shoper_build_products.php). Plan pisal "raw_json"
--     opisowo; realna kolumna products.name jest zrodlem i unika zgadywania
--     sciezki JSON. DELTA plan-vs-kod, jawna (nie po cichu).
--   product_url = input_snapshot_json '$.product_page_url'
--     (IdentityFingerprint::FIELDS). Ksztalt input_snapshot_json ustala pozniej
--     kod publikacji (S6 publish) -> dokladna sciezka JSON = DEFERRED do
--     runtime contract testu; idiom JSON_UNQUOTE(JSON_EXTRACT(...)) jak
--     scripts/manual/backfill_allegro_category.php.
--
-- Kolejnosc w JSON_ARRAYAGG: MariaDB 11.4 wspiera `ORDER BY` wewnatrz
--   JSON_ARRAYAGG (od 10.5). decision_history uzywa `ORDER BY dh.id`, wiec
--   historia decyzji jest deterministycznie rosnaca po id — bez polegania na
--   kolejnosci skanu. Pozostale agregaty (candidate_code, evidence,
--   search_attempts, pending_sources) sa zbiorami bez kontraktu kolejnosci;
--   konsument sortuje je po wlasnych polach. Runtime na LIVE = DEFERRED do E2.
-- =====================================================================

CREATE OR REPLACE
    SQL SECURITY INVOKER
VIEW v_identity_review_queue AS
SELECT
    h.id                   AS identity_id,
    h.product_id           AS product_id,
    h.supplier_id          AS supplier_id,
    h.source_product_ref   AS source_product_ref,
    p.name                 AS product_name,
    JSON_UNQUOTE(JSON_EXTRACT(e.input_snapshot_json, '$.product_page_url')) AS product_url,
    h.identity_class       AS identity_class,
    h.manufacturer_type    AS manufacturer_type,
    m.canonical_name       AS manufacturer_name,
    h.verification_status  AS verification_status,
    h.reason_code          AS reason_for_review,
    h.suggested_action     AS suggested_action,
    h.confidence           AS confidence,
    h.rules_version        AS rules_version,
    h.revision             AS revision,
    h.identity_fingerprint AS identity_fingerprint,
    h.last_evaluation_id   AS last_evaluation_id,
    h.last_evaluated_at    AS last_evaluated_at,
    h.retry_after_signal   AS retry_after_signal,
    h.freshness_checked_at AS freshness_checked_at,
    e.triage               AS last_triage,
    COALESCE(
        (SELECT JSON_ARRAYAGG(JSON_OBJECT(
                    'display',          c.candidate_code,
                    'candidate_source', c.candidate_source,
                    'confidence',       c.confidence,
                    'status',           c.status,
                    'rejection_reason', c.rejection_reason,
                    'designation_role', c.designation_role))
           FROM product_identity_candidates c
          WHERE c.evaluation_id = h.last_evaluation_id),
        JSON_ARRAY('none')
    )                      AS candidate_code,
    (SELECT JSON_ARRAYAGG(JSON_OBJECT(
                'source_type',         ev.source_type,
                'match_kind',          ev.match_kind,
                'tier',                ev.tier,
                'polarity',            ev.polarity,
                'candidate_id',        ev.candidate_id,
                'extracted_string',    ev.extracted_string,
                'variant_match_basis', ev.variant_match_basis))
       FROM product_identity_evidence ev
      WHERE ev.evaluation_id = h.last_evaluation_id
        AND ev.candidate_id IS NOT NULL
        AND ev.tier IS NOT NULL)      AS evidence,
    (SELECT JSON_ARRAYAGG(JSON_OBJECT(
                'source_type',   sa.source_type,
                'source_url',    sa.source_url,
                'final_url',     sa.final_url,
                'result',        sa.result,
                'checked_at',    sa.checked_at,
                'attempt_count', sa.attempt_count,
                'note',          sa.note))
       FROM product_identity_evidence sa
      WHERE sa.evaluation_id = h.last_evaluation_id
        AND sa.candidate_id IS NULL
        AND sa.result <> 'NOT_ATTEMPTED') AS search_attempts,
    (SELECT JSON_ARRAYAGG(JSON_OBJECT(
                'source_type', ps.source_type,
                'source_url',  ps.source_url))
       FROM product_identity_evidence ps
      WHERE ps.evaluation_id = h.last_evaluation_id
        AND ps.candidate_id IS NULL
        AND ps.result = 'NOT_ATTEMPTED')  AS pending_sources,
    (SELECT JSON_OBJECT(
                'value',                  d.value,
                'decided_at',             d.decided_at,
                'decided_on_fingerprint', d.decided_on_fingerprint,
                'decided_on_rules',       d.decided_on_rules,
                'status',                 d.status)
       FROM product_identity_decisions d
      WHERE d.identity_id = h.id
      ORDER BY d.id DESC
      LIMIT 1)                          AS previous_operator_decision,
    (SELECT JSON_ARRAYAGG(JSON_OBJECT(
                'id',            dh.id,
                'action',        dh.action,
                'value',         dh.value,
                'status',        dh.status,
                'status_reason', dh.status_reason,
                'decided_by',    dh.decided_by,
                'decided_at',    dh.decided_at)
                ORDER BY dh.id)
       FROM product_identity_decisions dh
      WHERE dh.identity_id = h.id)       AS decision_history
FROM product_identity h
LEFT JOIN products p                     ON p.id = h.product_id
LEFT JOIN product_identity_evaluations e ON e.id = h.last_evaluation_id
LEFT JOIN manufacturers m                ON m.id = h.manufacturer_id
WHERE h.verification_status IN ('AUTO_CANDIDATE','REVIEW','UNKNOWN');
