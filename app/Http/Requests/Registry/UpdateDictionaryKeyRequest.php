<?php

namespace App\Http\Requests\Registry;

use Illuminate\Foundation\Http\FormRequest;

class UpdateDictionaryKeyRequest extends FormRequest
{
    /**
     * The key, value type and subjects stay fixed so recorded facts keep their meaning.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'label' => ['sometimes', 'string', 'max:160'],
            'group' => ['sometimes', 'string', 'max:32'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:16'],
            /** For enum keys. Options can be added, never removed. */
            'options' => ['sometimes', 'array'],
            'options.*' => ['string', 'max:64'],
            'help' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
