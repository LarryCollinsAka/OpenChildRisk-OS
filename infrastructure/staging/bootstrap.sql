-- One-time psql session as the cluster administrator on a fresh database.
\set ON_ERROR_STOP on
BEGIN;
DO $$
BEGIN
    IF current_database() <> 'ocr_staging' OR to_regclass('public.migrations') IS NOT NULL THEN
        RAISE EXCEPTION 'Expected a fresh ocr_staging database';
    END IF;
END $$;
CREATE EXTENSION IF NOT EXISTS postgis;
CREATE EXTENSION IF NOT EXISTS "uuid-ossp";
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE ROLE ocr_migrator LOGIN;
CREATE ROLE ocr_runtime LOGIN;
CREATE ROLE ocr_backup LOGIN;
REVOKE ALL ON DATABASE ocr_staging FROM PUBLIC;
GRANT CONNECT ON DATABASE ocr_staging TO ocr_migrator, ocr_runtime, ocr_backup;
REVOKE CREATE ON SCHEMA public FROM PUBLIC;
GRANT USAGE, CREATE ON SCHEMA public TO ocr_migrator;
GRANT USAGE ON SCHEMA public TO ocr_runtime, ocr_backup;
GRANT SELECT ON ALL TABLES IN SCHEMA public TO ocr_backup;
-- The PostGIS image preloads optional extensions with data included by pg_dump.
DO $$
BEGIN
    IF EXISTS (SELECT FROM pg_extension WHERE extname = 'postgis_tiger_geocoder') THEN
        GRANT USAGE ON SCHEMA tiger TO ocr_backup;
        GRANT SELECT ON tiger.geocode_settings, tiger.pagc_gaz, tiger.pagc_lex, tiger.pagc_rules TO ocr_backup;
    END IF;
    IF EXISTS (SELECT FROM pg_extension WHERE extname = 'postgis_topology') THEN
        GRANT USAGE ON SCHEMA topology TO ocr_backup;
        GRANT SELECT ON topology.topology, topology.layer TO ocr_backup;
        GRANT SELECT ON SEQUENCE topology.topology_id_seq TO ocr_backup;
    END IF;
END $$;
ALTER DEFAULT PRIVILEGES FOR ROLE ocr_migrator IN SCHEMA public
    GRANT SELECT ON TABLES TO ocr_backup;
ALTER DEFAULT PRIVILEGES FOR ROLE ocr_migrator IN SCHEMA public
    GRANT SELECT ON SEQUENCES TO ocr_backup;
ALTER ROLE ocr_backup SET default_transaction_read_only = on;
COMMIT;
-- Interactive psql prompts avoid putting credentials in SQL or command history.
SET password_encryption = 'scram-sha-256';
\password ocr_migrator
\password ocr_runtime
\password ocr_backup
