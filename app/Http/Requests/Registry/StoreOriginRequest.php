<?php

namespace App\Http\Requests\Registry;

use App\Core\Registry\Enums\CaptureMethod;
use App\Core\Registry\Enums\OriginKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOriginRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'actor_id' => ['required', 'uuid', Rule::exists('actors', 'id')],
            'site_id' => ['nullable', 'uuid', Rule::exists('sites', 'id')],
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::enum(OriginKind::class)],
            'geometry' => ['required', 'array'],
            'geometry.type' => ['required', Rule::in(['Point', 'Polygon'])],
            'geometry.coordinates' => ['required', 'array', 'min:1'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'capture_method' => ['required', Rule::enum(CaptureMethod::class)],
        ];
    }
}
