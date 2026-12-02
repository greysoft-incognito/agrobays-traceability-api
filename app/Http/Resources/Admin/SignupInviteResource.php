<?php

namespace App\Http\Resources\Admin;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Enums\InviteKind;
use App\Enums\InviteStatus;
use App\Http\Resources\ApiResource;
use App\Models\SignupInvite;
use Illuminate\Http\Request;

/**
 * @mixin SignupInvite
 */
class SignupInviteResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            /** @var InviteKind */
            'kind' => $this->kind,
            'email' => $this->email,
            'code' => $this->code,
            'batch' => $this->batch,
            /** @var InviteStatus */
            'status' => $this->status(),
            'max_uses' => $this->max_uses,
            'uses' => $this->uses,
            'expires_at' => $this->expires_at?->toIso8601String(),
            'workspace' => $this->workspace ? ['id' => $this->workspace->id, 'name' => $this->workspace->name] : null,
            /** @var AccessLevel|null */
            'access_level' => $this->access_level,
            'invited_by' => $this->whenLoaded('inviter', fn () => $this->inviter?->fullname),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'revoked_at' => $this->revoked_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }
}
