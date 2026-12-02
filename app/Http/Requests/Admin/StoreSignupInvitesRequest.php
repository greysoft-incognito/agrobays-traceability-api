<?php

namespace App\Http\Requests\Admin;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Services\Auth\SignupInvites;
use Carbon\Carbon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Settings shared by email invites and invite codes: expiry and an optional workspace to join.
 */
abstract class StoreSignupInvitesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'expires_at' => ['nullable', 'date', 'after:now'],
            'workspace_id' => ['nullable', 'uuid', Rule::exists('tenants', 'id')->whereNot('slug', Tenant::PLATFORM_SLUG)],
            'access_level' => ['required_with:workspace_id', 'nullable', Rule::enum(AccessLevel::class)],
        ];
    }

    /**
     * @return array{expires_at?: ?Carbon, workspace?: ?Tenant, access_level?: ?AccessLevel}
     */
    public function options(): array
    {
        return array_filter([
            'expires_at' => $this->filled('expires_at') ? Carbon::parse($this->validated('expires_at')) : null,
            'workspace' => $this->filled('workspace_id') ? Tenant::find($this->validated('workspace_id')) : null,
            'access_level' => $this->filled('access_level') ? AccessLevel::from($this->validated('access_level')) : null,
        ]);
    }

    protected function maxPerRequest(): int
    {
        return SignupInvites::MAX_PER_REQUEST;
    }
}
