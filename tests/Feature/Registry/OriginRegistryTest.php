<?php

namespace Tests\Feature\Registry;

use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class OriginRegistryTest extends TestCase
{
    use InteractsWithTenants;

    protected Tenant $tenant;

    protected Actor $farmer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->farmer = $this->tenantContext()->runAs($this->tenant, fn () => Actor::factory()->create());
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN));
    }

    public function test_a_facility_point_keeps_its_gps_accuracy(): void
    {
        $this->postJson('/api/v1/origins', [
            'actor_id' => $this->farmer->id,
            'name' => 'Hassan Layer Farm',
            'kind' => 'facility',
            'geometry' => ['type' => 'Point', 'coordinates' => [7.4386123, 10.5105456]],
            'accuracy_m' => 6.5,
            'capture_method' => 'gps',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'ORG-0001')
            ->assertJsonPath('data.geometry.type', 'Point')
            ->assertJsonPath('data.geometry.coordinates', [7.4386123, 10.5105456])
            ->assertJsonPath('data.accuracy_m', 6.5)
            ->assertJsonPath('data.area_ha', null);
    }

    public function test_a_plot_polygon_reports_its_area(): void
    {
        $square = [[[7.0, 10.0], [7.001, 10.0], [7.001, 10.001], [7.0, 10.001], [7.0, 10.0]]];

        $response = $this->postJson('/api/v1/origins', [
            'actor_id' => $this->farmer->id,
            'name' => 'Plot 1',
            'kind' => 'polygon',
            'geometry' => ['type' => 'Polygon', 'coordinates' => $square],
            'capture_method' => 'map_drawn',
        ])->assertCreated();

        $this->assertEqualsWithDelta(1.21, $response->json('data.area_ha'), 0.05);
    }

    public function test_the_geometry_must_match_the_kind(): void
    {
        $this->postJson('/api/v1/origins', [
            'actor_id' => $this->farmer->id,
            'name' => 'Wrong',
            'kind' => 'polygon',
            'geometry' => ['type' => 'Point', 'coordinates' => [7.0, 10.0]],
            'capture_method' => 'gps',
        ])->assertUnprocessable()->assertJsonValidationErrors('geometry');
    }

    public function test_origins_are_listed_by_actor(): void
    {
        $this->tenantContext()->runAs($this->tenant, function () {
            Origin::factory()->create(['actor_id' => $this->farmer->id]);
            Origin::factory()->create();
        });

        $this->getJson("/api/v1/origins?actor_id={$this->farmer->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.geometry.type', 'Point');
    }
}
