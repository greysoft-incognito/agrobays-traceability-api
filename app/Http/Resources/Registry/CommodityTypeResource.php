<?php

namespace App\Http\Resources\Registry;

use App\Core\Registry\Models\CommodityType;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin CommodityType
 */
class CommodityTypeResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'name' => $this->name,
            'unit' => $this->unit,
            'pieces_per_unit' => $this->pieces_per_unit,
            'piece_name' => $this->piece_name,
            /** @var array<int, string> */
            'grades' => $this->grades,
            /** @var array<int, string> */
            'stages' => $this->stages,
        ];
    }
}
