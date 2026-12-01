<?php

namespace App\Profiles\UsFoodSafety\Rules;

use App\Profiles\UsFoodSafety\TraceabilityRecords;
use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * Every record of one critical tracking event has all its key data elements.
 */
class KeyDataElementsRecorded implements Requirement
{
    public function __construct(
        protected string $cte,
        protected string $ruleTitle,
        protected bool $required = true,
    ) {}

    public function key(): string
    {
        return "kde.{$this->cte}";
    }

    public function title(): string
    {
        return $this->ruleTitle;
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $rows = (new TraceabilityRecords($snapshot))->rowsOf($this->cte);
        $scope = trans_choice(':count record|:count records', count($rows));

        if (! $rows) {
            return $this->required
                ? RequirementResult::gap($this, __('No records'), $snapshot->root, __('No :cte event is recorded upstream of :code. Record it, or correct the events that link it.', [
                    'cte' => str_replace('_', ' ', $this->cte),
                    'code' => $snapshot->root,
                ]), __('Event not recorded'))
                : RequirementResult::met($this, __('None yet'));
        }

        foreach ($rows as $row) {
            if ($row['missing']) {
                return RequirementResult::gap($this, $scope, $row['batch_code'], __(':code is missing :missing. Record them, then check again.', [
                    'code' => $row['batch_code'],
                    'missing' => implode(', ', $row['missing']),
                ]), __('Key data missing'));
            }
        }

        return RequirementResult::met($this, $scope);
    }
}
