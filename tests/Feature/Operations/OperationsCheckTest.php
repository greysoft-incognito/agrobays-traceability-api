<?php

namespace Tests\Feature\Operations;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Enums\SmsProvider;
use App\Helpers\Provider;
use App\Notifications\OperationsAlert;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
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

    public function test_problems_alert_the_people_on_call_once_a_day(): void
    {
        Notification::fake();
        config(['laravel-dbconfig.disable_cache' => true]);
        Provider::config(['ops_alert_emails' => 'ops@example.com, obi@example.com', 'ops_alert_phones' => '+2348000000000']);
        $this->unpublishProfiles();

        $this->artisan('ops:check')->expectsOutputToContain('Alert sent.')->assertFailed();
        $this->artisan('ops:check')->doesntExpectOutputToContain('Alert sent.')->assertFailed();

        Notification::assertSentOnDemandTimes(OperationsAlert::class, 1);
        Notification::assertSentOnDemand(OperationsAlert::class, function (OperationsAlert $alert, array $channels, AnonymousNotifiable $notifiable) {
            return $notifiable->routes['mail'] === ['ops@example.com', 'obi@example.com']
                && $notifiable->routes[SmsProvider::getChannel()] === ['+2348000000000']
                && $channels === ['mail', SmsProvider::getChannel()]
                && str_contains($alert->problems[0], 'is not published');
        });

        $this->travel(25)->hours();
        $this->artisan('ops:check')->expectsOutputToContain('Alert sent.')->assertFailed();

        Notification::assertSentOnDemandTimes(OperationsAlert::class, 2);
    }

    public function test_no_alert_without_recipients(): void
    {
        Notification::fake();
        $this->unpublishProfiles();

        $this->artisan('ops:check')->doesntExpectOutputToContain('Alert sent.')->assertFailed();

        Notification::assertNothingSent();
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
