<?php

namespace Tests\Feature\Registry;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Profiles\EuDeforestation\EuDeforestationV1;
use App\Trace\Assurance\ProfileEnabler;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class CommodityAndDictionaryEditTest extends TestCase
{
    use InteractsWithTenants;

    protected Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::where('slug', 'eggs-agrobays')->sole();
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN), ['*']);
    }

    public function test_a_manager_adds_and_edits_a_commodity(): void
    {
        $this->postJson('/api/v1/commodities', [
            'key' => 'maize',
            'name' => 'Maize',
            'unit' => 'kg',
            'grades' => ['Grade 1', 'reject'],
            'stages' => ['harvest', 'aggregation', 'storage', 'distribution'],
        ])->assertCreated()->assertJsonPath('data.unit', 'kg');

        $this->patchJson('/api/v1/commodities/maize', ['name' => 'Yellow maize', 'grades' => ['Grade 1', 'Grade 2', 'reject']])
            ->assertStatus(202)
            ->assertJsonPath('data.name', 'Yellow maize')
            ->assertJsonPath('data.grades', ['Grade 1', 'Grade 2', 'reject']);

        $this->patchJson('/api/v1/commodities/maize', ['unit' => 'bag'])->assertUnprocessable()->assertJsonValidationErrors('unit');
    }

    public function test_dictionary_labels_change_but_options_are_only_added(): void
    {
        $this->patchJson('/api/v1/data-dictionary/feed.type', ['label' => 'Feed', 'options' => ['layer mash', 'pellets', 'mixed', 'crumbs']])
            ->assertStatus(202)
            ->assertJsonPath('data.label', 'Feed');

        $this->patchJson('/api/v1/data-dictionary/feed.type', ['options' => ['layer mash']])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('options');
    }

    public function test_profile_keys_are_not_edited_here(): void
    {
        app(ProfileEnabler::class)->enable($this->tenant, new EuDeforestationV1);

        $this->patchJson('/api/v1/data-dictionary/eudr.deforestation_free', ['label' => 'Changed'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('key');
    }
}
