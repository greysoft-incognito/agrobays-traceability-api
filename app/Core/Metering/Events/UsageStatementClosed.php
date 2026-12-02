<?php

namespace App\Core\Metering\Events;

use App\Core\Metering\Models\UsageStatement;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Raised once per workspace and month when its usage statement closes. Billing integrations
 * listen for it to raise an invoice.
 */
class UsageStatementClosed
{
    use Dispatchable;

    public function __construct(public Tenant $tenant, public UsageStatement $statement) {}
}
