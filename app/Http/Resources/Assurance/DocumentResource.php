<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\Document;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * An issued document. The JSON download is the canonical content its `content_hash` covers.
 *
 * @mixin Document
 */
class DocumentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $content = $this->content;

        return [
            'id' => $this->id,
            'number' => $this->number,
            /** @var 'movement_certificate' */
            'type' => $this->type,
            'type_label' => (string) $content['type_label'],
            'batch_code' => (string) $content['batch_code'],
            'issued_at' => $this->issued_at,
            'validation_run_id' => $this->validation_run_id,
            /** @var array{id: string, slug: string, name: string, version: string, met: int, total: int} */
            'profile_version' => $content['profile_version'],
            'content_hash' => $this->content_hash,
            'verify_path' => (string) $content['verify_path'],
            /** @var array<int, array{label: string, value: string, mono?: bool}> */
            'fields' => $content['fields'],
            /** @var array<int, string> */
            'lineage' => $content['lineage'],
            'downloads' => [
                'pdf' => "/documents/{$this->id}/download?format=pdf",
                'json' => "/documents/{$this->id}/download?format=json",
            ],
        ];
    }
}
