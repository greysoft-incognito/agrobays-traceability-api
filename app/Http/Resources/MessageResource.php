<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;

/**
 * A response that only carries a message, with empty `data`.
 */
class MessageResource extends ApiResource
{
    public function __construct()
    {
        parent::__construct([]);
    }

    /**
     * @return array<int, never>
     */
    public function toArray(Request $request): array
    {
        return [];
    }
}
