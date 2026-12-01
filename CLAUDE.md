# Agrobays Traceability API

Read README.md first: setup, contracts, tenancy and module layout.

- Core code (`App\Core`) never imports `App\Profiles`; profiles read the core only through `App\Trace`. Deptrac enforces it.
- Every tenant-owned table gets `tenant_id` plus `TenantIsolation::enable()` in its migration, and its model uses `BelongsToTenant`. Filtering is done by row-level security, not by query scopes.
- The `events` table is append-only. Corrections are new events with `supersedes`.
- Controller methods return a laravel-resource-modifier resource or collection (extending `ApiResource` / `ApiCollection`) directly. Status and message go on the resource via `respond()`, extra top-level keys via `additional()`. Only file downloads, streams and health checks return anything else.
- Destination-specific fields become data dictionary keys, never core columns.
- Paginate or batch every potentially unbounded query.
- Event payload changes go in a new schema version file under `schemas/events`, never an edit to a published one.
- Run `php artisan scramble:export` after changing routes or resources and commit `docs/openapi.json`.
