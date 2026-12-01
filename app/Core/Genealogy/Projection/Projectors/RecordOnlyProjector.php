<?php

namespace App\Core\Genealogy\Projection\Projectors;

use App\Core\Genealogy\Projection\ProjectionContext;
use App\Core\Genealogy\Projection\Projector;

/**
 * Events kept in the log without changing the genealogy, such as label printing.
 */
class RecordOnlyProjector extends Projector
{
    public function inspect(ProjectionContext $context): void {}

    public function apply(ProjectionContext $context): void {}

    public function summary(array $payload): string
    {
        return match (true) {
            isset($payload['codes']) => __('Printed :count', ['count' => trans_choice(':count label|:count labels', count($payload['codes']))]),
            default => __('Recorded'),
        };
    }
}
