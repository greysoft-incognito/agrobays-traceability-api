<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\NewAccessToken;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A freshly issued API token together with the signed-in user.
 *
 * @property NewAccessToken $token
 * @property User $user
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
