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
            'site_id' => $this->site_id,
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
