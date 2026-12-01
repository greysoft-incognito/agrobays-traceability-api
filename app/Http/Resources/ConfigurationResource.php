<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Toneflix\DbConfig\Models\Configuration;

/**
 * Runtime configuration entries, as a list or grouped by `group`.
 *
 * @property Configuration|Collection|null $resource
 */
class ConfigurationResource extends ApiResource
{
    /**
     * @return array<int|string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->resource?->toArray() ?? [];
    }
}
