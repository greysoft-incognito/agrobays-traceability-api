<?php

namespace Tests\Feature\Genealogy;

use App\Core\Capture\Models\Event;
use App\Core\Dictionary\Models\Fact;
use App\Core\Genealogy\Models\Batch;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class EventCaptureTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected Origin $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        $this->farm = $this->origin($this->tenant, ['code' => 'ORG-0001']);
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));
    }

    public function test_a_harvest_starts_a_batch(): void
    {
        $this->harvest('H-0001', $this->farm, 40)
            ->assertCreated()
            ->assertJsonPath('data.status', 'accepted')
            ->assertJsonPath('data.flags', [])
            ->assertJsonPath('data.summary', 'Collected 40 crates at ORG-0001 as H-0001');

        $this->getJson('/api/v1/batches/H-0001')
            ->assertOk()
            ->assertJsonPath('data.kind', 'harvest')
            ->assertJsonPath('data.stage', 'harvest')
            ->assertJsonPath('data.quantity', 40)
            ->assertJsonPath('data.remaining', 40)
            ->assertJsonPath('data.origin.code', 'ORG-0001')
            ->assertJsonPath('data.commodity.key', 'eggs');
    }

    public function test_resending_an_event_is_idempotent(): void
    {
        $envelope = $this->envelope('harvest.collected', [
            'batch_code' => 'H-0001',
            'origin_code' => 'ORG-0001',
            'commodity' => 'eggs',
            'quantity' => $this->crates(40),
            'collected_on' => '2026-12-01',
        ]);

        $this->postJson('/api/v1/events', $envelope)->assertCreated();
        $this->postJson('/api/v1/events', $envelope)->assertOk()->assertJsonPath('data.id', $envelope['id']);

        $envelope['payload']['quantity'] = $this->crates(41);

        $this->postJson('/api/v1/events', $envelope)->assertConflict();
        $this->assertSame(1, $this->tenantContext()->runAs($this->tenant, fn () => Event::count()));
    }

    public function test_payloads_are_checked_against_the_published_schema(): void
    {
        $this->capture('harvest.collected', ['batch_code' => 'H-0001', 'commodity' => 'eggs'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payload');

        $this->capture('lot.received', ['lot_code' => 'AG-0001', 'inputs' => [], 'custody_model' => 'segregated'], ['stage' => 'harvest'])
            ->assertUnprocessable();
    }

    public function test_references_to_unknown_batches_and_origins_are_rejected(): void
    {
        $this->capture('harvest.collected', [
            'batch_code' => 'H-0001',
            'origin_code' => 'ORG-9999',
            'commodity' => 'eggs',
            'quantity' => $this->crates(40),
            'collected_on' => '2026-12-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('payload.origin_code');

        $this->receive('AG-0001', ['H-0404' => 10])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payload.inputs.0.batch_code');
    }

    public function test_batch_codes_are_unique(): void
    {
        $this->harvest('H-0001', $this->farm, 40)->assertCreated();

        $this->harvest('H-0001', $this->farm, 12)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('payload.batch_code');
    }

    public function test_drawing_more_than_a_batch_holds_is_flagged_not_rejected(): void
    {
        $this->harvest('H-0001', $this->farm, 40);
        $this->receive('AG-0001', ['H-0001' => 30])->assertCreated();

        $this->receive('AG-0002', ['H-0001' => 15])
            ->assertCreated()
            ->assertJsonPath('data.status', 'flagged')
            ->assertJsonPath('data.flags.0.flag', 'over_allocated')
            ->assertJsonPath('data.flags.0.detail', 'Takes 15 crates from H-0001, which has 10 crates left.');
    }

    public function test_grading_must_account_for_everything_taken(): void
    {
        $this->harvest('H-0001', $this->farm, 40);
        $this->receive('AG-0001', ['H-0001' => 40]);

        $this->grade('AG-0001', 40, ['G-0001-A' => ['A', 35], 'G-0001-R' => ['reject', 2]], loss: 1)
            ->assertCreated()
            ->assertJsonPath('data.flags.0.flag', 'mass_balance_mismatch');

        $this->grade('AG-0001', 0, ['G-0002-A' => ['premium', 0]])
            ->assertJsonPath('data.flags.0.flag', 'unknown_grade');
    }

    public function test_facts_on_an_event_are_recorded_against_the_batch(): void
    {
        $this->harvest('H-0001', $this->farm, 40, [
            ['key' => 'harvest.set_aside_pieces', 'value' => 6],
            ['key' => 'made.up', 'value' => 'x'],
        ])->assertCreated()
            ->assertJsonPath('data.status', 'flagged')
            ->assertJsonPath('data.flags.0.flag', 'fact_rejected');

        $facts = $this->tenantContext()->runAs($this->tenant, fn () => Fact::pluck('value', 'key'));

        $this->assertSame(['harvest.set_aside_pieces' => 6], $facts->all());
    }

    public function test_dispatch_and_delivery_change_custody_of_crates(): void
    {
        $this->harvest('H-0001', $this->farm, 2);
        $this->receive('AG-0001', ['H-0001' => 2]);
        $this->grade('AG-0001', 2, ['G-0001-A' => ['A', 2]]);
        $this->pack('G-0001-A', ['AB-0001', 'AB-0002'])->assertCreated()->assertJsonPath('data.flags', []);

        $this->capture('dispatch.sent', [
            'dispatch_code' => 'DS-0001',
            'crate_codes' => ['AB-0001', 'AB-0002'],
            'destination' => ['buyer_ref' => 'BUY-0007'],
        ])->assertCreated();

        $this->capture('crate.assigned', ['crate_code' => 'AB-0001', 'buyer_ref' => 'BUY-0009'])->assertCreated();

        $this->getJson('/api/v1/batches/AB-0001')
            ->assertJsonPath('data.dispatch_code', 'DS-0001')
            ->assertJsonPath('data.holder_ref', 'BUY-0009');

        $this->capture('dispatch.sent', ['dispatch_code' => 'DS-0002', 'crate_codes' => ['AB-0002']])
            ->assertJsonPath('data.flags.0.flag', 'already_dispatched');

        $this->getJson('/api/v1/batches/AB-0001/events')
            ->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.type', 'harvest.collected')
            ->assertJsonPath('data.5.type', 'crate.assigned')
            ->assertJsonPath('data.5.batch_code', 'AB-0001');

        $this->getJson('/api/v1/batches/AB-0001/events?scope=own')->assertJsonCount(3, 'data');
    }

    public function test_buyers_and_auditors_cannot_record_events(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->harvest('H-0001', $this->farm, 40)->assertForbidden();
    }

    public function test_batches_of_another_tenant_are_invisible(): void
    {
        $this->harvest('H-0001', $this->farm, 40)->assertCreated();

        $other = Tenant::factory()->create();
        Sanctum::actingAs($this->memberOf($other));

        $this->getJson('/api/v1/batches/H-0001')->assertNotFound();
        $this->assertSame(0, $this->tenantContext()->runAs($other, fn () => Batch::count()));
    }
}
