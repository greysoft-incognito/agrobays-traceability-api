<?php

namespace Tests\Feature;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Helpers\Provider;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class RegistrationSettingTest extends TestCase
{
    use InteractsWithTenants;

    protected function signUp(string $email)
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        return $this->postJson('/api/v1/auth/register', [
            'email' => $email,
            'firstname' => 'New',
            'lastname' => 'Person',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);
    }

    public function test_a_platform_admin_opens_and_closes_sign_ups(): void
    {
        $tenant = Tenant::factory()->create();
        $this->artisan('app:sync-roles');
        $admin = $this->grantPlatformRoles($this->memberOf($tenant));

        // Roles load once per model, so each request below acts as a freshly loaded user, as it would in production.
        Sanctum::actingAs($admin->fresh());
        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.platform_admin', true);

        Sanctum::actingAs($admin->fresh());
        $this->getJson('/api/v1/admin/configurations/registration_open')
            ->assertOk()
            ->assertJsonPath('data.group', 'access')
            ->assertJsonPath('data.type', 'boolean');

        $this->postJson('/api/v1/admin/configurations', ['registration_open' => true])->assertStatus(202);
        $this->signUp('first@example.com')->assertCreated();

        Sanctum::actingAs($admin->fresh());
        $this->postJson('/api/v1/admin/configurations', ['registration_open' => false])->assertStatus(202);
        $this->signUp('second@example.com')->assertForbidden();
    }

    public function test_workspace_members_are_not_platform_admins(): void
    {
        Sanctum::actingAs($this->memberOf(Tenant::factory()->create(), AccessLevel::CLIENT_ADMIN));

        $this->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.platform_admin', false);
        $this->postJson('/api/v1/admin/configurations', ['registration_open' => true])->assertForbidden();
    }

    public function test_anyone_can_see_whether_sign_ups_are_open(): void
    {
        $this->getJson('/api/v1/auth/register/status')->assertOk()->assertJsonPath('data.open', false);

        Provider::config(['registration_open' => true]);

        $this->getJson('/api/v1/auth/register/status')->assertOk()->assertJsonPath('data.open', true);
    }
}
