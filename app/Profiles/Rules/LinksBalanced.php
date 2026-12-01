<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * No event that made or drew from a batch on the path was flagged for quantities that don't
 * balance. The flags are the ones raised when the events were projected.
 */
class LinksBalanced implements Requirement
{
    public const FLAGS = ['over_allocated', 'mass_balance_mismatch', 'quantity_mismatch', 'unit_mismatch'];

    public function key(): string
    {
        return 'links.balanced';
    }

    public function title(): string
    {
        return __('Quantities balance across links');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $scope = __('Every merge, transform and split');
        $flags = collect($snapshot->flags)->whereIn('flag', self::FLAGS)->values();

        if ($flag = $flags->first()) {
            $more = $flags->count() > 1 ? ' '.trans_choice(':count more event is flagged.|:count more events are flagged.', $flags->count() - 1) : '';

            return RequirementResult::gap($this, $scope, $flag['subject'], __(':detail Recount, or record a correction event.', [
                'detail' => rtrim($flag['detail'], '.').'.',
            ]).$more, match ($flag['flag']) {
                'over_allocated' => __('Over-allocated'),
                'mass_balance_mismatch' => __('Mass balance off'),
                'quantity_mismatch' => __('Quantities don\'t add up'),
                default => __('Unit mismatch'),
            });
        }

        return RequirementResult::met($this, $scope);
    }
}
