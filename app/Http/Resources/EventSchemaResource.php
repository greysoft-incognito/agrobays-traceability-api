<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * One published event payload schema.
 */
class EventSchemaResource extends JsonResource
{
    /**
     * @return array{type: string, stage: ?string, version: int, url: string, example_url: string}
     */
    public function toArray(Request $request): array
    {
        return [
            'type' => $this->resource['type'],
            'stage' => $this->resource['stage'],
            'version' => $this->resource['version'],
            'url' => route('schemas.events.show', ['file' => $this->resource['file']]),
            'example_url' => route('schemas.events.example', ['type' => $this->resource['type']]),
        ];
    }
}
