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
CREATE TABLE msm_ci_scope.llx_adherent (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_adherent_type (rowid integer PRIMARY KEY);
CREATE TABLE msm_ci_scope.llx_subscription (rowid integer PRIMARY KEY);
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
GRANT SELECT, INSERT, UPDATE, DELETE ON ALL TABLES IN SCHEMA msm_ci_scope TO msm_ci_app;
