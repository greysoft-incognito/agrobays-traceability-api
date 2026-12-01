<?php

namespace App\Http\Resources\Genealogy;

use App\Core\Genealogy\Models\Batch;
use App\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin Batch
 */
class BatchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $allocated = (float) ($this->outputs_sum_quantity ?? $this->allocated());
        $seesIdentity = (bool) $request->user()?->seesIdentitiesIn(app(TenantContext::class)->tenant());

        return [
            'id' => $this->id,
            'code' => $this->code,
            'kind' => $this->kind,
            'stage' => $this->stage,
            'quantity' => $this->quantity,
            'unit' => $this->unit,
            'allocated' => $allocated,
            'remaining' => max(round($this->quantity - $allocated, 3), 0),
            'grade' => $this->grade,
            'custody_model' => $this->custody_model,
            'commodity' => $this->whenLoaded('commodity', fn () => $this->commodity ? [
                'key' => $this->commodity->key,
                'name' => $this->commodity->name,
            ] : null),
            'origin' => $this->whenLoaded('origin', fn () => $this->origin ? [
                'id' => $this->origin->id,
                'code' => $this->origin->code,
                'name' => $seesIdentity ? $this->origin->name : null,
            ] : null),
            'produced_at' => $this->produced_at,
            'dispatch_code' => $this->dispatch_code,
            'dispatched_at' => $this->dispatched_at,
            'holder_ref' => $this->holder_ref,
            'delivered_at' => $this->delivered_at,
            'created_by_event_id' => $this->created_by_event_id,
        ];
    }
}
