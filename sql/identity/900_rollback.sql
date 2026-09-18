-- =====================================================================
-- 900_rollback.sql — MPN / PRODUCT IDENTITY, pelny rollback schematu
-- =====================================================================
-- Odwraca 001 + 002 + 003. Kolejnosc: DROP VIEW -> DROP FK FAZY B (B9..B1,
-- odwrotnie do 002) -> DROP TABLE A7..A1 (dzieci przed rodzicami, wiec
-- pozostale FK FAZY A nie blokuja). Plan v1 sekcja 3.2 / 3.8.
--
-- BEZSTRATNY tylko na PUSTYCH tabelach (przed M1/M2/M5). Po zapisie danych
-- DROP = utrata historii tozsamosci -> wylacznie jawna decyzja operatora z
-- dumpem 7 tabel (bramka 8). Ten plik NIE jest wykonywany automatycznie.
--
-- RERUN-SAFE i ODPORNY NA CZESCIOWY 001: kazdy statement guardowany.
--   MariaDB 11.4: `ALTER TABLE IF EXISTS <t>` nie zglasza bledu, gdy tabela
--   nie istnieje (partial 001), a `DROP FOREIGN KEY IF EXISTS` nie zglasza
--   bledu, gdy FK nie istnieje (partial 002). Bez `IF EXISTS` po ALTER TABLE
--   rollback po czesciowym 001 padlby na pierwszej tabeli, ktorej nie ma.
--   DROP VIEW / DROP TABLE ... IF EXISTS -> tak samo bezbledny rerun.
-- =====================================================================

DROP VIEW IF EXISTS v_identity_review_queue;

-- FK FAZY B — kolejnosc odwrotna do 002 (B9..B1). ALTER TABLE IF EXISTS:
-- pomija tabele nieistniejaca po czesciowym 001, zamiast przerwac rollback.
ALTER TABLE IF EXISTS product_identity_decisions    DROP FOREIGN KEY IF EXISTS fk_dec_evidence_candidate; -- B9
ALTER TABLE IF EXISTS product_identity              DROP FOREIGN KEY IF EXISTS fk_pi_accepted_decision;    -- B8
ALTER TABLE IF EXISTS product_identity              DROP FOREIGN KEY IF EXISTS fk_pi_accepted_evidence;    -- B7
ALTER TABLE IF EXISTS product_identity              DROP FOREIGN KEY IF EXISTS fk_pi_last_eval;            -- B6
ALTER TABLE IF EXISTS product_identity_evaluations  DROP FOREIGN KEY IF EXISTS fk_ev_selected_pair;        -- B5
ALTER TABLE IF EXISTS product_identity_evaluations  DROP FOREIGN KEY IF EXISTS fk_ev_selected_evidence;    -- B4
ALTER TABLE IF EXISTS product_identity_evaluations  DROP FOREIGN KEY IF EXISTS fk_ev_selected_candidate;   -- B3
ALTER TABLE IF EXISTS product_identity_candidates   DROP FOREIGN KEY IF EXISTS fk_cand_origin;             -- B2
ALTER TABLE IF EXISTS product_identity_evidence     DROP FOREIGN KEY IF EXISTS fk_evd_candidate;           -- B1

-- Tabele — kolejnosc odwrotna do 001 (A7..A1); dzieci przed rodzicami
DROP TABLE IF EXISTS product_identity_decisions;     -- A7
DROP TABLE IF EXISTS product_identity_evidence;      -- A6
DROP TABLE IF EXISTS product_identity_candidates;    -- A5
DROP TABLE IF EXISTS product_identity_evaluations;   -- A4
DROP TABLE IF EXISTS product_identity;               -- A3
DROP TABLE IF EXISTS manufacturer_aliases;           -- A2
DROP TABLE IF EXISTS manufacturers;                  -- A1
