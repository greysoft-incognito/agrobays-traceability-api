<?php

namespace Tests\Feature\Assurance;

use App\Core\Access\Models\AccessLog;
use App\Core\Assurance\Models\ValidationRun;
use App\Core\Genealogy\Models\Batch;
use App\Core\Genealogy\Models\BatchLink;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Profiles\DomesticMovement\DomesticMovementV1;
use App\Trace\Assurance\LineageSnapshotBuilder;
use App\Trace\Assurance\ProfilePublisher;
use Illuminate\Database\QueryException;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\Concerns\BuildsAssuranceChains;
use Tests\TestCase;

class ValidationRunTest extends TestCase
{
    use BuildsAssuranceChains;

    protected function setUp(): void
    {
        parent::setUp();

        Sanctum::actingAs($this->memberOf($this->eggTenant(), AccessLevel::OPERATOR));
        $this->buildChains();
    }

    public function test_profiles_list_enabled_and_available_ones(): void
    {
        $this->getJson('/api/v1/profiles')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'domestic-movement')
            ->assertJsonPath('data.0.status', 'enabled')
            ->assertJsonPath('data.0.latest_version_id', $this->domestic->id)
            ->assertJsonPath('data.1.slug', 'eu-deforestation')
            ->assertJsonPath('data.1.status', 'available')
            ->assertJsonPath('data.2.slug', 'us-food-safety')
            ->assertJsonPath('data.2.status', 'available')
            ->assertJsonPath('meta.total', 3);

        $this->getJson("/api/v1/profile-versions/{$this->domestic->id}")
            ->assertOk()
            ->assertJsonPath('data.version', '1.0')
            ->assertJsonPath('data.locked', true)
            ->assertJsonPath('data.contract.rules.3', 'links.balanced');
    }

    public function test_a_batch_that_meets_every_requirement(): void
    {
        $response = $this->validate('AB-0001')
            ->assertCreated()
            ->assertJsonPath('data.status', 'met')
            ->assertJsonPath('data.met', 4)
            ->assertJsonPath('data.total', 4)
            ->assertJsonPath('data.headline', 'AB-0001 meets Domestic Movement')
            ->assertJsonPath('data.summary', 'Every requirement holds across 1 harvest batch, 1 collection lot and 1 graded lot.')
            ->assertJsonPath('data.blocking_subject', null);

        $actor = $this->tenantContext()->runAs($this->tenant, fn () => $this->verifiedFarm->actor);
        $this->assertSame("Danjuma Layers ({$actor->code})", $response->json('data.requirements.1.scope'));
        $this->assertSame(64, strlen($response->json('data.snapshot_hash')));

        $this->getJson("/api/v1/validation-runs/latest?batch_code=AB-0001&profile_version_id={$this->domestic->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $response->json('data.id'));

        $log = $this->tenantContext()->runAs($this->tenant, fn () => AccessLog::where('action', 'validation.run')->sole());
        $this->assertSame('AB-0001', $log->subject_ref);
    }

    public function test_gaps_name_what_to_fix(): void
    {
        $actor = $this->tenantContext()->runAs($this->tenant, fn () => $this->pendingFarm->actor);

        $response = $this->validate('AB-0003')
            ->assertCreated()
            ->assertJsonPath('data.status', 'gaps')
            ->assertJsonPath('data.met', 2)
            ->assertJsonPath('data.headline', 'AB-0003 has 2 gaps')
            ->assertJsonPath('data.requirements.1.result', 'gap')
            ->assertJsonPath('data.requirements.1.subject', $actor->code)
            ->assertJsonPath('data.requirements.3.result', 'gap')
            ->assertJsonPath('data.requirements.3.subject', 'G-0002-A')
            ->assertJsonPath('data.blocking_subject', ['kind' => 'actor', 'ref' => $actor->code, 'label' => 'Rigasa Poultry']);

        $this->assertStringStartsWith('Verification pending since', $response->json('data.requirements.1.fix'));
        $this->assertStringContainsString('Recount, or record a correction event.', $response->json('data.requirements.3.fix'));
        $this->assertSame("The gaps trace back to Rigasa Poultry ({$actor->code}) and G-0002-A.", $response->json('data.summary'));
    }

    public function test_a_lineage_too_large_to_read_in_full_is_a_gap(): void
    {
        $event = $this->recordEvent($this->tenant);

        $this->tenantContext()->runAs($this->tenant, function () use ($event) {
            $blend = Batch::create(['code' => 'BL-0001', 'kind' => 'lot', 'stage' => 'aggregation', 'quantity' => 300, 'unit' => 'crate', 'produced_at' => now(), 'created_by_event_id' => $event->id]);

            foreach (range(1, LineageSnapshotBuilder::MAX_ANCESTORS + 1) as $index) {
                $input = Batch::create(['code' => sprintf('IN-%04d', $index), 'kind' => 'lot', 'stage' => 'aggregation', 'quantity' => 1, 'unit' => 'crate', 'produced_at' => now(), 'created_by_event_id' => $event->id]);

                BatchLink::create(['parent_id' => $input->id, 'child_id' => $blend->id, 'kind' => 'merge', 'quantity' => 1, 'unit' => 'crate', 'event_id' => $event->id]);
            }
        });

        $this->validate('BL-0001')
            ->assertCreated()
            ->assertJsonPath('data.status', 'gaps')
            ->assertJsonPath('data.requirements.0.title', 'Complete lineage')
            ->assertJsonPath('data.requirements.0.result', 'gap')
            ->assertJsonPath('data.requirements.0.gap_label', 'Lineage too large');

        $run = $this->tenantContext()->runAs($this->tenant, fn () => ValidationRun::latest('id')->first());
        $this->assertSame(['batches'], $run->snapshot['truncated']);
    }

    public function test_a_complete_lineage_adds_no_requirement(): void
    {
        $this->validate('AB-0001')->assertJsonPath('data.total', 4);

        $run = $this->tenantContext()->runAs($this->tenant, fn () => ValidationRun::sole());
        $this->assertArrayNotHasKey('truncated', $run->snapshot);
    }

    public function test_lots_are_checked_as_they_stand(): void
    {
        $this->getJson('/api/v1/validation-runs/lots')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['lot_code' => 'G-0001-A', 'farm' => 'Danjuma Layers Farm', 'crates' => 2, 'status' => 'met', 'gap_count' => 0, 'gaps_summary' => null])
            ->assertJsonFragment(['lot_code' => 'G-0002-A', 'status' => 'gaps', 'gap_count' => 2, 'gaps_summary' => 'Actor not verified · Over-allocated']);

        $this->assertSame(0, $this->tenantContext()->runAs($this->tenant, fn () => ValidationRun::count()));
    }

    public function test_runs_are_refused_for_unknown_batches_and_disabled_profiles(): void
    {
        $this->validate('AB-9999')->assertUnprocessable()->assertJsonValidationErrors('batch_code');

        $this->tenant->update(['settings' => [...$this->tenant->settings->all(), 'active_profile' => null]]);

        $this->validate('AB-0001')->assertUnprocessable()->assertJsonValidationErrors('profile_version_id');
    }

    public function test_buyers_cannot_run_checks(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->validate('AB-0001')->assertForbidden();
        $this->getJson('/api/v1/validation-runs/lots')->assertForbidden();
    }

    public function test_runs_are_append_only(): void
    {
        $id = $this->validate('AB-0001')->json('data.id');

        $this->expectException(QueryException::class);

        $this->tenantContext()->runAs($this->tenant, fn () => ValidationRun::findOrFail($id)->update(['met' => 0]));
    }

    public function test_a_published_version_is_locked(): void
    {
        $changed = new class extends DomesticMovementV1
        {
            public function contract(): array
            {
                return [...parent::contract(), 'submission' => 'Changed after publishing.'];
            }
        };

        $this->expectException(RuntimeException::class);

        app(ProfilePublisher::class)->publish($changed);
    }
}
