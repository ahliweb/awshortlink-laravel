-- 0001_roles.sql: PostgreSQL-only least-privilege role separation (ADR-0005, ADR-0007 DES-010, #38)
-- Executed by operator / database provisioning identity before schema migrations.

DO $$
BEGIN
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_owner') THEN
        CREATE ROLE awshortlink_owner NOLOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_migrator') THEN
        CREATE ROLE awshortlink_migrator LOGIN PASSWORD 'awshortlink_migrator_pw' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;
    GRANT awshortlink_owner TO awshortlink_migrator;

    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_app') THEN
        CREATE ROLE awshortlink_app LOGIN PASSWORD 'awshortlink_app_pw' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_resolver') THEN
        CREATE ROLE awshortlink_resolver LOGIN PASSWORD 'awshortlink_resolver_pw' NOSUPERUSER NOCREATEDB NOCREATEROLE NOBYPASSRLS;
    END IF;

    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'awshortlink_backup') THEN
        CREATE ROLE awshortlink_backup LOGIN PASSWORD 'awshortlink_backup_pw' NOSUPERUSER NOCREATEDB NOCREATEROLE BYPASSRLS;
    END IF;
END
$$;

CREATE SCHEMA IF NOT EXISTS shortlink AUTHORIZATION awshortlink_owner;

REVOKE ALL ON SCHEMA public FROM PUBLIC;
GRANT USAGE ON SCHEMA shortlink TO awshortlink_app, awshortlink_resolver, awshortlink_backup, awshortlink_migrator;

ALTER ROLE awshortlink_app SET search_path = shortlink;
ALTER ROLE awshortlink_resolver SET search_path = shortlink;
ALTER ROLE awshortlink_migrator SET search_path = shortlink;
ALTER ROLE awshortlink_backup SET search_path = shortlink;

