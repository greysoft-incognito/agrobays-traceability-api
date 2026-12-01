# Deploying the Agrobays Traceability API

This guide covers a single production environment on a Linux server or VM with
PHP-FPM and nginx. The hosting provider and region are still open (see the build
plan). Pick a region that satisfies Nigeria's Data Protection Act 2023 for any
client whose data must stay in-country.

## What runs

| Process | Command | Notes |
| --- | --- | --- |
| Web | PHP-FPM behind nginx, document root `public/` | Serves `/api/v1`, `/docs/api`, `/up` |
| Queue worker | `php artisan queue:work --tries=3 --max-time=3600` | Sends SMS codes and other notifications; later runs sync processing and document generation |
| Scheduler | `php artisan schedule:run` every minute (cron) | Prunes expired tokens daily |
| Database | PostgreSQL 16+ with PostGIS 3.4+ | Managed service recommended, with point-in-time recovery |
| Redis (optional) | Cache, queue and session store | Use when running more than one web or worker instance |

## 1. Server requirements

- PHP 8.3+ with `pdo_pgsql`, `pgsql`, `bcmath`, `intl`, `gd`, `zip`, `mbstring`, `redis` (if using Redis)
- Composer 2
- nginx (or another web server that can pass to PHP-FPM)
- Supervisor (or systemd) to keep the queue worker running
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

Tests never run on the server. They run on GitHub Actions on every push, which creates
its own throwaway database.

## 3. Environment

Copy `.env.example` to `.env` on the server and set at least:

| Key | Value |
| --- | --- |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_URL` | Public base URL, e.g. `https://api.example.com` |
| `APP_KEY` | Generate once with `php artisan key:generate --show` (see the warning below) |
| `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | The `traceability` role and database |
| `DB_SSLMODE` | `require` when the database is remote |
| `QUEUE_CONNECTION` | `database` or `redis` |
| `CACHE_STORE`, `SESSION_DRIVER` | `database` or `redis` |
| `MAIL_*` | A real mailer for email codes and password resets |
| `SANCTUM_STATEFUL_DOMAINS` | The web app's domain, if it uses cookie auth |
| `KUDISMS_API_KEY`, `KUDISMS_SENDER_ID` (or `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM`) | SMS for field sign-in codes |

Leave `PAYSTACK_*` and Stripe keys unset. Payments are out of scope and not routed.

> **Never change `APP_KEY` after go-live without a migration plan.** Actor identities
> (legal names, phones, ID documents) are encrypted with it, and actor phone lookups use
> an HMAC keyed by it. A new key makes existing identities unreadable. To rotate, put the
> old key in `APP_PREVIOUS_KEYS` and re-encrypt the identities before you remove it.

Keep `.env` out of the repository and readable only by the deploy user.

## 4. First deploy

```bash
git clone https://github.com/greysoft-incognito/agrobays-traceability-api.git /var/www/traceability-api
cd /var/www/traceability-api

composer install --no-dev --optimize-autoloader --no-interaction
cp .env.example .env              # then edit as above
php artisan key:generate          # first deploy only

php artisan migrate --force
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

## 5. Web server

Point nginx at `public/`:

```nginx
server {
    listen 443 ssl http2;
    server_name api.example.com;
    root /var/www/traceability-api/public;
    index index.php;

    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
    }
}
```

Terminate TLS at nginx or at the load balancer. If a load balancer terminates TLS,
add its address to `trustProxies(at: ...)` in `bootstrap/app.php` so the app reads the
`X-Forwarded-*` headers. URLs are generated as HTTPS when `APP_ENV=production`.

## 6. Queue worker and scheduler

Supervisor program (`/etc/supervisor/conf.d/traceability-worker.conf`):

```ini
[program:traceability-worker]
command=php /var/www/traceability-api/artisan queue:work --tries=3 --max-time=3600
user=www-data
numprocs=2
process_name=%(program_name)s_%(process_num)02d
autostart=true
autorestart=true
stopwaitsecs=3600
redirect_stderr=true
stdout_logfile=/var/www/traceability-api/storage/logs/worker.log
```

`scripts/generate-supervisor-config.sh www-data 2 database` writes a similar file.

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
php artisan config:cache && php artisan route:cache && php artisan event:cache
php artisan queue:restart
php artisan up
```

Do not run `db:seed` on later deploys, except when a release note asks for a specific seeder.

## 8. Checks after each deploy

- `GET /up` returns 200.
- `GET /api/v1/schemas/events` lists the event schemas.
- `GET /docs/api.json` matches `docs/openapi.json` at the deployed commit.
- A test sign-in works: `POST /api/v1/auth/login` for the web, and `POST /api/v1/auth/otp/request` for a field phone. Check that the SMS arrives.
- The worker is running: `supervisorctl status traceability-worker:*`.

## 9. Backups and recovery

- Turn on automated daily backups with point-in-time recovery on the database (at least 14 days).
- Back up `storage/app` (uploaded evidence files) on the same schedule, or put uploads in object storage with versioning.
- Store `APP_KEY` separately from the database backup, in a secrets manager. A database backup can't be read without it.
- Rehearse a restore into a staging database before the pilot goes live.

The `events` and `facts` tables are append-only, and a trigger rejects UPDATE and
DELETE on them. Never fix production data by editing those rows. Record a
correction event instead.

## 10. Rolling back

Migrations only move forward. To roll back code, deploy the previous release
tag. Run `php artisan migrate:rollback` only when the release notes say the
migration can be reversed without losing data. Otherwise, restore the database
from the backup taken just before the deploy.
