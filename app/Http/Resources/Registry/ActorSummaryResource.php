<?php

namespace App\Http\Resources\Registry;

use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * Actor counts grouped by type and by verification status.
 */
class ActorSummaryResource extends JsonResource
{
    /**
     * @return array{total: int, by_type: array<string, int>, by_verification_status: array<string, int>}
     */
    public function toArray(Request $request): array
    {
        $byType = collect($this->resource['by_type'])->map(fn ($n) => (int) $n);

        return [
            'total' => (int) $byType->sum(),
            'by_type' => $byType->all(),
            'by_verification_status' => collect($this->resource['by_verification_status'])->map(fn ($n) => (int) $n)->all(),
        ];
    }
}
