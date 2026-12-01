<?php

namespace App\Profiles\UsFoodSafety\Rules;

use App\Profiles\UsFoodSafety\TraceabilityRecords;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * The batch belongs to exactly one traceability lot, assigned at initial packing at a location
 * with a full location description: the TLC source (21 CFR 1.1320).
 */
class LotCodeAssigned implements Requirement
{
    public function key(): string
    {
        return 'tlc.assigned';
    }

    public function title(): string
    {
        return __('Traceability lot code assigned');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $records = new TraceabilityRecords($snapshot);
        $codes = $records->lotCodes();
        $scope = __('Traceability lot');

        if (! $codes) {
            return RequirementResult::gap($this, $scope, $snapshot->root, __(':code has not been packed, so it has no traceability lot code yet. Check a graded lot or a crate.', [
                'code' => $snapshot->root,
            ]), __('Not packed yet'));
        }

        if (count($codes) > 1) {
            return RequirementResult::gap($this, $scope, $snapshot->root, __(':code mixes lots :codes. Commingling is a transformation: pack them under one new lot code.', [
                'code' => $snapshot->root,
                'codes' => implode(', ', $codes),
            ]), __('Mixed lots'));
        }

        if (! $records->packingEvent()) {
            return RequirementResult::gap($this, $scope, $codes[0], __('No grading event made :code. Record the grading that created it.', ['code' => $codes[0]]), __('Packing not recorded'));
        }

        if ($missing = $records->source()->missing) {
            $site = $records->packingEvent()['site'];

            return RequirementResult::gap($this, $scope, $site ?? $codes[0], $site
                ? __('The packing site :site has no :missing. Record them on the site so it can be named as the lot code source.', ['site' => $site, 'missing' => implode(__(' or '), $missing)])
                : __('The grading of :code names no site. Correct the event with the site where it was packed.', ['code' => $codes[0]]), __('Lot code source incomplete'));
        }

        return RequirementResult::met($this, "{$codes[0]} · {$records->source()->name}", $codes[0]);
    }
}
