<?php

namespace App\Http\Resources\Registry;

use App\Core\Registry\Models\CommodityType;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin CommodityType
 */
class CommodityTypeResource extends JsonResource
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
