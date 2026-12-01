<?php

namespace Tests\Feature\Registry;

use App\Core\Registry\Models\Actor;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class ActorRegistryTest extends TestCase
{
    use InteractsWithTenants;

    public function test_an_admin_registers_an_actor_with_an_encrypted_identity(): void
    {
        $tenant = Tenant::factory()->create();
        Sanctum::actingAs($this->memberOf($tenant, AccessLevel::CLIENT_ADMIN));

        $response = $this->postJson('/api/v1/actors', [
            'type' => 'producer',
            'legal_name' => 'Hassan Musa',
            'phone' => '+2348031234567',
        ])->assertCreated()
            ->assertJsonPath('data.code', 'ACT-0001')
            ->assertJsonPath('data.type', 'producer')
            ->assertJsonPath('data.roles', ['producer'])
            ->assertJsonPath('data.identity.legal_name', 'Hassan Musa');

        $this->assertMatchesRegularExpression('/^Producer [A-Z2-9]{5}$/', $response->json('data.pseudonym'));

        $stored = $this->tenantContext()->runAs($tenant, fn () => DB::table('actor_identities')->first());
        $this->assertStringNotContainsString('Hassan', $stored->legal_name);
        $this->assertStringNotContainsString('8031234567', $stored->phone);
    }

    public function test_buyers_see_pseudonyms_but_not_identities(): void
    {
        $tenant = Tenant::factory()->create();
        $this->tenantContext()->runAs($tenant, fn () => Actor::factory()->withIdentity()->create());
        Sanctum::actingAs($this->memberOf($tenant, AccessLevel::BUYER_AUDITOR));

        $this->getJson('/api/v1/actors')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonMissingPath('data.0.identity')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_only_registry_managers_can_register_actors(): void
    {
        Sanctum::actingAs($this->memberOf(Tenant::factory()->create(), AccessLevel::PRODUCER));

        $this->postJson('/api/v1/actors', ['type' => 'producer', 'legal_name' => 'X'])->assertForbidden();
    }

    public function test_actors_of_other_tenants_are_invisible(): void
    {
        [$eggs, $cocoa] = Tenant::factory()->count(2)->create();
        $foreign = $this->tenantContext()->runAs($cocoa, fn () => Actor::factory()->create());
        Sanctum::actingAs($this->memberOf($eggs));

        $this->getJson('/api/v1/actors')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/actors/{$foreign->id}")->assertNotFound();
        $this->getJson('/api/v1/actors/not-a-uuid')->assertNotFound();
    }

    public function test_summary_counts_actors_by_type_and_status(): void
    {
        $tenant = Tenant::factory()->create();
        $this->tenantContext()->runAs($tenant, function () {
            Actor::factory()->count(2)->create();
            Actor::factory()->create(['type' => 'buyer', 'verification_status' => 'verified']);
        });
        Sanctum::actingAs($this->memberOf($tenant));

        $this->getJson('/api/v1/actors/summary')
            ->assertOk()
            ->assertJsonPath('data.total', 3)
            ->assertJsonPath('data.by_type.producer', 2)
            ->assertJsonPath('data.by_verification_status.verified', 1);
    }

    public function test_an_admin_verifies_an_actor(): void
    {
        $tenant = Tenant::factory()->create();
        $actor = $this->tenantContext()->runAs($tenant, fn () => Actor::factory()->create());
        Sanctum::actingAs($this->memberOf($tenant, AccessLevel::OPERATOR));

        $this->patchJson("/api/v1/actors/{$actor->id}", ['verification_status' => 'verified', 'roles' => ['producer', 'aggregator']])
            ->assertStatus(202)
            ->assertJsonPath('data.verification_status', 'verified')
            ->assertJsonPath('data.roles', ['producer', 'aggregator'])
            ->assertJsonPath('data.verified_at', fn ($at) => $at !== null);

        $this->patchJson("/api/v1/actors/{$actor->id}", ['verification_status' => 'rejected'])
            ->assertJsonPath('data.verified_at', null);
    }

    public function test_list_pages_are_capped(): void
    {
        Sanctum::actingAs($this->memberOf(Tenant::factory()->create()));

        $this->getJson('/api/v1/actors?per_page=5000')->assertOk()->assertJsonPath('meta.per_page', 100);
    }
}
