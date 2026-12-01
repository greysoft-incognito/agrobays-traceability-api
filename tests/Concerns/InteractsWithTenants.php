<?php

namespace Tests\Concerns;

use App\Core\Capture\Models\Event;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Models\User;

trait InteractsWithTenants
{
    protected function memberOf(Tenant $tenant, AccessLevel $level = AccessLevel::CLIENT_ADMIN): User
    {
        return User::factory()->create()->joinTenant($tenant, $level);
    }

    protected function tenantContext(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function recordEvent(Tenant $tenant, array $attributes = []): Event
    {
        return $this->tenantContext()->runAs($tenant, fn () => Event::create([
            'type' => 'storage.recorded',
            'stage' => 'storage',
            'schema_version' => 1,
            'occurred_at' => now(),
            'payload' => ['batch_code' => 'AG-0001', 'location' => 'Cold room 1'],
            ...$attributes,
        ]));
    }
}
