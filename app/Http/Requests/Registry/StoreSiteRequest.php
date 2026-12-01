<?php

namespace App\Http\Requests\Registry;

use App\Core\Registry\Enums\SiteKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSiteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'kind' => ['required', Rule::enum(SiteKind::class)],
        ];
    }
}
