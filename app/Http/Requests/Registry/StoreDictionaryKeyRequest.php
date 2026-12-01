<?php

namespace App\Http\Requests\Registry;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Dictionary\Enums\ValueType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreDictionaryKeyRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_.]{1,63}$/', Rule::unique('dictionary_keys', 'key')],
            'label' => ['required', 'string', 'max:160'],
            'group' => ['sometimes', 'string', 'max:32'],
            'value_type' => ['required', Rule::enum(ValueType::class)],
            'unit' => ['nullable', 'string', 'max:16'],
            'options' => ['required_if:value_type,enum', 'array'],
            'options.*' => ['string', 'max:64'],
            'subjects' => ['required', 'array', 'min:1'],
            'subjects.*' => [Rule::enum(FactSubject::class)],
            'help' => ['nullable', 'string', 'max:500'],
        ];
    }
}
