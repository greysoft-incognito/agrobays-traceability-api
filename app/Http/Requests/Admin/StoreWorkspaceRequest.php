<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWorkspaceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'max:64', Rule::unique('tenants', 'slug')],
            /** Key from GET /admin/commodity-templates. */
            'commodity' => ['required', 'string', Rule::in(array_keys(config('commodity-templates')))],
            /** Profile slugs to enable. The first becomes the active profile. */
            'profiles' => ['required', 'array', 'min:1'],
            'profiles.*' => ['string', 'distinct'],
            'public_lookup' => ['boolean'],
            'admin' => ['required', 'array'],
            'admin.email' => ['required_without:admin.phone', 'nullable', 'email', 'max:255'],
            'admin.phone' => ['required_without:admin.email', 'nullable', 'string', 'max:24'],
            'admin.firstname' => ['required', 'string', 'max:80'],
            'admin.lastname' => ['nullable', 'string', 'max:80'],
        ];
    }
}
