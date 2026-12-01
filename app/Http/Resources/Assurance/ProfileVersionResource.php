<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A published profile version and its contract. Published versions are locked.
 *
 * @mixin ProfileVersion
 */
class ProfileVersionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'version' => $this->version,
            /** @var 'published'|'draft' */
            'status' => 'published',
            'published_at' => $this->published_at,
            'locked' => true,
            /** @var array{identity: string, minimum_data: string, rules: array<int, string>, output: string, submission: string} */
            'contract' => $this->contract,
        ];
    }
}
