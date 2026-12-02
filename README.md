# Agrobays Traceability API

The Laravel backend for the Agrobays Traceability platform: one commodity-agnostic core
(actors, origins, events, genealogy) with Destination Profiles as versioned packages that
only read from the core. Built on [toneflix/laravel-op](https://github.com/toneflix/laravel-op).

## Requirements

- PHP 8.3+ with `pdo_pgsql`, `bcmath`, `intl`, `gd`, `zip`
- PostgreSQL 16+ with PostGIS 3.4+
- Composer 2

## Setup

```bash
# As a Postgres superuser: creates the non-superuser app role, the database and PostGIS.
psql -U postgres -v app_password="'secret'" -f scripts/db/provision.sql
# Test database
psql -U postgres -v app_password="'secret'" -v db_name=traceability_test -f scripts/db/provision.sql

composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

The app role must not be a superuser or hold `BYPASSRLS`, otherwise row-level security
is skipped. A test asserts this.

For production, follow [docs/DEPLOY.md](docs/DEPLOY.md); day-to-day operations are in [docs/RUNBOOK.md](docs/RUNBOOK.md).

## Checks

```bash
php artisan test                    # uses the traceability_test database
vendor/bin/pint --test              # code style
vendor/bin/deptrac analyse          # module boundaries
php artisan scramble:export         # regenerate docs/openapi.json (CI fails if it drifts)
```

## Contracts

The API owns the contracts the web and field apps build against.

| Contract | Where |
| --- | --- |
| OpenAPI 3.1 | `docs/openapi.json` in this repo, `GET /docs/api.json`, browsable at `/docs/api` |
| Event envelope and payload JSON Schemas | `schemas/events/*.json`, `GET /api/v1/schemas/events` |
| Example event payloads | `schemas/events/examples/*.json` |

All endpoints live under `/api/v1`. JSON responses use laravel-op's envelope:

```json
{ "status": "success", "status_code": 200, "message": "…", "data": { } }
```

Paginated lists add `meta` (`current_page`, `last_page`, `per_page`, `total`, `from`, `to`).
Schemas are versioned by file name (`harvest.collected.v1.json`); a breaking change ships
as a new version beside the old one.

## Tenancy

Each client is a tenant. Every tenant-owned table carries `tenant_id` and a Postgres
row-level security policy keyed on the `app.tenant_id` session setting, which
`App\Core\Tenancy\TenantContext` sets per request (`tenant` middleware, `X-Tenant` header
or the user's current tenant). Queue jobs start and end with no tenant, so a
job that needs one sets it with `TenantContext::runAs()`. The setting lives on the database
session, so a connection pooler in front of Postgres must use session pooling, not transaction
pooling. Access levels (`producer`, `client_admin`, `buyer_auditor`,
`operator`) are spatie roles scoped to the tenant in teams mode. Platform admin roles live
in the Agrobays workspace (`Tenant::platform()`). Self sign-up through `/auth/register` is off unless a platform
admin turns on the `registration_open` setting (`/admin/configurations`); workspace admins add
members either way. Platform admins can also invite people while it is off (`/admin/invites`): by
email, or with codes that admit a set number of people until they expire. An invite may place the
person in a workspace at a given access level. `App\Services\Auth\SignupGate` decides who may sign up.
The invite email is the `signup_invite` message.

Two more settings bound the load one request can put on the server. `query_timeout`
(default 30 seconds, 0 for none) sets Postgres `statement_timeout` for each API request;
console commands and queued jobs run without it. `field_download_limit` (default 500)
caps the origins and the batches one field bootstrap returns.

Platform admins with `manage-workspaces` onboard a client with `POST /admin/workspaces`: the
tenant, a starter commodity from `config/commodity-templates.php` (`eggs`, `maize`) with its
dictionary keys, the profiles to enable (the first is active) and the first client admin, in
one transaction. Client admins change their own workspace through `PATCH /workspace`; managers
add and edit commodities and tenant-owned dictionary keys. Keys a profile owns change only with
a new profile version.

Billable usage is active field devices per month: a device counts once in a month when it
bootstraps or syncs (`device_months`). `php artisan usage:close` runs on the 1st and closes last
month into one `usage_statements` row per workspace, priced at the `billing_device_rate` and
`billing_currency` settings in force then, and raises
`App\Core\Metering\Events\UsageStatementClosed`. A billing integration listens for that event;
none ships. Client admins read `GET /usage`; platform admins read `GET /admin/usage?month=YYYY-MM`.

## Events and genealogy

`POST /api/v1/events` validates an envelope against the published schemas, stores it once
(resending an id returns the stored event; the same id with other data is a 409) and
projects it into batches and batch links in the same transaction
(`App\Core\Genealogy\Projection`). Unknown references and reused codes are rejected.
Quantity problems are not: the event is stored with status `flagged` and its `flags` say
what to review (`over_allocated`, `mass_balance_mismatch`, `quantity_mismatch`,
`unit_mismatch`, `unknown_grade`, `already_dispatched`, `fact_rejected`, `orphaned_batch`).

A correction is a new event whose `supersedes` names the current version of the event it
fixes, either `entry.corrected` or an event of the same type. The old event's links are
replaced; batches it created that already moved on are kept and flagged.

Trace shares (`App\Trace\Genealogy\GenealogyQuery`): backward, a parent accounts for its
link quantity over everything that went into the child; forward, a child receives its link
quantity over the parent's quantity. Shares multiply along a path and add across paths. The walk goes
one level at a time, adding up shares per batch before going further, so re-blended lots cost
one query per level rather than one row per path. It stops at 32 levels or 20,000 batches.

## Access and privacy

`App\Core\Access\Enums\Disclosure` decides what a viewer sees: client admins and operators
see names and identities, other members see pseudonyms (no origin names, no raw event payloads,
no facts about actors), and the public crate page
(`GET /api/v1/public/crates/{code}`, no sign-in) shows a farm's name only when its actor has
`discloses_name_publicly`. The public page serves workspaces whose settings have
`public_lookup: true`; `public_codes` maps crate codes to their workspace.

Identity, genealogy, trace and public reads and member changes are written to the
append-only `access_logs` table (`GET /api/v1/access-logs`).

## Field sync

The field app works offline and syncs in two calls:

- `GET /api/v1/sync/bootstrap` returns what the app caches: its actor, the commodity, dictionary keys, origins, open batches with what is left of them, suggested tasks and buyers. Pass the last `cursor` as `since` to get only the origins and batches that changed after it.
- `POST /api/v1/events/sync` takes up to 100 queued events. It records them in order and returns `accepted`, `flagged`, `duplicate` or `rejected` for each one, so one bad entry never blocks the rest. Send `queued`, the number of events still on the phone after the push, so the command center can show what is waiting to sync.

Each device gets its own blocks of codes from the workspace sequences (`label_ranges` in the bootstrap). A device gets a new block once its user has spent three quarters of the current one. `POST /api/v1/label-codes/reserve` reserves crate label codes for a print run. An `origin.registered` event from the field creates the origin. The origin's owner is the producer named in the event, or else the person who captured it.

## Profiles and documents

A destination profile version (`App\Profiles`) is a contract, a list of requirements and the
document it issues. `php artisan profiles:publish` records new versions in `profile_versions`
and fails if a published version's contract or rules changed; changes ship as a new version.
A workspace checks batches against the profile in its `active_profile` setting.

`POST /api/v1/validation-runs` freezes the batch's upstream lineage into a snapshot
(`App\Trace\Assurance\LineageSnapshotBuilder`), checks each requirement and stores the run
with the snapshot and its SHA-256. Gaps name the batch, origin or actor to fix.
`links.balanced` reads the quantity flags on current events that made or drew from a batch
on the path. `GET /api/v1/validation-runs/lots` checks graded lots as they stand without
storing anything.

`POST /api/v1/documents` issues a certificate from the latest run of a batch when every
requirement was met. Its content is built from the run's snapshot and numbered per workspace
and year (`DMC-2026-000001`). The JSON download is the content in canonical form, so its
SHA-256 equals `content_hash`; the PDF prints both hashes. Runs and documents are append-only.

The snapshot also carries the current events on the path (effective type and payload, with
every batch they touched), the sites they happened at, the current dictionary facts about the
path's actors, origins, batches and sites, and each origin's GeoJSON geometry and area. A
profile that implements `IssuesPackage` stores a data package under `package` in the document
content and renders extra download formats from it (`downloads` on a document lists them). A
profile that implements `DeclaresDictionaryKeys` names the facts it reads; `php artisan
profiles:enable {workspace} {profile} [--active]` adds it to the workspace's `enabled_profiles`
and creates those keys, owned by the profile. `active_profile` stays the default for lot checks.

## Templates

Wording that platform admins may replace lives in `config/content-templates.php`: the
document PDF (issuer line, footer, verify heading, logo) and the public crate page copy. An
admin's text and images are stored in `content_templates` and read through
`App\Support\Templates\ContentTemplates`; resetting deletes them and the defaults return.
`/api/v1/admin/templates` edits them (permission `content-templates`), and
`GET /api/v1/public/templates/{key}` serves the text of templates marked `public`. Email and
SMS wording stays in `config/messages.php`, edited at `/api/v1/admin/configurations/notifications/templates`.

## Filing with authorities

A profile that implements `SubmitsDocuments` names a filing pathway, and a `SubmissionAdapter`
registered in `SubmissionAdapters` sends its documents to the authority. Each workspace stores
its own encrypted credentials per pathway (`submission_credentials`). `DocumentSubmitter` queues
a filing (`submissions`), the queue sends it once, and `submissions:check` collects the
authority's reference numbers hourly. EU Deforestation files with TRACES; setup is in
[docs/submissions/eu-traces.md](docs/submissions/eu-traces.md).

## Module layout

| Namespace | Holds | May depend on |
| --- | --- | --- |
| `App\Core` | Tenancy, event capture, registries, genealogy | Platform, Support |
| `App\Trace` | Read-only Trace API over the core | Core |
| `App\Profiles` | Destination Profiles, validation, documents | Trace |
| `App\Http` | Controllers, middleware, resources | anything |

Deptrac enforces this in CI. laravel-op's payment processors and wallets are present but
not routed.
