<?php

namespace App\Core\Tenancy\Concerns;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Tenant membership for users. A user is a member of a tenant when they hold an
 * access-level role scoped to it (spatie permission teams mode).
 */
trait HasTenantMemberships
{
    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(
            Tenant::class,
            config('permission.table_names.model_has_roles'),
            config('permission.column_names.model_morph_key'),
            config('permission.column_names.team_foreign_key'),
        )->wherePivot('model_type', $this->getMorphClass())->distinct();
    }

    public function currentTenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'current_tenant_id');
    }

    public function joinTenant(Tenant $tenant, AccessLevel $level): static
    {
        $this->withinTenantRoles($tenant, fn () => $this->syncRoles([$level->value]));

        if (! $this->current_tenant_id) {
            $this->forceFill(['current_tenant_id' => $tenant->id])->save();
        }

        return $this;
    }

    public function leaveTenant(Tenant $tenant): static
    {
        $this->withinTenantRoles($tenant, fn () => $this->syncRoles([]));

        if ($this->current_tenant_id === $tenant->id) {
            $this->forceFill(['current_tenant_id' => null])->save();
        }

        return $this;
    }

    public function isMemberOf(Tenant $tenant): bool
    {
        return $this->tenants()->whereKey($tenant->id)->exists();
    }

    /**
     * Whether this member may see actor identities (legal names, phones) in a tenant.
     */
    public function seesIdentitiesIn(?Tenant $tenant): bool
    {
        return $tenant !== null && (bool) $this->accessLevelIn($tenant)?->seesIdentities();
    }

    /**
     * Whether this user holds a platform role in the Agrobays workspace.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->withinTenantRoles(
            Tenant::platform(),
            fn () => $this->hasAnyRole(config('permission-defs.platform_roles', []))
        );
    }

    public function accessLevelIn(Tenant $tenant): ?AccessLevel
    {
        return $this->withinTenantRoles(
            $tenant,
            fn () => $this->roles->pluck('name')
                ->map(fn (string $name) => AccessLevel::tryFrom($name))
                ->filter()
                ->first()
        );
    }

    /**
     * Run a role operation scoped to a tenant, then restore the previous team scope.
     */
    protected function withinTenantRoles(Tenant $tenant, \Closure $callback): mixed
    {
        $previous = getPermissionsTeamId();

        setPermissionsTeamId($tenant->id);
        $this->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $callback();
        } finally {
            setPermissionsTeamId($previous);
            $this->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
