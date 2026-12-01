<?php

namespace Tests\Feature\Registry;

use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Database\Seeders\EggPilotSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class DictionaryAndFactsTest extends TestCase
{
    use InteractsWithTenants;

    protected Tenant $tenant;

    protected Origin $farm;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::where('slug', 'eggs-agrobays')->firstOrFail();
        $this->farm = $this->tenantContext()->runAs($this->tenant, fn () => Origin::factory()->create());
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR), ['*']);
    }

    public function test_the_egg_pilot_is_configured_entirely_through_data(): void
    {
        $this->getJson('/api/v1/commodities')
            ->assertOk()
            ->assertJsonPath('data.0.key', 'eggs')
            ->assertJsonPath('data.0.unit', 'crate')
            ->assertJsonPath('data.0.pieces_per_unit', 30)
            ->assertJsonPath('data.0.grades', ['A', 'B', 'reject']);

        $this->getJson('/api/v1/data-dictionary?group=hygiene')
            ->assertOk()
            ->assertJsonCount(5, 'data')
            ->assertJsonFragment(['key' => 'hygiene.shell_clean', 'value_type' => 'boolean', 'group' => 'hygiene']);
    }

    public function test_the_seeder_can_run_again_without_duplicates(): void
    {
        $this->seed(EggPilotSeeder::class);

        $this->getJson('/api/v1/data-dictionary?group=hygiene')->assertJsonCount(5, 'data');
    }

    public function test_a_fact_is_checked_against_the_dictionary(): void
    {
        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'flock.size',
            'value' => 1200,
        ])->assertCreated()
            ->assertJsonPath('data.value', 1200)
            ->assertJsonPath('data.unit', 'birds');

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'flock.size',
            'value' => 'lots',
        ])->assertUnprocessable()->assertJsonValidationErrors('value');

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'hygiene.shell_clean',
            'value' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('key');

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'export.deforestation_free',
            'value' => true,
        ])->assertUnprocessable()->assertJsonValidationErrors('key');
    }

    public function test_buyers_and_auditors_cannot_record_facts(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::BUYER_AUDITOR));

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'flock.size',
            'value' => 1200,
        ])->assertForbidden();

        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::PRODUCER));

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'flock.size',
            'value' => 1200,
        ])->assertCreated();
    }

    public function test_the_current_value_is_the_newest_fact(): void
    {
        foreach ([1200, 1150] as $size) {
            $this->postJson('/api/v1/facts', [
                'subject_type' => 'origin',
                'subject_id' => $this->farm->id,
                'key' => 'flock.size',
                'value' => $size,
            ])->assertCreated();
        }

        $query = "/api/v1/facts?subject_type=origin&subject_id={$this->farm->id}";

        $this->getJson($query)->assertJsonCount(2, 'data');
        $this->getJson("{$query}&current=1")->assertJsonCount(1, 'data')->assertJsonPath('data.0.value', 1150);
    }

    public function test_facts_are_append_only(): void
    {
        $this->postJson('/api/v1/facts', [
            'subject_type' => 'origin',
            'subject_id' => $this->farm->id,
            'key' => 'flock.size',
            'value' => 1200,
        ])->assertCreated();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('facts is append-only');

        $this->tenantContext()->runAs($this->tenant, fn () => DB::transaction(fn () => DB::table('facts')->update(['value' => '1'])));
    }

    public function test_an_admin_adds_a_tenant_dictionary_key(): void
    {
        $this->postJson('/api/v1/data-dictionary', [
            'key' => 'buyer.payment_terms',
            'label' => 'Payment terms',
            'value_type' => 'enum',
            'options' => ['cash', 'credit'],
            'subjects' => ['actor'],
        ])->assertCreated()->assertJsonPath('data.owner', 'core');

        $actor = $this->tenantContext()->runAs($this->tenant, fn () => Actor::factory()->create());

        $this->postJson('/api/v1/facts', [
            'subject_type' => 'actor',
            'subject_id' => $actor->id,
            'key' => 'buyer.payment_terms',
            'value' => 'barter',
        ])->assertUnprocessable();
    }
}
