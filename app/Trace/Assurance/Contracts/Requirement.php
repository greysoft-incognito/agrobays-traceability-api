<?php

namespace App\Trace\Assurance\Contracts;

use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * One rule a profile applies to a lineage snapshot.
 */
interface Requirement
{
    public function key(): string;

    public function title(): string;

    public function check(LineageSnapshot $snapshot): RequirementResult;
}
