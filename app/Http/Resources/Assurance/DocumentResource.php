<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\Document;
use App\Http\Resources\ApiResource;
use App\Profiles\ProfileCatalog;
use Illuminate\Http\Request;

/**
 * An issued document. The JSON download is the canonical content its `content_hash` covers.
 *
 * @mixin Document
 */
class DocumentResource extends ApiResource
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
            /**
             * Download path per format: pdf, json and the package formats of the issuing profile.
             *
             * @var array<string, string>
             */
            'downloads' => collect(app(ProfileCatalog::class)->documentFormats($content['profile_version'])->all())
                ->mapWithKeys(fn (string $type, string $format) => [$format => "/documents/{$this->id}/download?format={$format}"])
                ->all(),
        ];
    }
}
