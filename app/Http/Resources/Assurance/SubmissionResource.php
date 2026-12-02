<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\Submission;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * @mixin Submission
 */
class SubmissionResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'document_id' => $this->document_id,
            'document_number' => $this->whenLoaded('document', fn () => $this->document->number),
            'pathway' => $this->pathway,
            'environment' => $this->environment,
            'status' => $this->status,
            /** The authority's id for the filing, such as the TRACES DDS identifier. */
            'external_id' => $this->external_id,
            'reference_number' => $this->reference_number,
            'verification_number' => $this->verification_number,
            /** The authority's message, or why sending failed. */
            'detail' => $this->detail,
            'attempts' => $this->attempts,
            /** @var array<string, mixed> */
            'inputs' => $this->inputs,
            'submitted_at' => $this->submitted_at,
            'checked_at' => $this->checked_at,
            'created_at' => $this->created_at,
        ];
    }
}
