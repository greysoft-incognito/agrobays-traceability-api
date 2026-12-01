<?php

namespace App\Http\Resources\Registry;

use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\TenantContext;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin Origin
 */
class OriginResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesIdentity = (bool) $request->user()?->seesIdentitiesIn(app(TenantContext::class)->tenant());

        return [
            'id' => $this->id,
            'code' => $this->code,
            /** Null for members who see farms by pseudonym. */
            'name' => $seesIdentity ? $this->name : null,
            'kind' => $this->kind,
            'actor_id' => $this->actor_id,
            'site_id' => $this->site_id,
            /**
             * GeoJSON Point or Polygon in WGS84, exactly as captured.
             *
             * @var array{type: 'Point'|'Polygon', coordinates: array<int, mixed>}
             */
            'geometry' => $this->geometry,
            'accuracy_m' => $this->accuracy_m,
            'capture_method' => $this->capture_method,
            /** Plot area in hectares, for polygons only. */
            'area_ha' => $this->area_ha,
            'actor' => new ActorResource($this->whenLoaded('actor')),
            'created_at' => $this->created_at,
        ];
    }
}
