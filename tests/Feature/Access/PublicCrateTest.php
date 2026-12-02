<?php

namespace Tests\Feature\Access;

use App\Core\Access\Models\AccessLog;
use App\Core\Access\Models\PublicCode;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Enums\TenantStatus;
use App\Core\Tenancy\Models\Tenant;
use App\Support\Templates\ContentTemplates;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class PublicCrateTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected Origin $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        $this->farm = $this->origin($this->tenant, ['code' => 'ORG-0001', 'name' => 'Danjuma Layers Farm']);
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $this->harvest('H-0001', $this->farm, 2);
        $this->receive('AG-0001', ['H-0001' => 2]);
        $this->grade('AG-0001', 2, ['G-0001-A' => ['A', 2]], facts: [
            ['key' => 'hygiene.shell_clean', 'value' => true],
            ['key' => 'hygiene.cracks_checked', 'value' => true],
        ]);
        $this->pack('G-0001-A', ['AB-0001', 'AB-0002'])->assertCreated();

        $this->app['auth']->forgetGuards();
    }

    public function test_a_shopper_sees_the_crate_journey_without_names(): void
    {
        $response = $this->getJson('/api/v1/public/crates/ab-0001')
            ->assertOk()
            ->assertJsonPath('data.code', 'AB-0001')
            ->assertJsonPath('data.traced', true)
            ->assertJsonPath('data.journey.2.title', 'Hygiene check passed, graded A')
            ->assertJsonPath('data.journey.3.current', true);

        $facts = collect($response->json('data.facts'))->pluck('value', 'label');

        $pseudonym = $this->tenantContext()->runAs($this->tenant, fn () => $this->farm->actor->pseudonym);

        $this->assertSame($pseudonym, $facts['Farm']);
        $this->assertSame('A · 30 eggs', $facts['Grade']);
        $this->assertStringNotContainsString('Danjuma', $response->getContent());

        $log = $this->tenantContext()->runAs($this->tenant, fn () => AccessLog::where('action', 'crate.public_read')->sole());
        $this->assertSame('public', $log->channel->value);
        $this->assertNull($log->user_id);
    }

    public function test_the_farm_name_shows_only_with_consent(): void
    {
        $this->tenantContext()->runAs($this->tenant, fn () => $this->farm->actor->update(['discloses_name_publicly' => true]));

        $response = $this->getJson('/api/v1/public/crates/AB-0001')->assertOk();

        $this->assertSame('Danjuma Layers Farm', collect($response->json('data.facts'))->firstWhere('label', 'Farm')['value']);
        $this->assertStringContainsString('agreed', $response->json('data.privacy_note'));
    }

    public function test_the_privacy_note_follows_the_admins_wording(): void
    {
        app(ContentTemplates::class)->saveText('crate_page', ['privacy_pseudonymous' => 'No names on :app_name.'], null);

        $this->getJson('/api/v1/public/crates/AB-0001')
            ->assertOk()
            ->assertJsonPath('data.privacy_note', 'No names on '.config('app.name').'.');
    }

    public function test_a_code_printed_by_two_workspaces_needs_the_workspace(): void
    {
        $other = Tenant::factory()->create(['slug' => 'cocoa-coop', 'settings' => ['public_lookup' => true]]);
        $event = $this->recordEvent($other);

        $this->tenantContext()->runAs($other, function () use ($other, $event) {
            $crate = Batch::create([
                'code' => 'AB-0001',
                'kind' => 'crate',
                'stage' => 'distribution',
                'quantity' => 1,
                'unit' => 'crate',
                'produced_at' => now(),
                'created_by_event_id' => $event->id,
            ]);

            PublicCode::create(['code' => 'AB-0001', 'tenant_id' => $other->id, 'batch_id' => $crate->id]);
        });

        $this->getJson('/api/v1/public/crates/AB-0001')->assertNotFound();
        $this->getJson('/api/v1/public/crates/ab-0001?tenant=eggs-agrobays')
            ->assertOk()
            ->assertJsonPath('data.traced', true);

        $other->update(['status' => TenantStatus::SUSPENDED]);

        $this->getJson('/api/v1/public/crates/AB-0001')->assertOk()->assertJsonPath('data.traced', true);
    }

    public function test_unknown_codes_and_closed_workspaces_are_not_found(): void
    {
        $this->getJson('/api/v1/public/crates/AB-9999')->assertNotFound();

        $this->tenant->update(['settings' => $this->tenant->settings->put('public_lookup', false)]);

        $this->getJson('/api/v1/public/crates/AB-0001')->assertNotFound();
    }
}
