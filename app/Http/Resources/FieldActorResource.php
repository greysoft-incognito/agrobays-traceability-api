<?php

namespace App\Http\Resources;

use App\Core\Registry\Models\Actor;
use App\Core\Tenancy\TenantContext;
use App\Http\Resources\Registry\SiteResource;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * The actor record of the signed-in field user, as the field app caches it.
 *
 * @mixin Actor
 */
class FieldActorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $tenant = $this->tenant ?? app(TenantContext::class)->tenant();

        return [
            'id' => $this->id,
            'code' => $this->code,
            'name' => $this->user?->fullname,
            'type' => $this->type,
            'roles' => $this->roles,
            'tenant' => $tenant ? ['id' => $tenant->id, 'name' => $tenant->name] : null,
            'site' => $this->site ? new SiteResource($this->site) : null,
        ];
    }
}
