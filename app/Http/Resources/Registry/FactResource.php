<?php

namespace App\Http\Resources\Registry;

use App\Core\Dictionary\Models\Fact;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin Fact
 */
class FactResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'subject_type' => $this->subject_type,
            'subject_id' => $this->subject_id,
            'key' => $this->key,
            /** @var string|int|float|bool|null */
            'value' => $this->value,
            'unit' => $this->unit,
            'evidence_file_id' => $this->evidence_file_id,
            'recorded_by' => $this->recorded_by,
            'event_id' => $this->event_id,
            'recorded_at' => $this->recorded_at,
        ];
    }
}
