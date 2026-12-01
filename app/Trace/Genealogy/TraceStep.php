<?php

namespace App\Trace\Genealogy;

use App\Core\Genealogy\Models\Batch;

/**
 * A batch reached from a traced batch: how many links away it is, and the share of the traced
 * batch it accounts for (backward) or receives (forward).
 */
final class TraceStep
{
    public function __construct(
        public readonly Batch $batch,
        public readonly int $depth,
        public readonly float $share,
    ) {}
}
