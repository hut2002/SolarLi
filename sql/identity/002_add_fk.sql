-- =====================================================================
-- 002_add_fk.sql — MPN / PRODUCT IDENTITY, FAZA B (FK tworzace cykle)
-- =====================================================================
-- Uruchamiane PO 001_create_tables.sql. Dodaje wylacznie te FK, ktore
-- tworza cykle miedzy tabelami tozsamosci (nie da sie ich zdefiniowac
-- w CREATE TABLE, bo cel jeszcze nie istnieje). Kolejnosc B1..B9 = plan
-- v1 sekcja 3.2; rollback (900) usuwa w kolejnosci odwrotnej B9..B1.
--
-- MariaDB 11.4: skladnia `ADD CONSTRAINT ... FOREIGN KEY IF NOT EXISTS` jest
-- udokumentowana (ALTER TABLE, klauzula IF NOT EXISTS) i ma na celu rerun bez
-- bledu. NIE twierdzimy tu, ze idempotencja jest udowodniona: faktyczne
-- zachowanie rerunu (czy istniejacy FK jest pomijany bez bledu) = DEFERRED do
-- MariaDB runtime contract testu na LIVE DDL (E2/G3) — patrz
-- identity_schema_check.php. Kazdy FK po (kolumny) -> (id, <klucz>) opiera sie
-- na UNIQUE zdefiniowanym w 001 (uq_*_id_*). ON DELETE RESTRICT (historia).
-- Wykonalnosc cykli FK potwierdza ten sam runtime contract test. DEFERRED tu.
-- =====================================================================

-- B1  evidence(candidate_id, evaluation_id) -> candidates(id, evaluation_id)
ALTER TABLE product_identity_evidence
    ADD CONSTRAINT fk_evd_candidate FOREIGN KEY IF NOT EXISTS (candidate_id, evaluation_id)
        REFERENCES product_identity_candidates (id, evaluation_id) ON DELETE RESTRICT;

-- B2  candidates(origin_evidence_id, evaluation_id) -> evidence(id, evaluation_id)   [cykl candidates<->evidence]
ALTER TABLE product_identity_candidates
    ADD CONSTRAINT fk_cand_origin FOREIGN KEY IF NOT EXISTS (origin_evidence_id, evaluation_id)
        REFERENCES product_identity_evidence (id, evaluation_id) ON DELETE RESTRICT;

-- B3  evaluations(selected_candidate_id, id) -> candidates(id, evaluation_id)        [cykl evaluations<->candidates]
ALTER TABLE product_identity_evaluations
    ADD CONSTRAINT fk_ev_selected_candidate FOREIGN KEY IF NOT EXISTS (selected_candidate_id, id)
        REFERENCES product_identity_candidates (id, evaluation_id) ON DELETE RESTRICT;

-- B4  evaluations(selected_evidence_id, id) -> evidence(id, evaluation_id)           [cykl evaluations<->evidence]
ALTER TABLE product_identity_evaluations
    ADD CONSTRAINT fk_ev_selected_evidence FOREIGN KEY IF NOT EXISTS (selected_evidence_id, id)
        REFERENCES product_identity_evidence (id, evaluation_id) ON DELETE RESTRICT;

-- B5  evaluations(selected_evidence_id, selected_candidate_id) -> evidence(id, candidate_id)
ALTER TABLE product_identity_evaluations
    ADD CONSTRAINT fk_ev_selected_pair FOREIGN KEY IF NOT EXISTS (selected_evidence_id, selected_candidate_id)
        REFERENCES product_identity_evidence (id, candidate_id) ON DELETE RESTRICT;

-- B6  product_identity(last_evaluation_id, id) -> evaluations(id, identity_id)        [cykl head<->evaluations]
ALTER TABLE product_identity
    ADD CONSTRAINT fk_pi_last_eval FOREIGN KEY IF NOT EXISTS (last_evaluation_id, id)
        REFERENCES product_identity_evaluations (id, identity_id) ON DELETE RESTRICT;

-- B7  product_identity(accepted_evidence_id, id) -> evidence(id, identity_id)         [cykl head<->evidence]
ALTER TABLE product_identity
    ADD CONSTRAINT fk_pi_accepted_evidence FOREIGN KEY IF NOT EXISTS (accepted_evidence_id, id)
        REFERENCES product_identity_evidence (id, identity_id) ON DELETE RESTRICT;

-- B8  product_identity(accepted_decision_id, id) -> decisions(id, identity_id)        [cykl head<->decisions]
ALTER TABLE product_identity
    ADD CONSTRAINT fk_pi_accepted_decision FOREIGN KEY IF NOT EXISTS (accepted_decision_id, id)
        REFERENCES product_identity_decisions (id, identity_id) ON DELETE RESTRICT;

-- B9  decisions(evidence_id, candidate_id) -> evidence(id, candidate_id)             [po evidence UNIQUE (id, candidate_id)]
ALTER TABLE product_identity_decisions
    ADD CONSTRAINT fk_dec_evidence_candidate FOREIGN KEY IF NOT EXISTS (evidence_id, candidate_id)
        REFERENCES product_identity_evidence (id, candidate_id) ON DELETE RESTRICT;
