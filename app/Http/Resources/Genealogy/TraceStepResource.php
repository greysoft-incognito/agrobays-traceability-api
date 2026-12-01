<?php

namespace App\Http\Resources\Genealogy;

use App\Trace\Genealogy\TraceStep;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @property TraceStep $resource
 */
class TraceStepResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $batch = $this->resource->batch;

        return [
            'code' => $batch->code,
            'kind' => $batch->kind,
            'stage' => $batch->stage,
            'quantity' => $batch->quantity,
            'unit' => $batch->unit,
            'grade' => $batch->grade,
            'origin_id' => $batch->origin_id,
            'produced_at' => $batch->produced_at,
            /** Links between the traced batch and this one. */
            'depth' => $this->resource->depth,
            /** Fraction of the traced batch this batch accounts for (backward) or received (forward), 0 to 1. */
            'share' => $this->resource->share,
        ];
    }
}
