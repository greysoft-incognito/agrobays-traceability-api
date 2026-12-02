<?php

namespace Tests\Feature\Platform;

use App\Core\Metering\Events\UsageStatementClosed;
use App\Core\Metering\Models\UsageStatement;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Helpers\Provider;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class UsageMeteringTest extends TestCase
{
    use InteractsWithTenants;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        config(['laravel-dbconfig.disable_cache' => true]);
        $this->tenant = Tenant::where('slug', 'eggs-agrobays')->sole();
    }

    protected function phoneSyncs(string $deviceId): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR), ['*']);

        $this->getJson('/api/v1/sync/bootstrap', ['X-Device-Id' => $deviceId])->assertOk();
    }

    public function test_each_device_counts_once_a_month(): void
    {
        $this->travelTo('2026-11-03 09:00');
        $this->phoneSyncs('phone-a');
        $this->phoneSyncs('phone-a');
        $this->phoneSyncs('phone-b');

        $this->travelTo('2026-12-02 09:00');
        $this->phoneSyncs('phone-a');

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN), ['*']);

        $this->getJson('/api/v1/usage')
            ->assertOk()
            ->assertJsonPath('current.month', '2026-12-01')
            ->assertJsonPath('current.active_devices', 1)
            ->assertJsonCount(0, 'data');
    }

    public function test_closing_a_month_prices_it_once_and_raises_the_billing_hook(): void
    {
        Event::fake([UsageStatementClosed::class]);
        Provider::config(['billing_device_rate' => 1500, 'billing_currency' => 'NGN']);

        $this->travelTo('2026-11-10 09:00');
        $this->phoneSyncs('phone-a');
        $this->phoneSyncs('phone-b');

        $this->travelTo('2026-12-01 02:00');
        $this->artisan('usage:close')->expectsOutputToContain('Eggs@Agrobays: 2 active devices in 2026-11.')->assertSuccessful();
        $this->artisan('usage:close 2026-11')->assertSuccessful();
        $this->artisan('usage:close 2026-12')->assertFailed();

        Event::assertDispatchedTimes(UsageStatementClosed::class, 1);

        $statement = $this->tenantContext()->runAs($this->tenant, fn () => UsageStatement::sole());

        $this->assertSame(2, $statement->active_devices);
        $this->assertSame('3000.00', $statement->amount);
        $this->assertSame('NGN', $statement->currency);

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN), ['*']);

        $this->getJson('/api/v1/usage')
            ->assertOk()
            ->assertJsonPath('data.0.month', '2026-11-01')
            ->assertJsonPath('data.0.closed', true)
            ->assertJsonPath('data.0.amount', '3000.00');
    }

    public function test_platform_admins_see_usage_for_every_workspace(): void
    {
        $this->travelTo('2026-11-10 09:00');
        $this->phoneSyncs('phone-a');
        $other = Tenant::factory()->create(['name' => 'Another client']);

        $this->artisan('app:sync-roles');
        Sanctum::actingAs($this->grantPlatformRoles($this->memberOf(Tenant::platform()))->fresh());

        $this->getJson('/api/v1/admin/usage?month=2026-11')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['slug' => 'eggs-agrobays'])
            ->assertJsonPath('data.0.workspace.slug', $other->slug)
            ->assertJsonPath('data.0.active_devices', 0)
            ->assertJsonPath('data.1.active_devices', 1)
            ->assertJsonPath('data.1.closed', false);
    }

    public function test_operators_cannot_read_billing(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR), ['*']);

        $this->getJson('/api/v1/usage')->assertForbidden();
    }
}
