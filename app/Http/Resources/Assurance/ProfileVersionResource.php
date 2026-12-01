<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * A published profile version and its contract. Published versions are locked.
 *
 * @mixin ProfileVersion
 */
class ProfileVersionResource extends ApiResource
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
            /** @var array{identity: string, minimum_data: string, rules: array<int, string>, output: string, submission: string, sources?: array<string, string>, advisor_review?: array<int, string>} */
            'contract' => $this->contract,
        ];
    }
}
