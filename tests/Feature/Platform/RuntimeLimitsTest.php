<?php

namespace Tests\Feature\Platform;

use App\Core\Tenancy\Models\Tenant;
use App\Helpers\Provider;
use App\Http\Middleware\LimitQueryTime;
use App\Support\RuntimeLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\Response;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RuntimeLimitsTest extends TestCase
{
    use InteractsWithTenants;

    protected function tearDown(): void
    {
        DB::statement('reset statement_timeout');

        parent::tearDown();
    }

    public function test_the_defaults_come_from_the_configurations(): void
    {
        $this->assertSame(500, RuntimeLimits::fieldDownload());
        $this->assertSame(30, RuntimeLimits::queryTimeout());
    }

    public function test_values_out_of_range_are_kept_in_range(): void
    {
        Provider::config(['field_download_limit' => 10, 'query_timeout' => 9000]);

        $this->assertSame(50, RuntimeLimits::fieldDownload());
        $this->assertSame(300, RuntimeLimits::queryTimeout());
    }

    public function test_platform_admins_save_limits_within_their_maximum(): void
    {
        $this->artisan('app:sync-roles');
        $admin = $this->grantPlatformRoles($this->memberOf(Tenant::factory()->create()));

        Sanctum::actingAs($admin->fresh());
        $this->postJson('/api/v1/admin/configurations', ['query_timeout' => 301])->assertJsonValidationErrors('query_timeout');

        Sanctum::actingAs($admin->fresh());
        $this->postJson('/api/v1/admin/configurations', ['query_timeout' => 45, 'field_download_limit' => 1000])->assertStatus(202);

        $this->assertSame(45, RuntimeLimits::queryTimeout());
        $this->assertSame(1000, RuntimeLimits::fieldDownload());
    }

    public function test_api_requests_run_under_the_query_timeout_and_reset_after(): void
    {
        Provider::config(['query_timeout' => 12]);

        $this->assertSame('12s', $this->timeoutDuringRequest());
        $this->assertSame('0', DB::selectOne('show statement_timeout')->statement_timeout);
    }

    public function test_a_zero_timeout_turns_the_limit_off(): void
    {
        Provider::config(['query_timeout' => 0]);

        $this->assertSame('0', $this->timeoutDuringRequest());
    }

    protected function timeoutDuringRequest(): string
    {
        $middleware = new LimitQueryTime;
        $request = Request::create('/api/v1/auth/me');
        $seen = null;

        $response = $middleware->handle($request, function () use (&$seen) {
            $seen = DB::selectOne('show statement_timeout')->statement_timeout;

            return new Response;
        });
        $middleware->terminate($request, $response);

        return $seen;
    }
}
