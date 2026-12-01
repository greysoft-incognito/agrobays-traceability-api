<?php

namespace App\Http\Resources\Assurance;

use App\Core\Tenancy\TenantContext;
use App\Profiles\CatalogEntry;
use App\Trace\Assurance\ProfilePublisher;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A catalog profile and its standing in the current workspace.
 *
 * @mixin CatalogEntry
 */
class ProfileResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $latest = $this->latest;
        $version = $latest ? app(ProfilePublisher::class)->find($latest) : null;
        $status = match (true) {
            ! $version => 'planned',
            (bool) app(TenantContext::class)->tenant()?->enablesProfile($this->slug) => 'enabled',
            default => 'available',
        };

        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $status,
            'status_label' => match ($status) {
                'enabled' => __('Enabled'),
                'available' => __('Available'),
                'planned' => $this->plannedFor ?? __('Planned'),
            },
            'version_label' => $version
                ? __('v:version · published :date', ['version' => $version->version, 'date' => $version->published_at->isoFormat('D MMM YYYY')])
                : __('Not yet built'),
            'description' => $this->description,
            'latest_version_id' => $version?->id,
        ];
    }
}
