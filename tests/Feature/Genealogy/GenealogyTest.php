<?php

namespace Tests\Feature\Genealogy;

use App\Core\Capture\Models\Event;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CapturesChainEvents;
use Tests\TestCase;

class GenealogyTest extends TestCase
{
    use CapturesChainEvents;

    protected Tenant $tenant;

    protected Origin $danjuma;

    protected Origin $kakuri;

    /**
     * Two farms merge into one lot, which is graded and packed into crates.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = $this->eggTenant();
        $this->danjuma = $this->origin($this->tenant, ['code' => 'ORG-0001', 'name' => 'Danjuma Layers Farm']);
        $this->kakuri = $this->origin($this->tenant, ['code' => 'ORG-0002', 'name' => 'Kakuri Layers']);
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $this->harvest('H-0001', $this->danjuma, 30)->assertCreated();
        $this->harvest('H-0002', $this->kakuri, 10)->assertCreated();
        $this->receive('AG-0001', ['H-0001' => 30, 'H-0002' => 10], 'mass_balance')->assertCreated();
        $this->grade('AG-0001', 40, ['G-0001-A' => ['A', 36], 'G-0001-R' => ['reject', 3]], loss: 1)->assertCreated();
        $this->pack('G-0001-A', ['AB-0001', 'AB-0002', 'AB-0003'])->assertCreated();
    }

    public function test_a_crate_traces_back_to_each_farm_by_share(): void
    {
        $response = $this->getJson('/api/v1/batches/AB-0001/trace')->assertOk();
        $steps = collect($response->json('data'))->keyBy('code');

        $this->assertSame(['G-0001-A', 'AG-0001', 'H-0001', 'H-0002'], $steps->keys()->all());
        $this->assertEqualsWithDelta(1.0, $steps['G-0001-A']['share'], 1e-6);
        $this->assertEqualsWithDelta(0.75, $steps['H-0001']['share'], 1e-6);
        $this->assertEqualsWithDelta(0.25, $steps['H-0002']['share'], 1e-6);
        $this->assertSame(3, $steps['H-0001']['depth']);
    }

    public function test_a_harvest_traces_forward_to_the_crates_it_reached(): void
    {
        $response = $this->getJson('/api/v1/batches/H-0002/trace?direction=forward&per_page=3')
            ->assertOk()
            ->assertJsonPath('meta.total', 6);

        $this->assertSame(['AG-0001', 'G-0001-A', 'G-0001-R'], array_column($response->json('data'), 'code'));
        $this->assertEqualsWithDelta(1.0, $response->json('data.0.share'), 1e-6);

        $crates = collect($this->getJson('/api/v1/batches/H-0002/trace?direction=forward&per_page=10')->json('data'))
            ->where('kind', 'crate');

        $this->assertCount(3, $crates);
        $this->assertEqualsWithDelta(1 / 40, $crates->first()['share'], 1e-6);
    }

    public function test_the_genealogy_view_lays_out_stages_with_shares(): void
    {
        $response = $this->getJson('/api/v1/batches/AB-0001/genealogy')
            ->assertOk()
            ->assertJsonPath('data.root', 'AB-0001')
            ->assertJsonPath('data.root_label', 'Crate')
            ->assertJsonPath('data.view', 'full')
            ->assertJsonPath('data.traced_origins', 2)
            ->assertJsonPath('data.detail.commodity_label', 'Table eggs · Grade A')
            ->assertJsonPath('data.detail.origin', 'Danjuma Layers Farm · ORG-0001')
            ->assertJsonPath('data.detail.share', '75% traces to H-0001');

        $stages = collect($response->json('data.stages'))->keyBy('stage');

        $this->assertSame(['harvest', 'aggregation', 'processing', 'distribution'], $stages->keys()->all());
        $this->assertSame('Aggregation · merge', $stages['aggregation']['label']);
        $this->assertSame(['Danjuma Layers Farm', 'Kakuri Layers'], array_column($stages['harvest']['nodes'], 'title'));

        $processing = collect($stages['processing']['nodes'])->keyBy('code');
        $this->assertTrue($processing['G-0001-A']['on_path']);
        $this->assertFalse($processing['G-0001-R']['on_path']);

        $crates = collect($stages['distribution']['nodes'])->keyBy('code');
        $this->assertTrue($crates['AB-0001']['selected']);
        $this->assertSame('1 crate · 30 eggs', $crates['AB-0001']['title']);
        $this->assertCount(3, $crates);

        $this->assertContains(
            ['from' => 'H-0001', 'to' => 'AG-0001', 'kind' => 'merge', 'quantity' => 30],
            $response->json('data.links')
        );
    }

    public function test_buyers_see_pseudonyms_in_the_genealogy(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $response = $this->getJson('/api/v1/batches/AB-0001/genealogy?view=full')
            ->assertOk()
            ->assertJsonPath('data.view', 'buyer')
            ->assertJsonPath('data.detail.inspector', null);

        $this->assertStringNotContainsString('Danjuma', json_encode($response->json('data')));
    }

    public function test_a_correction_rebuilds_the_links_it_replaces(): void
    {
        $lot = $this->tenantContext()->runAs($this->tenant, fn () => Event::where('type', 'lot.received')->firstOrFail());

        $this->capture('entry.corrected', [
            'reason' => 'Kakuri delivered 12 crates, not 10',
            'corrected_type' => 'lot.received',
            'corrected_payload' => [
                'lot_code' => 'AG-0001',
                'inputs' => [
                    ['batch_code' => 'H-0001', 'quantity' => $this->crates(28)],
                    ['batch_code' => 'H-0002', 'quantity' => $this->crates(12)],
                ],
                'custody_model' => 'mass_balance',
            ],
        ], ['supersedes' => $lot->id])
            ->assertCreated()
            ->assertJsonPath('data.status', 'flagged')
            ->assertJsonPath('data.flags.0.flag', 'over_allocated');

        $steps = collect($this->getJson('/api/v1/batches/AB-0001/trace')->json('data'))->keyBy('code');

        $this->assertEqualsWithDelta(0.7, $steps['H-0001']['share'], 1e-6);
        $this->assertEqualsWithDelta(0.3, $steps['H-0002']['share'], 1e-6);

        $this->getJson("/api/v1/events/{$lot->id}")->assertOk()->assertJsonPath('data.superseded_by', fn ($id) => $id !== null);

        $this->capture('entry.corrected', [
            'reason' => 'Again',
            'corrected_type' => 'lot.received',
            'corrected_payload' => $lot->payload,
        ], ['supersedes' => $lot->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supersedes');
    }

    public function test_a_correction_that_renames_a_batch_keeps_used_codes(): void
    {
        $harvest = $this->tenantContext()->runAs($this->tenant, fn () => Event::where('payload->batch_code', 'H-0001')->firstOrFail());

        $this->capture('entry.corrected', [
            'reason' => 'Wrong code',
            'corrected_type' => 'harvest.collected',
            'corrected_payload' => [...$harvest->payload, 'batch_code' => 'H-0009'],
        ], ['supersedes' => $harvest->id])
            ->assertCreated()
            ->assertJsonPath('data.flags.0.flag', 'orphaned_batch');

        $this->getJson('/api/v1/batches/H-0001')->assertOk();
        $this->getJson('/api/v1/batches/H-0009')->assertOk()->assertJsonPath('data.quantity', 30);
    }
}
