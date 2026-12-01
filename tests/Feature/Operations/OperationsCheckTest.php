<?php

namespace Tests\Feature\Operations;

use App\Core\Tenancy\Enums\AccessLevel;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class OperationsCheckTest extends TestCase
{
    use CapturesChainEvents;

    public function test_everything_passes_on_a_seeded_install(): void
    {
        $this->artisan('ops:check')
            ->expectsOutputToContain('All checks passed.')
            ->assertSuccessful();
    }

    public function test_an_unpublished_profile_is_reported(): void
    {
        $this->unpublishProfiles();

        $this->artisan('ops:check')
            ->expectsOutputToContain('is not published. Run `php artisan profiles:publish`.')
            ->assertFailed();
    }

    public function test_failed_and_stuck_jobs_are_reported(): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => fake()->uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'RuntimeException',
            'failed_at' => now(),
        ]);
        DB::table('jobs')->insert([
            'queue' => 'default',
            'payload' => '{}',
            'attempts' => 0,
            'available_at' => now()->subHour()->getTimestamp(),
            'created_at' => now()->subHour()->getTimestamp(),
        ]);

        $this->artisan('ops:check')
            ->expectsOutputToContain('1 queued job failed.')
            ->expectsOutputToContain('1 jobs have waited over 15 minutes.')
            ->assertFailed();
    }

    public function test_flagged_events_are_reported_per_workspace(): void
    {
        $tenant = $this->eggTenant();
        $farm = $this->origin($tenant);
        Sanctum::actingAs($this->memberOf($tenant, AccessLevel::OPERATOR));

        $this->harvest('H-0001', $farm, 1)->assertSuccessful();
        $this->receive('AG-0001', ['H-0001' => 3])->assertJsonPath('data.status', 'flagged');

        $this->artisan('ops:check')
            ->expectsOutputToContain("{$tenant->name}: 1 event flagged in the last 24 hours.")
            ->assertFailed();
    }

    public function test_health_fails_until_a_profile_is_published(): void
    {
        $this->unpublishProfiles();

        $this->get('/up')->assertServerError();

        $this->artisan('profiles:publish')->assertSuccessful();

        $this->get('/up')->assertOk();
    }

    /**
     * Clears the versions the seeder published, past the append-only trigger, inside the test's transaction.
     */
    protected function unpublishProfiles(): void
    {
        DB::statement('ALTER TABLE profile_versions DISABLE TRIGGER USER');
        DB::table('profile_versions')->delete();
        DB::statement('ALTER TABLE profile_versions ENABLE TRIGGER USER');
    }
}
