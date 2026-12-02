<?php

namespace App\Http\Requests\Workspace;

use App\Core\Tenancy\Enums\TenantStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWorkspaceRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            /** Must be one of the workspace's enabled profiles. */
            'active_profile' => ['sometimes', 'string'],
            'public_lookup' => ['sometimes', 'boolean'],
            /** Platform admins only. A suspended workspace's members can't open it. */
            'status' => ['sometimes', Rule::enum(TenantStatus::class)],
        ];
    }
}
