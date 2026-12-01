<?php

namespace App\Http\Resources\Genealogy;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Projection\ProjectorRegistry;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin Event
 */
class EventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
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
            'payload' => $this->payload,
        ];
    }
}
