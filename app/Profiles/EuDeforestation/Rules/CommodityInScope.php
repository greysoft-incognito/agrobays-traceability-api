<?php

namespace App\Profiles\EuDeforestation\Rules;

use App\Profiles\EuDeforestation\RelevantCommodities;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * Every commodity on the path is one the regulation covers. Others fall outside it, so no
 * due-diligence package applies to them.
 */
class CommodityInScope implements Requirement
{
    public function key(): string
    {
        return 'commodity.in_scope';
    }

    public function title(): string
    {
        return __('Commodity is in scope');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $commodities = collect($snapshot->batches)->pluck('commodity')->filter()->unique()->values();
        $outside = $commodities->first(fn (string $name) => ! RelevantCommodities::hsHeading($name));

        if ($commodities->isEmpty() || $outside) {
            return RequirementResult::gap($this, __('Every commodity on the path'), $snapshot->root, __(':commodity is not a relevant commodity under Annex I (cattle, cocoa, coffee, oil palm, rubber, soya, wood). Use another destination profile for it.', [
                'commodity' => $outside ?? __('The batch'),
            ]), __('Commodity not covered'));
        }

        return RequirementResult::met($this, $commodities->map(fn (string $name) => $name.' · HS '.RelevantCommodities::hsHeading($name))->implode(', '));
    }
}
