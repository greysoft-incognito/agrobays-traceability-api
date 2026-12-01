-- Run as a superuser once per database. The application role is deliberately not a
-- superuser and cannot bypass row-level security, so tenant isolation is enforced for it.
--   psql -v app_password="'secret'" -f scripts/db/provision.sql
--   psql -v app_password="'secret'" -v db_name=traceability_test -f scripts/db/provision.sql
\if :{?db_name}
\else
\set db_name traceability
\endif

SELECT format('CREATE ROLE traceability LOGIN PASSWORD %L NOSUPERUSER NOBYPASSRLS NOCREATEROLE', :app_password)
WHERE NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'traceability') \gexec

CREATE DATABASE :"db_name" OWNER traceability;

\c :"db_name"
CREATE EXTENSION IF NOT EXISTS postgis;
