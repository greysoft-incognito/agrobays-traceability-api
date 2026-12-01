<?php

namespace App\Trace\Assurance;

use App\Trace\Assurance\Contracts\Requirement;

/**
 * The snapshot holds the batch's whole lineage. Every validation applies it, so a lineage too
 * large to read in full reports a gap instead of passing on the part that was read.
 */
class CompleteLineage implements Requirement
{
    public function key(): string
    {
        return 'lineage.complete';
    }

    public function title(): string
    {
        return __('Complete lineage');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $scope = __('Everything upstream of the batch');

        if ($snapshot->isComplete()) {
            return RequirementResult::met($this, $scope);
        }

        return RequirementResult::gap($this, $scope, $snapshot->root, __('The lineage of :code has more :parts than a validation reads, so it cannot be judged in full. Validate a smaller lot, or ask an operator to check it.', [
            'code' => $snapshot->root,
            'parts' => implode(__(' and '), array_map(fn (string $part) => __($part), $snapshot->truncated)),
        ]), __('Lineage too large'));
    }
}
