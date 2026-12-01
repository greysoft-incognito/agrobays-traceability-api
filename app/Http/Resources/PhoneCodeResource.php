<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * How long a field sign-in code stays valid.
 *
 * @property int $resource
 */
class PhoneCodeResource extends ApiResource
{
    /**
     * @return array{expires_in: int}
     */
    public function toArray(Request $request): array
    {
        return ['expires_in' => $this->resource];
    }
}
