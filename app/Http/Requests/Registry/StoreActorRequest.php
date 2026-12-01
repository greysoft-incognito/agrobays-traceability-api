<?php

namespace App\Http\Requests\Registry;

use App\Core\Registry\Enums\ActorType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreActorRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(ActorType::class)],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', Rule::enum(ActorType::class)],
            'legal_name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:24'],
            'documents' => ['nullable', 'array', 'max:10'],
            'documents.*.kind' => ['required', 'string', 'max:40'],
            'documents.*.number' => ['required', 'string', 'max:64'],
            'site_id' => ['nullable', 'uuid', Rule::exists('sites', 'id')],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')],
        ];
    }
}
