<?php

namespace App\Http\Resources\Registry;

use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * Actor counts grouped by type and by verification status.
 */
class ActorSummaryResource extends ApiResource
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
