<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Models\SubmissionCredential;
use App\Http\Resources\ApiResource;
use App\Trace\Assurance\Contracts\SubmissionAdapter;
use Illuminate\Http\Request;

/**
 * A filing pathway and whether this workspace has its credentials. Secrets are never returned.
 */
class SubmissionPathwayResource extends ApiResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var SubmissionAdapter $adapter */
        $adapter = $this->resource['adapter'];
        /** @var SubmissionCredential|null $credential */
        $credential = $this->resource['credential'];

        return [
            'pathway' => $adapter->pathway(),
            'label' => $adapter->label(),
            /** @var list<string> */
            'environments' => $adapter->environments(),
            'configured' => $credential !== null,
            'environment' => $credential?->environment,
            /** Names of the inputs a filing takes. @var list<string> */
            'inputs' => array_keys($adapter->inputRules()),
            'updated_at' => $credential?->updated_at,
        ];
    }
}
