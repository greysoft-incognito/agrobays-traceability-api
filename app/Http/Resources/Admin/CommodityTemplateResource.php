<?php

namespace App\Http\Resources\Admin;

use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A starter commodity a new workspace can be set up with.
 */
class CommodityTemplateResource extends ApiResource
{
    /**
     * @return array{key: string, name: string, unit: string, dictionary_keys: int}
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->resource['key'],
            'name' => $this->resource['name'],
            'unit' => $this->resource['unit'],
            'dictionary_keys' => $this->resource['dictionary_keys'],
        ];
    }
}
