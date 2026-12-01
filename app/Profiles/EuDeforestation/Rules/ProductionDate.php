<?php

namespace App\Profiles\EuDeforestation\Rules;

use App\Profiles\Rules\ReadsHarvests;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;
use Carbon\CarbonImmutable;

/**
 * Every harvest has a production date (Art. 9(1)(c)) that falls after the 31 December 2020
 * cut-off (Art. 2(13)) and no later than the batch being checked.
 */
class ProductionDate implements Requirement
{
    use ReadsHarvests;

    public const CUT_OFF = '2020-12-31';

    public function key(): string
    {
        return 'harvest.production_date';
    }

    public function title(): string
    {
        return __('Production date after the cut-off');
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
            $date = $harvest['collected_on'];
            $replace = ['code' => $harvest['code'], 'date' => $date ? CarbonImmutable::parse($date)->isoFormat('D MMM YYYY') : null];

            $gap = match (true) {
                ! $date => [__('Harvest :code has no production date. Correct the harvest event with the day it was harvested.', $replace), __('Production date missing')],
                $date <= self::CUT_OFF => [__('Harvest :code is dated :date, on or before the 31 Dec 2020 cut-off. Check the date, and correct the harvest event if it is wrong.', $replace), __('Before the cut-off')],
                $date > $producedOn => [__('Harvest :code is dated :date, after :root was made. Correct the date on the harvest event.', [...$replace, 'root' => $snapshot->root]), __('Production date after packing')],
                default => null,
            };

            if ($gap) {
                return RequirementResult::gap($this, $scope, $harvest['code'], $gap[0], $gap[1]);
            }
        }

        $dates = collect($harvests)->pluck('collected_on')->sort()->values();

        return RequirementResult::met($this, $dates->first() === $dates->last()
            ? CarbonImmutable::parse($dates->first())->isoFormat('D MMM YYYY')
            : __(':from to :to', ['from' => CarbonImmutable::parse($dates->first())->isoFormat('D MMM YYYY'), 'to' => CarbonImmutable::parse($dates->last())->isoFormat('D MMM YYYY')]));
    }
}
