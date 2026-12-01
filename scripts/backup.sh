#!/usr/bin/env bash
# Dumps the database and uploaded files into a dated folder and prunes old ones.
# Usage: scripts/backup.sh [target-dir] [days-to-keep]
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")/.." && pwd)"
TARGET="${1:-/var/backups/traceability}"
KEEP_DAYS="${2:-14}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
OUT="$TARGET/$STAMP"

env_value() {
    { grep -E "^$1=" "$APP_DIR/.env" || true; } | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'
}

export PGHOST="$(env_value DB_HOST)" PGPORT="$(env_value DB_PORT)" PGUSER="$(env_value DB_USERNAME)"
export PGPASSWORD="$(env_value DB_PASSWORD)"
SSLMODE="$(env_value DB_SSLMODE || true)"
[ -n "$SSLMODE" ] && export PGSSLMODE="$SSLMODE"
DATABASE="$(env_value DB_DATABASE)"

mkdir -p "$OUT"

pg_dump --format=custom --no-owner --exclude-table-data=public.spatial_ref_sys --file="$OUT/$DATABASE.dump" "$DATABASE"
tar -czf "$OUT/storage-app.tar.gz" -C "$APP_DIR/storage" app
git -C "$APP_DIR" rev-parse HEAD > "$OUT/commit"

pg_restore --list "$OUT/$DATABASE.dump" > /dev/null

find "$TARGET" -mindepth 1 -maxdepth 1 -type d -mtime +"$KEEP_DAYS" -exec rm -rf {} +

echo "$OUT"
