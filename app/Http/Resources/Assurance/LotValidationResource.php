<?php

namespace App\Http\Resources\Assurance;

use App\Core\Assurance\Enums\RunStatus;
use App\Core\Genealogy\Models\Batch;
use App\Trace\Assurance\Evaluation;
use App\Trace\Assurance\RequirementResult;
use Illuminate\Http\Request;
use Toneflix\ResourceModifier\Services\Json\JsonResource;

/**
 * A graded lot checked against a profile as it stands now. Expects `outputs_count` and an
 * `evaluation` relation holding the Evaluation.
 *
 * @mixin Batch
 */
class LotValidationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Evaluation $evaluation */
        $evaluation = $this->getRelation('evaluation');
        $snapshot = $evaluation->snapshot;
        $gaps = $evaluation->gaps();

        return [
            'lot_code' => $this->code,
            /** @var string */
            'farm' => $snapshot->origin($snapshot->mainHarvest()['origin'] ?? null)['name'] ?? __('Unknown origin'),
            'crates' => (int) $this->outputs_count,
            /** @var RunStatus */
            'status' => $evaluation->status(),
            'gap_count' => count($gaps),
            'gaps_summary' => $gaps ? collect($gaps)->map(fn (RequirementResult $gap) => $gap->gapLabel)->implode(' · ') : null,
        ];
    }
}
