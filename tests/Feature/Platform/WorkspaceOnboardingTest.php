<?php

namespace Tests\Feature\Platform;

use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Registry\Models\CommodityType;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class WorkspaceOnboardingTest extends TestCase
{
    use InteractsWithTenants;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('app:sync-roles');
        $this->admin = $this->grantPlatformRoles($this->memberOf(Tenant::platform()));
    }

    public function test_a_platform_admin_onboards_a_maize_client(): void
    {
        Sanctum::actingAs($this->admin->fresh());

        $this->getJson('/api/v1/admin/commodity-templates')
            ->assertOk()
            ->assertJsonFragment(['key' => 'maize', 'unit' => 'kg'])
            ->assertJsonFragment(['key' => 'eggs', 'unit' => 'crate']);

        $id = $this->postJson('/api/v1/admin/workspaces', [
            'name' => 'Kano Grain Co',
            'slug' => 'kano-grain',
            'commodity' => 'maize',
            'profiles' => ['domestic-movement', 'eu-deforestation'],
            'public_lookup' => true,
            'admin' => ['email' => 'ops@kanograin.test', 'firstname' => 'Amina'],
        ])->assertCreated()
            ->assertJsonPath('data.slug', 'kano-grain')
            ->assertJsonPath('data.commodity', 'maize')
            ->assertJsonPath('data.active_profile', 'domestic-movement')
            ->assertJsonPath('data.enabled_profiles', ['domestic-movement', 'eu-deforestation'])
            ->assertJsonPath('data.public_lookup', true)
            ->json('data.id');

        $tenant = Tenant::findOrFail($id);
        $clientAdmin = User::where('email', 'ops@kanograin.test')->sole();

        $this->assertSame(AccessLevel::CLIENT_ADMIN, $clientAdmin->accessLevelIn($tenant));
        $this->tenantContext()->runAs($tenant, function () {
            $this->assertSame('kg', CommodityType::where('key', 'maize')->sole()->unit);
            $this->assertTrue(DictionaryKey::where('key', 'quality.moisture_pct')->exists());
            $this->assertTrue(DictionaryKey::where('key', 'eudr.deforestation_free')->where('owner', 'eu-deforestation')->exists());
        });

        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/v1/admin/workspaces?search=kano')->assertOk()->assertJsonPath('data.0.id', $id);
    }

    public function test_onboarding_is_all_or_nothing(): void
    {
        Sanctum::actingAs($this->admin->fresh());

        $this->postJson('/api/v1/admin/workspaces', [
            'name' => 'Broken',
            'slug' => 'broken',
            'commodity' => 'maize',
            'profiles' => ['no-such-profile'],
            'admin' => ['phone' => '+2348000000001', 'firstname' => 'Bala'],
        ])->assertUnprocessable()->assertJsonValidationErrors('profiles');

        $this->assertFalse(Tenant::where('slug', 'broken')->exists());
    }

    public function test_platform_admins_suspend_a_workspace_and_enable_profiles(): void
    {
        $tenant = Tenant::where('slug', 'eggs-agrobays')->sole();
        Sanctum::actingAs($this->admin->fresh());

        $this->postJson("/api/v1/admin/workspaces/{$tenant->id}/profiles", ['profile' => 'us-food-safety'])
            ->assertStatus(202)
            ->assertJsonPath('data.enabled_profiles', ['us-food-safety', 'domestic-movement']);

        Sanctum::actingAs($this->admin->fresh());
        $this->patchJson("/api/v1/admin/workspaces/{$tenant->id}", ['status' => 'suspended'])
            ->assertStatus(202)
            ->assertJsonPath('data.status', 'suspended');
    }

    public function test_workspace_members_cannot_manage_workspaces(): void
    {
        Sanctum::actingAs($this->memberOf(Tenant::where('slug', 'eggs-agrobays')->sole(), AccessLevel::CLIENT_ADMIN));

        $this->getJson('/api/v1/admin/workspaces')->assertForbidden();
    }

    public function test_a_client_admin_changes_their_own_workspace_but_not_its_status(): void
    {
        $tenant = Tenant::where('slug', 'eggs-agrobays')->sole();
        Sanctum::actingAs($this->memberOf($tenant, AccessLevel::CLIENT_ADMIN), ['*']);

        $this->getJson('/api/v1/workspace')->assertOk()->assertJsonPath('data.public_lookup', true);

        $this->patchJson('/api/v1/workspace', ['public_lookup' => false, 'status' => 'suspended'])
            ->assertStatus(202)
            ->assertJsonPath('data.public_lookup', false)
            ->assertJsonPath('data.status', 'active');

        $this->patchJson('/api/v1/workspace', ['active_profile' => 'eu-deforestation'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('active_profile');
    }
}
