# Deploying the Agrobays Traceability API

This guide covers a single production environment on a Linux server or VM with
PHP-FPM and nginx. The hosting provider and region are still open (see the build
plan). Pick a region that satisfies Nigeria's Data Protection Act 2023 for any
client whose data must stay in-country.

## What runs

| Process | Command | Notes |
| --- | --- | --- |
| Web | PHP-FPM behind nginx, document root `public/` | Serves `/api/v1`, `/docs/api`, `/up` |
| Queue worker | `php artisan queue:work --tries=3 --max-time=3600` | Sends SMS codes and other notifications and files regulator submissions. Field sync and document generation run in the request |
| Scheduler | `php artisan schedule:run` every minute (cron) | Prunes expired tokens daily, runs `ops:check` and `submissions:check` hourly and closes last month's usage on the 1st (see [RUNBOOK.md](RUNBOOK.md)) |
| Database | PostgreSQL 16+ with PostGIS 3.4+ | Managed service recommended, with point-in-time recovery |
| Redis (optional) | Cache, queue and session store | Use when running more than one web or worker instance |

## 1. Server requirements

- PHP 8.3+ with `pdo_pgsql`, `pgsql`, `bcmath`, `intl`, `gd`, `zip`, `mbstring`, `redis` (if using Redis)
- Outbound HTTPS to your SMS provider (KudiSMS or Twilio)

## 2. Provision the database

Run once per environment, as a Postgres superuser or the managed service's admin role:

```bash
psql "host=<db-host> user=<admin> dbname=postgres sslmode=require" \
  -v app_password="'<strong-password>'" \
  -f scripts/db/provision.sql
```

This creates:

- the `traceability` role: login, **not** a superuser, **no** `BYPASSRLS`
- the `traceability` database, owned by that role, with PostGIS enabled

The app must connect as this role. If it connects as a superuser or a role with
`BYPASSRLS`, Postgres skips row-level security and tenants are no longer isolated.
Check it with:

```sql
select rolsuper, rolbypassrls from pg_roles where rolname = 'traceability';  -- both false
```

On a managed service where `CREATE EXTENSION postgis` needs the admin role, run
that line as the admin before the first migration. The `enable_postgis` migration
skips the step when the extension already exists.

## 3. Environment

Copy `.env.example` to `.env` on the server and set at least:

| Key | Value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | Public base URL, e.g. `https://api.example.com` |
| `WEB_URL` | The web app's base URL, printed in verify links on certificates |
| `APP_KEY` | Generate once with `php artisan key:generate --show` (see the warning below) |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The `traceability` role and database |
| `DB_SSLMODE` | `require` when the database is remote |
| `QUEUE_CONNECTION` | `database` or `redis` |
| `CACHE_STORE`, `SESSION_DRIVER` | `database` or `redis` |
| `MAIL_*` | A real mailer for email codes and password resets |
| `ATTACHMENTS_DISK` | Disk for evidence photos and documents. `local` keeps them under `storage/app/tenants`; with several servers, use a private `s3` disk (`AWS_*`) |
| `SANCTUM_STATEFUL_DOMAINS` | The web app's domain, if it uses cookie auth |
| `TEMPLATES_DISK` | Disk for admin-uploaded template images such as the certificate logo; defaults to `FILESYSTEM_DISK` |
| `KUDISMS_API_KEY`, `KUDISMS_SENDER_ID` (or `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM`) | SMS for field sign-in codes |

> **Never change `APP_KEY` after go-live without a migration plan.** Actor identities
> (legal names, phones, ID documents) are encrypted with it, and actor phone lookups use
> an HMAC keyed by it. A new key makes existing identities unreadable. To rotate, put the
> old key in `APP_PREVIOUS_KEYS` and re-encrypt the identities before you remove it.

## 4. First deploy

```bash
git clone https://github.com/greysoft-incognito/agrobays-traceability-api.git /var/www/traceability-api
cd /var/www/traceability-api

composer install --no-dev --optimize-autoloader --no-interaction
cp .env.example .env              # then edit as above
php artisan key:generate          # first deploy only

php artisan migrate --force
php artisan profiles:publish
php artisan db:seed --force       # first deploy only: platform workspace, admin, egg pilot tenant
php artisan db:seed --class=ConfigurationSeeder --force

php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan event:cache
```

The seeder creates `admin@example.com` with the password `password`. Sign in and
change both straight away, or create your own super admin and remove that one.

Set the SMS channel for field sign-in in the runtime configuration (stored in the
`configurations` table through laravel-dbconfig): `prefered_sms_channel` is
`KUDISMS` or `TWILLIO`.

### With Docker

`compose.yaml` runs the same stack from one image: `api` (FrankenPHP on port 8080, set
`API_PORT` to publish another), `worker`, `scheduler` and `db` (PostGIS 16). Containers log to
stdout, and the image caches config, routes and events from `.env` each time one starts.

```bash
cp .env.example .env              # edit as above, plus DB_SUPERUSER_PASSWORD for the postgres superuser
docker compose run --rm --no-deps api php artisan key:generate --show   # put the value in .env as APP_KEY
docker compose up -d --build      # the db's first start creates the traceability role and database
docker compose exec api php artisan migrate --force
docker compose exec api php artisan profiles:publish
docker compose exec api php artisan db:seed --force       # first deploy only
docker compose exec api php artisan db:seed --class=ConfigurationSeeder --force
```

Compose sets `DB_HOST` and `DB_PORT`. `DB_PASSWORD` becomes the `traceability` role's
password on the database's first start only. Uploaded files live in the `storage` volume and
the database in `pgdata`. Later deploys: `docker compose up -d --build`, then the `migrate`,
`app:sync-roles` and `profiles:publish` steps below through `docker compose exec api`.

## 5. Web server

Use the standard Laravel nginx config with root `/var/www/traceability-api/public` and
`client_max_body_size 20m` for evidence uploads.

If a load balancer terminates TLS, add its address to `trustProxies(at: ...)` in
`bootstrap/app.php` so the app reads the `X-Forwarded-*` headers. URLs are generated as HTTPS when `APP_ENV=production`.

## 6. Queue worker and scheduler

`scripts/generate-supervisor-config.sh www-data 2 database` writes the Supervisor config
for the worker.

Cron for the deploy user:

```cron
* * * * * cd /var/www/traceability-api && php artisan schedule:run >> /dev/null 2>&1
```

## 7. Later deploys

```bash
cd /var/www/traceability-api
php artisan down --retry=30
git fetch origin && git checkout <release-tag-or-main>
composer install --no-dev --optimize-autoloader --no-interaction
php artisan migrate --force
php artisan app:sync-roles
php artisan profiles:publish
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan queue:restart
php artisan up
```

Do not run `db:seed` on later deploys, except when a release note asks for a specific seeder.

## 8. Checks after each deploy

- `GET /up` returns 200. It returns 500 while no profile version is published.
- `php artisan ops:check` passes.
- Before go-live, and after a release that changes capture, genealogy or profile rules: `php artisan pilot:rehearse` passes.
- `GET /api/v1/schemas/events` lists the event schemas.
- `GET /docs/api.json` matches `docs/openapi.json` at the deployed commit.
- A test sign-in works: `POST /api/v1/auth/login` for the web, and `POST /api/v1/auth/otp/request` for a field phone. Check that the SMS arrives.
- The worker is running: `supervisorctl status traceability-worker:*`.

## 9. Backups and recovery

- Turn on automated daily backups with point-in-time recovery on the database (at least 14 days). Without a managed database, use `scripts/backup.sh` (see [RUNBOOK.md](RUNBOOK.md#backups-without-managed-recovery)).
- Back up `storage/app` (uploaded evidence files) on the same schedule, or put uploads in object storage with versioning.
- Store `APP_KEY` separately from the database backup, in a secrets manager. A database backup can't be read without it.

The `events` and `facts` tables are append-only, and a trigger rejects UPDATE and
DELETE on them. Never fix production data by editing those rows. Record a
correction event instead.

## 10. Rolling back

Migrations only move forward. To roll back code, deploy the previous release
tag. Run `php artisan migrate:rollback` only when the release notes say the
migration can be reversed without losing data. Otherwise, restore the database
from the backup taken just before the deploy.
