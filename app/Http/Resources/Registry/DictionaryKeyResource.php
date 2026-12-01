<?php

namespace App\Http\Resources\Registry;

use App\Core\Dictionary\Models\DictionaryKey;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin DictionaryKey
 */
class DictionaryKeyResource extends ApiResource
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
