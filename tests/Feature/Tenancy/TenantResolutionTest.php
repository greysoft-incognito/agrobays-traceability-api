<?php

namespace Tests\Feature\Tenancy;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class TenantResolutionTest extends TestCase
{
    use InteractsWithTenants;

    public function test_me_returns_the_user_in_their_current_tenant(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'Eggs@Agrobays']);
        Sanctum::actingAs($this->memberOf($tenant, AccessLevel::OPERATOR));

        $this->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.access_level', 'operator')
            ->assertJsonPath('data.tenant.id', $tenant->id)
            ->assertJsonPath('data.tenant.name', 'Eggs@Agrobays')
            ->assertJsonPath('data.tenant.commodity', 'eggs');
    }

    public function test_the_tenant_header_switches_between_memberships(): void
    {
        [$eggs, $cocoa] = Tenant::factory()->count(2)->create();
        $user = $this->memberOf($eggs, AccessLevel::CLIENT_ADMIN)->joinTenant($cocoa, AccessLevel::BUYER_AUDITOR);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/auth/me', ['X-Tenant' => $cocoa->id])
            ->assertOk()
            ->assertJsonPath('data.tenant.id', $cocoa->id)
            ->assertJsonPath('data.access_level', 'buyer_auditor');
    }

    public function test_a_non_member_is_refused(): void
    {
        $outsider = Tenant::factory()->create();
        Sanctum::actingAs($this->memberOf(Tenant::factory()->create()));

        $this->getJson('/api/v1/auth/me', ['X-Tenant' => $outsider->id])->assertForbidden();
    }

    public function test_a_suspended_tenant_is_refused(): void
    {
        Sanctum::actingAs($this->memberOf(Tenant::factory()->suspended()->create()));

        $this->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_a_user_without_a_tenant_is_refused(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/auth/me')->assertForbidden();
    }

    public function test_login_returns_a_token_and_the_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = $this->memberOf($tenant);

        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(202)
            ->assertJsonStructure([
                'status', 'status_code', 'message',
                'data' => ['token', 'expires_at', 'user' => ['id', 'name', 'initials', 'email', 'access_level', 'tenant' => ['id', 'name', 'slug']]],
            ])
            ->assertJsonPath('data.user.access_level', 'client_admin');
    }
}
