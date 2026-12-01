<?php

namespace App\Http\Resources\Field;

use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * The outcome of each event in a sync batch, in the order sent.
 *
 * @property array $resource
 */
class SyncResultResource extends ApiResource
{
    /**
     * @return array{results: array<int, array{id: string, status: 'accepted'|'duplicate'|'flagged'|'rejected', flags: array<int, array{code: string, message: string}>}>}
     */
    public function toArray(Request $request): array
    {
        return ['results' => $this->resource];
    }
}
