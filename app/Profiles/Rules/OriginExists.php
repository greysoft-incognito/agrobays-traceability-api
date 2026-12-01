<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * At least one harvest feeds the batch, and every harvest names a registered origin.
 */
class OriginExists implements Requirement
{
    use ReadsHarvests;

    public function key(): string
    {
        return 'origin.exists';
    }

    public function title(): string
    {
        return __('Valid origin reference');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $scope = __('Every contributing origin');
        $harvests = $this->harvests($snapshot);

        if (! $harvests) {
            return $this->noHarvest($snapshot, $scope);
        }

        foreach ($harvests as $harvest) {
            if (! $snapshot->origin($harvest['origin'])) {
                return RequirementResult::gap($this, $scope, $harvest['code'], __('Harvest :code has no registered origin. Register the origin, then correct the harvest event.', [
                    'code' => $harvest['code'],
                ]), __('Origin missing'));
            }
        }

        return RequirementResult::met($this, $scope);
    }
}
