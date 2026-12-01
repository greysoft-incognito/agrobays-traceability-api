<?php

namespace App\Http\Requests\Registry;

use App\Core\Dictionary\Enums\FactSubject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreFactRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject_type' => ['required', Rule::enum(FactSubject::class)],
            'subject_id' => ['required', 'uuid'],
            'key' => ['required', 'string', 'max:64'],
            'value' => ['present'],
            'unit' => ['nullable', 'string', 'max:16'],
            'evidence_file_id' => ['nullable', 'integer', Rule::exists('files', 'id')],
        ];
    }
}
