<?php

namespace App\Profiles\UsFoodSafety\Rules;

use App\Profiles\UsFoodSafety\FoodTraceabilityList;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * The food is on the FDA Food Traceability List, so 21 CFR Part 1 Subpart S applies to it.
 */
class OnFoodTraceabilityList implements Requirement
{
    public function key(): string
    {
        return 'food.on_traceability_list';
    }

    public function title(): string
    {
        return __('Food is on the Food Traceability List');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $commodity = $snapshot->rootBatch()['commodity'];
        $entry = $commodity ? FoodTraceabilityList::entryFor($commodity) : null;

        if (! $entry) {
            return RequirementResult::gap($this, $commodity ?? __('The batch'), $snapshot->root, __(':commodity is not on the Food Traceability List, so these records are not required. Use another destination profile for it.', [
                'commodity' => $commodity ?? __('The batch'),
            ]), __('Not on the list'));
        }

        return RequirementResult::met($this, "{$commodity} · {$entry}");
    }
}
