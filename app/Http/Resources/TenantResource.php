<?php

namespace App\Http\Resources;

use App\Core\Tenancy\Models\Tenant;
use App\Profiles\ProfileCatalog;
use Illuminate\Http\Request;

/**
 * @mixin Tenant
 */
class TenantResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $profile = $this->settings->get('active_profile');

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'status' => $this->status,
            'commodity' => $this->settings->get('commodity'),
            /** Name of the destination profile this workspace checks batches against. */
            'active_profile' => $profile ? (collect(app(ProfileCatalog::class)->entries())->firstWhere('slug', $profile)?->name ?? $profile) : null,
        ];
    }
}
