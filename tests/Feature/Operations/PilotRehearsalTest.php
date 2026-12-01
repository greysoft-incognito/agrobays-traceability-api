<?php

namespace Tests\Feature\Operations;

use App\Core\Capture\Models\Event;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Tests\TestCase;

class PilotRehearsalTest extends TestCase
{
    public function test_a_rehearsed_week_traces_every_crate_and_leaves_no_rows(): void
    {
        $this->artisan('pilot:rehearse')
            ->expectsOutputToContain('Rehearsal data rolled back.')
            ->assertSuccessful();

        $this->assertSame(0, $this->events());
    }

    public function test_keep_leaves_the_rehearsal_in_the_workspace(): void
    {
        $this->artisan('pilot:rehearse', ['--keep' => true])->assertSuccessful();

        $this->assertGreaterThan(0, $this->events());
    }

    public function test_an_unknown_workspace_is_refused(): void
    {
        $this->artisan('pilot:rehearse', ['tenant' => 'nowhere'])
            ->expectsOutputToContain('Workspace nowhere was not found')
            ->assertFailed();
    }

    protected function events(): int
    {
        return app(TenantContext::class)->runAs(
            Tenant::where('slug', 'eggs-agrobays')->sole(),
            fn () => Event::query()->count(),
        );
    }
}
