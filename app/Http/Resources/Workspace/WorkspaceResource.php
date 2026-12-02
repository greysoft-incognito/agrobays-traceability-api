<?php

namespace App\Http\Resources\Workspace;

use App\Core\Tenancy\Models\Tenant;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A client workspace with the settings its admins and the platform team manage.
 *
 * @mixin Tenant
 */
class WorkspaceResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'status' => $this->status,
            /** Starter commodity template the workspace was set up with. */
            'commodity' => $this->settings->get('commodity'),
            /** Slug of the profile lots are checked against by default. */
            'active_profile' => $this->settings->get('active_profile'),
            /** @var list<string> */
            'enabled_profiles' => collect($this->settings->get('enabled_profiles', []))
                ->push($this->settings->get('active_profile'))
                ->filter()
                ->unique()
                ->values()
                ->all(),
            /** Whether the storefront crate lookup answers for this workspace. */
            'public_lookup' => (bool) $this->settings->get('public_lookup', false),
            'created_at' => $this->created_at,
        ];
    }
}
