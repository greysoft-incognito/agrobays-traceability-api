<?php

namespace App\Http\Resources\Auth;

use App\Enums\InviteKind;
use App\Http\Resources\ApiResource;
use App\Models\SignupInvite;
use Illuminate\Http\Request;

/**
 * What a guest may know about an invite before signing up with it.
 *
 * @mixin SignupInvite
 */
class InviteLookupResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'code' => $this->code,
            /** @var InviteKind */
            'kind' => $this->kind,
            'email' => $this->email,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'workspace' => $this->workspace?->name,
        ];
    }
}
