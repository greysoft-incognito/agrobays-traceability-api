# Agrobays Traceability API

Read README.md first: setup, contracts, tenancy and module layout.

- Core code (`App\Core`) never imports `App\Profiles`; profiles read the core only through `App\Trace`. Deptrac enforces it.
- Every tenant-owned table gets `tenant_id` plus `TenantIsolation::enable()` in its migration, and its model uses `BelongsToTenant`. Filtering is done by row-level security, not by query scopes.
- The `events` table is append-only. Corrections are new events with `supersedes`.
- Controllers return a laravel-resource-modifier resource or collection through `Provider::response()->success(...)`, except file downloads, streams and health checks.
- Destination-specific fields become data dictionary keys, never core columns.
- Paginate or batch every potentially unbounded query.
- Event payload changes go in a new schema version file under `schemas/events`, never an edit to a published one.
- Run `php artisan scramble:export` after changing routes or resources and commit `docs/openapi.json`.
