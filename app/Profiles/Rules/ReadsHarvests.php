<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * Harvest lookups shared by rules that judge where a batch came from.
 */
trait ReadsHarvests
{
    /**
     * The harvests behind the root, or the root itself when it is a harvest.
     */
    protected function harvests(LineageSnapshot $snapshot): array
    {
        $root = $snapshot->rootBatch();

        return $root['kind'] === 'harvest' ? [$root] : $snapshot->ofKind('harvest');
    }

    protected function noHarvest(LineageSnapshot $snapshot, string $scope): RequirementResult
    {
        return RequirementResult::gap($this, $scope, $snapshot->root, __('No harvest is linked upstream of :code. Record the collection it came from, or correct the receiving event.', [
            'code' => $snapshot->root,
        ]), __('No harvest linked'));
    }
}
