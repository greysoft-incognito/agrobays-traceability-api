<?php

namespace App\Http\Requests\Registry;

use App\Core\Registry\Enums\ActorType;
use App\Core\Registry\Enums\VerificationStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateActorRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['string', Rule::enum(ActorType::class)],
            'verification_status' => ['sometimes', Rule::enum(VerificationStatus::class)],
            'site_id' => ['sometimes', 'nullable', 'uuid', Rule::exists('sites', 'id')],
            'discloses_name_publicly' => ['sometimes', 'boolean'],
        ];
    }
}
