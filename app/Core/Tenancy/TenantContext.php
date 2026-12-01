<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Models\Tenant;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Holds the tenant the current request or job acts for, and mirrors it into the
 * database session so row-level security policies can enforce isolation.
 */
class TenantContext
{
    public const SETTING = 'app.tenant_id';

    protected ?Tenant $tenant = null;

    public function set(Tenant $tenant): void
    {
        $this->tenant = $tenant;

        DB::select('select set_config(?, ?, false)', [self::SETTING, $tenant->id]);
        setPermissionsTeamId($tenant->id);
    }

    public function clear(): void
    {
        $this->tenant = null;

        DB::select('select set_config(?, ?, false)', [self::SETTING, '']);
        setPermissionsTeamId(null);
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): ?string
    {
        return $this->tenant?->id;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    /**
     * Run a callback as the given tenant, restoring the previous context afterwards.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runAs(Tenant $tenant, Closure $callback): mixed
    {
        $previous = $this->tenant;

        $this->set($tenant);

        try {
            return $callback();
        } finally {
            $previous ? $this->set($previous) : $this->clear();
        }
    }
}
