<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;
use Carbon\CarbonImmutable;

/**
 * Every harvest has a collection date, and none is later than the batch being checked.
 */
class HarvestCollectedAt implements Requirement
{
    use ReadsHarvests;

    public function key(): string
    {
        return 'harvest.collected_at';
    }

    public function title(): string
    {
        return __('Collection date recorded');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $harvests = $this->harvests($snapshot);
        $scope = count($harvests) > 1 ? __('Every harvest batch') : __('Harvest batch');
        $producedOn = CarbonImmutable::parse($snapshot->rootBatch()['produced_at'])->toDateString();

        if (! $harvests) {
            return $this->noHarvest($snapshot, $scope);
        }

        foreach ($harvests as $harvest) {
            if (! $harvest['collected_on']) {
                return RequirementResult::gap($this, $scope, $harvest['code'], __('Harvest :code has no collection date. Correct the harvest event with the day it was collected.', [
                    'code' => $harvest['code'],
                ]), __('Collection date missing'));
            }

            if ($harvest['collected_on'] > $producedOn) {
                return RequirementResult::gap($this, $scope, $harvest['code'], __('Harvest :code is dated :date, after :root was made. Correct the date on the harvest event.', [
                    'code' => $harvest['code'],
                    'date' => CarbonImmutable::parse($harvest['collected_on'])->isoFormat('D MMM YYYY'),
                    'root' => $snapshot->root,
                ]), __('Collection date after packing'));
            }
        }

        return RequirementResult::met($this, $scope);
    }
}
