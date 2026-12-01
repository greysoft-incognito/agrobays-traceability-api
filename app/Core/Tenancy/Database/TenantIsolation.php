<?php

namespace App\Core\Tenancy\Database;

use App\Core\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Applies and removes the row-level security policy that confines a table to the active tenant.
 */
class TenantIsolation
{
    public const POLICY = 'tenant_isolation';

    public static function enable(string $table): void
    {
        $predicate = sprintf(
            "tenant_id = nullif(current_setting('%s', true), '')::uuid",
            TenantContext::SETTING
        );

        DB::statement("alter table {$table} enable row level security");
        DB::statement("alter table {$table} force row level security");
        DB::statement(sprintf(
            'create policy %s on %s using (%s) with check (%s)',
            self::POLICY,
            $table,
            $predicate,
            $predicate
        ));
    }

    public static function disable(string $table): void
    {
        DB::statement(sprintf('drop policy if exists %s on %s', self::POLICY, $table));
        DB::statement("alter table {$table} no force row level security");
        DB::statement("alter table {$table} disable row level security");
    }

    /**
     * Rejects UPDATE and DELETE on a table so its rows can only ever be appended.
     */
    public static function appendOnly(string $table): void
    {
        DB::unprepared(<<<SQL
            create or replace function forbid_mutation() returns trigger as \$\$
            begin
                raise exception '% is append-only', TG_TABLE_NAME using errcode = 'P0001';
            end;
            \$\$ language plpgsql;

            create trigger {$table}_append_only
                before update or delete on {$table}
                for each row execute function forbid_mutation();
            SQL);
    }
}
