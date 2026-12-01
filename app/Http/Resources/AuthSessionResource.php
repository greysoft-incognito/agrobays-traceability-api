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
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->token->plainTextToken,
            'expires_at' => $this->token->accessToken->expires_at?->toIso8601String(),
            'abilities' => $this->token->accessToken->abilities,
            'user' => new UserResource($this->user),
            /** The signed-in field actor, present on phone sign in when the user is registered as an actor. */
            'actor' => $this->when(property_exists($this->resource, 'actor'), fn () => $this->actor ? new FieldActorResource($this->actor) : null),
        ];
    }
}
