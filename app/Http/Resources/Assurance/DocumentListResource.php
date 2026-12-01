<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\Document;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * @mixin Document
 */
class DocumentListResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'batch_code' => (string) $this->content['batch_code'],
            'type_label' => (string) $this->content['type_label'],
            'issued_at' => $this->issued_at,
        ];
    }
}
