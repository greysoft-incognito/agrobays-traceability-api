<?php

namespace App\Core\Tenancy\Models;

use App\Core\Tenancy\Enums\TenantStatus;
use App\Models\User;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * A licensed client workspace. Every tenant-owned row carries its id and is isolated by row-level security.
 *
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property TenantStatus $status
 * @property Collection $settings
 */
#[UseFactory(TenantFactory::class)]
class Tenant extends Model
{
    use HasFactory;
    use HasUuids;

    /**
     * The Agrobays operator workspace, where platform-wide roles are held.
     */
    public const PLATFORM_SLUG = 'agrobays';

    protected $fillable = [
        'name',
        'slug',
        'status',
        'settings',
    ];

    protected $attributes = [
        'status' => 'active',
        'settings' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'status' => TenantStatus::class,
            'settings' => 'collection',
        ];
    }

    /**
     * Members are users holding any role scoped to this tenant.
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            config('permission.table_names.model_has_roles'),
            config('permission.column_names.team_foreign_key'),
            config('permission.column_names.model_morph_key'),
        )->wherePivot('model_type', (new User)->getMorphClass())->distinct();
    }

    /**
     * The Agrobays operator workspace, created on first use.
     */
    public static function platform(): self
    {
        return static::firstOrCreate(['slug' => self::PLATFORM_SLUG], ['name' => 'Agrobays', 'settings' => []]);
    }

    /**
     * Whether this workspace checks batches against the profile with this slug: its active
     * profile or one of its `enabled_profiles`.
     */
    public function enablesProfile(string $slug): bool
    {
        return $this->settings->get('active_profile') === $slug
            || in_array($slug, $this->settings->get('enabled_profiles', []), true);
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::ACTIVE;
    }
}
