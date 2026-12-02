<?php

namespace Tests\Feature\Field;

use App\Core\Capture\DeviceCodeAllocator;
use App\Core\Capture\Models\DeviceCodeRange;
use App\Core\Capture\Models\FieldDevice;
use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Helpers\Provider;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected User $operator;

    protected Origin $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        $this->operator = $this->memberOf($this->tenant, AccessLevel::OPERATOR);
        $this->farm = $this->origin($this->tenant, ['code' => 'ORG-0001', 'name' => 'Danjuma Layers Farm']);
        $this->tenantContext()->runAs($this->tenant, fn () => Actor::factory()->verified()->create(['user_id' => $this->operator->id]));

        Sanctum::actingAs($this->operator);
    }

    public function test_a_device_pushes_a_queue_and_each_event_gets_its_own_result(): void
    {
        $harvest = $this->envelope('harvest.collected', [
            'batch_code' => 'H-0001',
            'origin_code' => 'ORG-0001',
            'commodity' => 'eggs',
            'quantity' => $this->crates(1),
            'collected_on' => now()->toDateString(),
        ]);
        $broken = $this->envelope('harvest.collected', ['batch_code' => 'H-0002']);
        $receive = $this->envelope('lot.received', [
            'lot_code' => 'AG-0001',
            'inputs' => [['batch_code' => 'H-0001', 'quantity' => $this->crates(3)]],
            'custody_model' => 'segregated',
        ]);

        $response = $this->postJson('/api/v1/events/sync', ['device_id' => 'phone-1', 'events' => [$harvest, $broken, $receive, $harvest]])
            ->assertOk()
            ->assertJsonPath('data.results.0.status', 'accepted')
            ->assertJsonPath('data.results.1.status', 'rejected')
            ->assertJsonPath('data.results.1.flags.0.code', 'invalid')
            ->assertJsonPath('data.results.2.status', 'flagged')
            ->assertJsonPath('data.results.2.flags.0.code', 'over_allocated')
            ->assertJsonPath('data.results.3.status', 'duplicate');

        $this->assertSame($harvest['id'], $response->json('data.results.0.id'));
    }

    public function test_an_origin_registered_in_the_field_becomes_an_origin(): void
    {
        $this->postJson('/api/v1/events/sync', ['device_id' => 'phone-1', 'events' => [
            $this->envelope('origin.registered', [
                'origin_code' => 'ORG-0040',
                'name' => 'Hauwa Poultry',
                'kind' => 'point',
                'geometry' => ['type' => 'Point', 'coordinates' => [7.43, 10.47]],
                'accuracy_m' => 5,
                'capture_method' => 'gps',
            ]),
        ]])->assertOk()->assertJsonPath('data.results.0.status', 'accepted');

        $origin = $this->tenantContext()->runAs($this->tenant, fn () => Origin::with('actor')->where('code', 'ORG-0040')->sole());

        $this->assertSame('Hauwa Poultry', $origin->name);
        $this->assertSame($this->operator->id, $origin->actor->user_id);
    }

    public function test_bootstrap_hands_a_device_its_reference_data_work_and_codes(): void
    {
        $this->harvest('H-0001', $this->farm, 2)->assertCreated();
        $this->receive('AG-0001', ['H-0001' => 2])->assertCreated();
        $this->harvest('H-0002', $this->farm, 3)->assertCreated();

        $response = $this->getJson('/api/v1/sync/bootstrap', ['X-Device-Id' => 'phone-1'])
            ->assertOk()
            ->assertJsonPath('data.actor.tenant.id', $this->tenant->id)
            ->assertJsonPath('data.commodity.key', 'eggs')
            ->assertJsonPath('data.origins.0.id', 'ORG-0001')
            ->assertJsonPath('data.origins.0.geometry.0.latitude', 10.5105)
            ->assertJsonCount(6, 'data.label_ranges');

        $feed = collect($response->json('data.dictionary'))->firstWhere('key', 'feed.type');
        $this->assertSame(['enum', ['origin']], [$feed['value_type'], $feed['subjects']]);
        $this->assertNotEmpty($feed['options']);

        $batches = collect($response->json('data.batches'))->keyBy('code');

        $this->assertArrayNotHasKey('H-0001', $batches->all());
        $this->assertSame(['H-0001'], $batches['AG-0001']['parents']);
        $this->assertSame('ORG-0001', $batches['H-0002']['origin_id']);
        $this->assertEqualsCanonicalizing(['tsk_receive_H-0002', 'tsk_grade_AG-0001'], collect($response->json('data.tasks'))->pluck('id')->all());

        $ranges = collect($response->json('data.label_ranges'))->keyBy('prefix');
        $this->assertSame(DeviceCodeAllocator::BLOCK_SIZE, $ranges['H']['to'] - $ranges['H']['from'] + 1);

        $again = $this->getJson('/api/v1/sync/bootstrap?since='.urlencode($response->json('data.cursor')), ['X-Device-Id' => 'phone-1'])
            ->assertOk()
            ->assertJsonPath('data.batches', [])
            ->assertJsonPath('data.tasks', []);

        $this->assertSame($response->json('data.label_ranges'), $again->json('data.label_ranges'));
    }

    public function test_bootstrap_stops_at_the_field_download_limit(): void
    {
        Provider::config(['field_download_limit' => 50]);
        $this->tenantContext()->runAs($this->tenant, fn () => Origin::factory()->count(50)->create());

        $this->getJson('/api/v1/sync/bootstrap', ['X-Device-Id' => 'phone-1'])
            ->assertOk()
            ->assertJsonCount(50, 'data.origins');
    }

    public function test_a_device_gets_a_new_block_once_most_of_its_codes_are_spent(): void
    {
        $small = $this->tenantContext()->runAs($this->tenant, fn () => DeviceCodeRange::create([
            'user_id' => $this->operator->id, 'device_id' => 'phone-1', 'prefix' => 'H', 'first' => 1, 'last' => 4, 'width' => 4,
        ]));

        $this->harvest('H-0001', $this->farm, 1)->assertCreated();
        $this->harvest('H-0002', $this->farm, 1)->assertCreated();
        $this->harvest('H-0003', $this->farm, 1)->assertCreated();

        $ranges = collect($this->getJson('/api/v1/sync/bootstrap', ['X-Device-Id' => 'phone-1'])->json('data.label_ranges'))->keyBy('prefix');

        $this->assertSame(DeviceCodeAllocator::BLOCK_SIZE, $ranges['H']['to'] - $ranges['H']['from'] + 1);
        $this->assertNotSame($small->last, $ranges['H']['to']);
    }

    public function test_label_codes_are_reserved_for_printing(): void
    {
        $first = $this->postJson('/api/v1/label-codes/reserve', ['count' => 100])
            ->assertCreated()
            ->assertJsonPath('data.prefix', 'AB')
            ->assertJsonPath('data.first_code', 'AB-0001')
            ->assertJsonPath('data.last_code', 'AB-0100');

        $this->postJson('/api/v1/label-codes/reserve', ['count' => 10])
            ->assertCreated()
            ->assertJsonPath('data.from', $first->json('data.to') + 1);
    }

    public function test_a_device_reports_the_events_it_still_holds(): void
    {
        $harvest = $this->envelope('harvest.collected', [
            'batch_code' => 'H-0001',
            'origin_code' => 'ORG-0001',
            'commodity' => 'eggs',
            'quantity' => $this->crates(1),
            'collected_on' => now()->toDateString(),
        ]);

        $this->postJson('/api/v1/events/sync', ['device_id' => 'phone-1', 'queued' => 4, 'events' => [$harvest]])->assertOk();
        $this->getJson('/api/v1/sync/bootstrap', ['X-Device-Id' => 'phone-1'])->assertOk();

        $device = $this->tenantContext()->runAs($this->tenant, fn () => FieldDevice::where('device_id', 'phone-1')->sole());

        $this->assertSame(4, $device->queued);
        $this->assertSame($this->operator->id, $device->user_id);
        $this->assertTrue($device->last_seen_at->isToday());

        $this->postJson('/api/v1/events/sync', ['device_id' => 'phone-1', 'queued' => 0, 'events' => [$harvest]])->assertOk();

        $this->assertSame(0, $this->tenantContext()->runAs($this->tenant, fn () => $device->fresh()->queued));
    }

    public function test_buyers_cannot_sync(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->getJson('/api/v1/sync/bootstrap')->assertForbidden();
        $this->postJson('/api/v1/events/sync', ['device_id' => 'x', 'events' => []])->assertForbidden();
        $this->postJson('/api/v1/label-codes/reserve', ['count' => 1])->assertForbidden();
    }
}
