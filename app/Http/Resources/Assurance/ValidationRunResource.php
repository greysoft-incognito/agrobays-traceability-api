<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\ValidationRun;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin ValidationRun
 */
class ValidationRunResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $version = $this->profileVersion;

        return [
            'id' => $this->id,
            'batch_code' => $this->batch->code,
            'profile_version' => [
                'id' => $version->id,
                'slug' => $version->slug,
                'name' => $version->name,
                'version' => $version->version,
            ],
            'status' => $this->status,
            'met' => $this->met,
            'total' => $this->total,
            'headline' => $this->headline,
            'summary' => $this->summary,
            'checked_at' => $this->checked_at,
            'snapshot_hash' => $this->snapshot_hash,
            /** @var array<int, array{key: string, title: string, scope: string, result: 'met'|'gap', subject: string|null, fix: string|null, gap_label: string|null}> */
            'requirements' => $this->requirements,
            /** @var array{kind: 'actor'|'origin', ref: string, label: string}|null */
            'blocking_subject' => $this->blocking_subject,
        ];
    }
}
