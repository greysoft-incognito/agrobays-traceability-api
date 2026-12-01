<?php

namespace App\Core\Genealogy\Enums;

/**
 * Quantity and consistency problems found when an event is projected. A flagged event is kept,
 * and the flag tells reviewers what to look at.
 */
enum EventFlag: string
{
    case OVER_ALLOCATED = 'over_allocated';
    case MASS_BALANCE_MISMATCH = 'mass_balance_mismatch';
    case QUANTITY_MISMATCH = 'quantity_mismatch';
    case UNIT_MISMATCH = 'unit_mismatch';
    case UNKNOWN_GRADE = 'unknown_grade';
    case ALREADY_DISPATCHED = 'already_dispatched';
    case FACT_REJECTED = 'fact_rejected';
    case ORPHANED_BATCH = 'orphaned_batch';
}
