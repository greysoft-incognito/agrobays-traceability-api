-- Run once per environment as a superuser. The application role is deliberately not a
-- superuser and cannot bypass row-level security, so tenant isolation is enforced for it.
--   psql -v app_password="'secret'" -f scripts/db/provision.sql
CREATE ROLE agrobays LOGIN PASSWORD :app_password NOSUPERUSER NOBYPASSRLS NOCREATEROLE;
CREATE DATABASE agrobays OWNER agrobays;
CREATE DATABASE agrobays_test OWNER agrobays;

\c agrobays
CREATE EXTENSION IF NOT EXISTS postgis;

\c agrobays_test
CREATE EXTENSION IF NOT EXISTS postgis;
