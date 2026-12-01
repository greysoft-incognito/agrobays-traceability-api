<?php

namespace App\Http\Resources\Registry;

use App\Core\Registry\Enums\ActorType;
use App\Core\Registry\Models\Actor;
use App\Core\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin Actor
 */
class ActorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $seesIdentity = (bool) $request->user()?->seesIdentitiesIn(app(TenantContext::class)->tenant());

        return [
            'id' => $this->id,
            'code' => $this->code,
            'type' => $this->type,
            /** @var array<int, ActorType> */
            'roles' => $this->roles->values()->all(),
            'pseudonym' => $this->pseudonym,
            'verification_status' => $this->verification_status,
            'verified_at' => $this->verified_at,
            /** Whether the actor agreed to show their farm name on public crate pages. */
            'discloses_name_publicly' => $this->discloses_name_publicly,
            'site_id' => $this->site_id,
            'site' => $this->whenLoaded('site', fn () => $this->site ? [
                'id' => $this->site->id,
                'code' => $this->site->code,
                'name' => $this->site->name,
            ] : null),
            'user_id' => $this->user_id,
            'identity' => $this->when($seesIdentity, fn () => [
                'legal_name' => $this->identity?->legal_name,
                'phone' => $this->identity?->phone,
                'documents' => $this->identity?->documents ?? [],
            ]),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
