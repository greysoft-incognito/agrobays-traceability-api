-- Run once per environment as a superuser. The application role is deliberately not a
-- superuser and cannot bypass row-level security, so tenant isolation is enforced for it.
--   psql -v app_password="'secret'" -f scripts/db/provision.sql
CREATE ROLE traceability LOGIN PASSWORD :app_password NOSUPERUSER NOBYPASSRLS NOCREATEROLE;
CREATE DATABASE traceability OWNER traceability;
CREATE DATABASE traceability_test OWNER traceability;

\c traceability
CREATE EXTENSION IF NOT EXISTS postgis;

\c traceability_test
CREATE EXTENSION IF NOT EXISTS postgis;
