<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * Whether people can create their own accounts.
 */
class RegistrationStatusResource extends ApiResource
{
    /**
     * @return array{open: bool}
     */
    public function toArray(Request $request): array
    {
        return [
            'open' => (bool) $this->resource['open'],
        ];
    }
}
