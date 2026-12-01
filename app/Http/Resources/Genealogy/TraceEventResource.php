<?php

namespace App\Http\Resources\Genealogy;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Projection\ProjectorRegistry;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * An event as a line in a batch's history.
 *
 * @mixin Event
 */
class TraceEventResource extends JsonResource
{
    /**
     * Minutes between capture and arrival after which an event counts as recorded offline.
     */
    public const OFFLINE_AFTER_MINUTES = 5;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $synced = $this->device_id !== null;

        return [
            'id' => $this->id,
            'type' => $this->type,
            'stage' => $this->stage,
            'summary' => app(ProjectorRegistry::class)->summary($this->resource),
            'status' => $this->status,
            'batch_code' => $request->route('batch')?->code,
            'occurred_at' => $this->occurred_at,
            'recorded_at' => $this->recorded_at,
            'synced_at' => $synced ? $this->recorded_at : null,
            'recorded_offline' => $synced && $this->occurred_at->diffInMinutes($this->recorded_at) > self::OFFLINE_AFTER_MINUTES,
            'in_progress' => false,
        ];
    }
}
