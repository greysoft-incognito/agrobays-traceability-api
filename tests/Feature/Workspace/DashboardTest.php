<?php

namespace Tests\Feature\Workspace;

use App\Core\Capture\Models\FieldDevice;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsAssuranceChains;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use BuildsAssuranceChains;

    protected User $operator;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-11-26 10:00:00');

        $this->operator = $this->memberOf($this->eggTenant(), AccessLevel::OPERATOR);
        Sanctum::actingAs($this->operator);
        $this->buildChains();

        $this->tenantContext()->runAs($this->tenant, fn () => FieldDevice::create([
            'device_id' => 'phone-1',
            'user_id' => $this->operator->id,
            'queued' => 3,
            'last_seen_at' => now()->subHours(3),
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_the_week_is_summarised_from_recorded_events(): void
    {
        $response = $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.week', ['start' => '2026-11-23', 'end' => '2026-11-28'])
            ->assertJsonPath('data.stats.collected', ['crates' => 3, 'farms' => 2, 'daily' => [0, 0, 0, 3, 0, 0]])
            ->assertJsonPath('data.stats.packed', ['crates' => 4, 'rejected' => 0, 'flagged' => 1])
            ->assertJsonPath('data.stats.ready', ['crates' => 2, 'of' => 4, 'with_gaps' => 2])
            ->assertJsonPath('data.stats.unsynced', ['events' => 3, 'devices' => 1])
            ->assertJsonPath('data.cycle.status_label', 'Packing in progress')
            ->assertJsonPath('data.cycle.steps.0.detail', 'Thu · 2 farm batches')
            ->assertJsonPath('data.cycle.steps.1.detail', 'Thu · 2 lots')
            ->assertJsonPath('data.cycle.steps.3', ['key' => 'packed', 'label' => 'Packed', 'detail' => 'Thu · 4 crates, 3 unsynced', 'state' => 'current'])
            ->assertJsonPath('data.cycle.steps.4.state', 'upcoming')
            ->assertJsonPath('data.cycle.steps.4.detail', 'Not dispatched yet')
            ->assertJsonCount(8, 'data.activity');

        $packs = collect($response->json('data.activity'))->where('type', 'crates.packed')->pluck('batch_code')->sort()->values()->all();
        $this->assertSame(['AB-0001', 'AB-0003'], $packs);
    }

    public function test_gaps_and_offline_phones_need_attention(): void
    {
        $attention = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.attention');
        $actor = $this->tenantContext()->runAs($this->tenant, fn () => $this->pendingFarm->actor);

        $this->assertSame(['unverified_actor', 'quantity_breach', 'device_offline'], array_column($attention, 'kind'));
        $this->assertSame('Rigasa Poultry is not verified', $attention[0]['title']);
        $this->assertSame('Blocks certificates for 2 crates, AB-0003 to AB-0004', $attention[0]['detail']);
        $this->assertSame(['screen' => 'actor', 'ref' => $actor->code], $attention[0]['link']);
        $this->assertSame(['screen' => 'validation', 'ref' => 'AB-0003'], $attention[1]['link']);
        $this->assertSame("{$this->operator->fullname}'s phone is offline", $attention[2]['title']);
        $this->assertSame('Since Thu 07:00 · 3 events queued', $attention[2]['detail']);
    }

    public function test_buyers_see_codes_instead_of_names(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));
        $actor = $this->tenantContext()->runAs($this->tenant, fn () => $this->pendingFarm->actor);

        $attention = $this->getJson('/api/v1/dashboard')->assertOk()->json('data.attention');

        $this->assertSame("{$actor->code} is not verified", $attention[0]['title']);
        $this->assertSame('A field phone is offline', $attention[2]['title']);
    }

    public function test_rejects_and_breakage_at_grading_count_as_rejected(): void
    {
        $this->harvest('H-0003', $this->verifiedFarm, 3)->assertCreated();
        $this->receive('AG-0003', ['H-0003' => 3])->assertCreated();
        $this->grade('AG-0003', 3, ['G-0003-A' => ['A', 1], 'G-0003-R' => ['reject', 1]], loss: 1)->assertCreated();

        $this->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('data.stats.packed.rejected', 2)
            ->assertJsonPath('data.cycle.steps.2.detail', 'Thu · 3 lots graded');
    }

    public function test_an_empty_week(): void
    {
        $this->getJson('/api/v1/dashboard?week=2026-11-10')
            ->assertOk()
            ->assertJsonPath('data.week.start', '2026-11-09')
            ->assertJsonPath('data.stats.collected', ['crates' => 0, 'farms' => 0, 'daily' => [0, 0, 0, 0, 0, 0]])
            ->assertJsonPath('data.stats.ready', ['crates' => 0, 'of' => 0, 'with_gaps' => 0])
            ->assertJsonPath('data.cycle.status_label', 'No activity yet this week')
            ->assertJsonPath('data.cycle.steps.0.state', 'upcoming')
            ->assertJsonCount(0, 'data.activity');
    }
}
