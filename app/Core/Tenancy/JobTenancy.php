<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Models\Tenant;

/**
 * Starts every queued job with no tenant and puts back the one that was active before it,
 * so a worker never carries one job's tenant into the next and a sync job leaves its request's tenant alone.
 */
class JobTenancy
{
    /**
     * @var list<Tenant|null>
     */
    protected array $previous = [];

    public function __construct(protected TenantContext $context) {}

    public function starting(): void
    {
        $this->previous[] = $this->context->tenant();
        $this->context->clear();
    }

    public function finished(): void
    {
        $previous = array_pop($this->previous);

        $previous ? $this->context->set($previous) : $this->context->clear();
    }
}
