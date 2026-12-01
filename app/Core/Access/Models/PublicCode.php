<?php

namespace App\Core\Access\Models;

use App\Core\Tenancy\Enums\TenantStatus;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A label code that can be looked up anonymously, and the tenant it belongs to.
 *
 * @property string $code
 * @property string $tenant_id
 * @property string $batch_id
 */
class PublicCode extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected $fillable = ['code', 'tenant_id', 'batch_id'];

    /**
     * Entries for a code in active workspaces that publish crate lookups, optionally in one workspace.
     */
    public function scopePublished(Builder $query, string $code, ?string $tenantSlug = null): void
    {
        $query->where('code', strtoupper($code))
            ->whereHas('tenant', fn (Builder $tenant) => $tenant
                ->where('status', TenantStatus::ACTIVE)
                ->where('settings->public_lookup', true)
                ->when($tenantSlug, fn (Builder $tenant) => $tenant->where('slug', $tenantSlug)));
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
