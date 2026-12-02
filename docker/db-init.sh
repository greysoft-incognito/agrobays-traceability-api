#!/bin/sh
# Creates the non-superuser application role and the traceability database on first start.
set -e

password=$(printf %s "$APP_DB_PASSWORD" | sed "s/'/''/g")

psql -v ON_ERROR_STOP=1 -U "$POSTGRES_USER" -d postgres -v app_password="'$password'" -f /provision.sql
