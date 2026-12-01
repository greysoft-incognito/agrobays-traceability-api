<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A freshly issued API token together with the signed-in user.
 *
 * @property \Laravel\Sanctum\NewAccessToken $token
 * @property \App\Models\User $user
 */
class AuthSessionResource extends JsonResource
{
    /**
     * @return array{token: string, expires_at: ?string, abilities: array<int, string>, user: UserResource}
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->token->plainTextToken,
            'expires_at' => $this->token->accessToken->expires_at?->toIso8601String(),
            'abilities' => $this->token->accessToken->abilities,
            'user' => new UserResource($this->user),
        ];
    }
}
