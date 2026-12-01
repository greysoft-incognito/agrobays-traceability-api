<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;

/**
 * A buyer takes a crate.
 */
class CrateAssignedProjector extends Projector
{
    protected ?Batch $crate = null;

    public function inspect(ProjectionContext $context): void
    {
        $this->crate = $this->batch($context->payload['crate_code'], 'crate_code', BatchKind::CRATE);
    }

    public function apply(ProjectionContext $context): void
    {
        $this->crate->update([
            'holder_ref' => $context->payload['buyer_ref'],
            'delivered_at' => $context->payload['received_at'] ?? $context->event->occurred_at,
        ]);

        $this->touch($context, $this->crate);
    }

    public function revert(ProjectionContext $context): void
    {
        parent::revert($context);

        Batch::where('code', $context->replaces->effectivePayload()['crate_code'])
            ->update(['holder_ref' => null, 'delivered_at' => null]);
    }

    public function summary(array $payload): string
    {
        return __('Crate :code assigned to :buyer', ['code' => $payload['crate_code'], 'buyer' => $payload['buyer_ref']]);
    }
}
