<?php

namespace App\Http\Resources;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin Tenant
 */
class TenantResource extends JsonResource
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
            'commodity' => $this->settings->get('commodity'),
            'active_profile' => $this->settings->get('active_profile'),
        ];
    }
}
