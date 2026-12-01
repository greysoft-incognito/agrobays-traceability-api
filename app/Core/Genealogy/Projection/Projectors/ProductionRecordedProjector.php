<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;
use App\Core\Registry\Models\Origin;

/**
 * Production facts (flock, feed) belong to the origin, not to a batch.
 */
class ProductionRecordedProjector extends Projector
{
    protected ?Origin $origin = null;

    public function inspect(ProjectionContext $context): void
    {
        $code = $context->payload['origin_code'];

        $this->origin = Origin::withoutGlobalScope('geojson')->where('code', $code)->first()
            ?? $this->reject('origin_code', __('No origin with code :code exists in this workspace.', ['code' => $code]));

        $this->checkFacts($context, FactSubject::ORIGIN);
    }

    public function apply(ProjectionContext $context): void
    {
        $this->recordFacts($context, FactSubject::ORIGIN, $this->origin->id);
    }

    public function summary(array $payload): string
    {
        return __('Recorded production at :origin', ['origin' => $payload['origin_code']]);
    }
}
