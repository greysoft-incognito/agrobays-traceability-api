<?php

namespace App\Http\Resources\Genealogy;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Projection\ProjectorRegistry;
use App\Core\Tenancy\TenantContext;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin Event
 */
class EventResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesIdentity = (bool) $request->user()?->seesIdentitiesIn(app(TenantContext::class)->tenant());

        return [
            'id' => $this->id,
            'type' => $this->type,
            'stage' => $this->stage,
            'schema_version' => $this->schema_version,
            'summary' => app(ProjectorRegistry::class)->summary($this->resource),
            'status' => $this->status,
            /** @var array<int, array{flag: string, detail: string}> */
            'flags' => $this->flags,
            'actor_id' => $this->actor_id,
            'device_id' => $this->device_id,
            'site_id' => $this->site_id,
            'occurred_at' => $this->occurred_at,
            'recorded_at' => $this->recorded_at,
            'supersedes' => $this->supersedes,
            'superseded_by' => $this->whenLoaded('supersededBy', fn () => $this->supersededBy?->id),
            /** The payload as captured, which can name farms and people. Null for members who see pseudonyms. */
            'payload' => $seesIdentity ? $this->payload : null,
        ];
    }
}
