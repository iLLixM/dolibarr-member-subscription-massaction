-- Disposable msm_ci database only. The PHP connection uses the non-owner below.
SELECT current_database() = 'msm_ci' AS ci_database \gset
\if :ci_database
\else
    \quit 3
\endif
CREATE ROLE msm_ci_app LOGIN PASSWORD 'local-ci-application' NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS;
CREATE SCHEMA msm_ci_scope;
GRANT USAGE ON SCHEMA msm_ci_scope TO msm_ci_app;
ALTER ROLE msm_ci_app SET search_path = msm_ci_scope;
REVOKE ALL ON DATABASE msm_ci FROM PUBLIC;
GRANT CONNECT ON DATABASE msm_ci TO msm_ci_app;
CREATE TABLE msm_ci_scope.fixture_identity (name text NOT NULL);
INSERT INTO msm_ci_scope.fixture_identity VALUES ('ap02002-disposable');
CREATE TABLE msm_ci_scope.llx_adherent (rowid integer PRIMARY KEY, fk_adherent_type integer, fk_soc integer, datefin timestamp);
CREATE TABLE msm_ci_scope.llx_adherent_type (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_subscription (rowid integer PRIMARY KEY, fk_adherent integer, fk_type integer,
    subscription numeric, dateadh timestamp, datef timestamp, note text);
CREATE TABLE msm_ci_scope.llx_const (
    name text NOT NULL, entity integer NOT NULL, value text,
    type text, visible integer, note text, tms timestamp DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (name, entity)
);
CREATE TABLE msm_ci_scope.llx_deferred (
    rowid integer PRIMARY KEY,
    subscription_id integer REFERENCES msm_ci_scope.llx_subscription DEFERRABLE INITIALLY DEFERRED
);
CREATE UNLOGGED TABLE msm_ci_scope.llx_unlogged (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_societe (rowid integer PRIMARY KEY, entity integer, client integer);
CREATE TABLE msm_ci_scope.llx_facture (rowid integer PRIMARY KEY, entity integer, fk_soc integer, type integer,
    fk_statut integer, paye integer, total_ttc numeric, ref text, datef date, fk_cond_reglement integer,
    fk_mode_reglement integer, fk_account integer, multicurrency_code text);
CREATE TABLE msm_ci_scope.llx_facturedet (fk_facture integer, qty numeric, total_ttc numeric, description text,
    fk_product integer, product_type integer, tva_tx numeric, date_start timestamp, date_end timestamp);
CREATE TABLE msm_ci_scope.llx_element_element (sourcetype text, targettype text, fk_source integer, fk_target integer);
CREATE TABLE msm_ci_scope.llx_actioncomm (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_actioncomm_resources (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_ecm_files (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_societe_extrafields (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_socpeople (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_socpeople_extrafields (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_societe_commerciaux (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_facture_extrafields (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_facturedet_extrafields (rowid integer PRIMARY KEY);
INSERT INTO msm_ci_scope.llx_adherent_type VALUES (2);
INSERT INTO msm_ci_scope.llx_societe VALUES (31,1,1);
INSERT INTO msm_ci_scope.llx_adherent VALUES (1,2,31,NULL),(2,2,NULL,NULL),(3,2,NULL,NULL),(4,2,NULL,NULL),(5,2,NULL,NULL);
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA msm_ci_scope TO msm_ci_app;
