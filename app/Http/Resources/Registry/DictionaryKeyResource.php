<?php

namespace App\Http\Resources\Registry;

use App\Core\Dictionary\Models\DictionaryKey;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin DictionaryKey
 */
class DictionaryKeyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'key' => $this->key,
            'label' => $this->label,
            'group' => $this->group,
            'value_type' => $this->value_type,
            'unit' => $this->unit,
            /** @var array<int, string> */
            'options' => $this->options,
            /** @var array<int, string> */
            'subjects' => $this->subjects,
            'owner' => $this->owner,
            'help' => $this->help,
        ];
    }
}
