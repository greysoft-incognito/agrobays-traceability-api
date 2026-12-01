<?php

namespace Tests\Feature\Access;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class MemberTest extends TestCase
{
    use InteractsWithTenants;

    protected Tenant $tenant;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->admin = $this->memberOf($this->tenant, AccessLevel::CLIENT_ADMIN);
        Sanctum::actingAs($this->admin);
    }

    public function test_members_are_listed_with_their_access_level(): void
    {
        $this->memberOf($this->tenant, AccessLevel::OPERATOR);
        $this->memberOf(Tenant::factory()->create(), AccessLevel::OPERATOR);

        $this->getJson('/api/v1/members')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.status', 'invited');

        $this->getJson('/api/v1/members?access_level=operator')->assertJsonPath('meta.total', 1);
    }

    public function test_an_admin_adds_changes_and_removes_a_member(): void
    {
        $id = $this->postJson('/api/v1/members', [
            'email' => 'amina@example.com',
            'firstname' => 'Amina',
            'lastname' => 'Bello',
            'access_level' => 'operator',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Amina Bello')
            ->assertJsonPath('data.initials', 'AB')
            ->assertJsonPath('data.access_level', 'operator')
            ->json('data.id');

        $this->postJson('/api/v1/members', ['email' => 'amina@example.com', 'firstname' => 'Amina', 'access_level' => 'producer'])
            ->assertUnprocessable();

        $this->patchJson("/api/v1/members/{$id}", ['access_level' => 'buyer_auditor'])
            ->assertStatus(202)
            ->assertJsonPath('data.role_label', 'Buyer Auditor');

        $this->deleteJson("/api/v1/members/{$id}")->assertStatus(202);

        $this->assertFalse(User::find($id)->isMemberOf($this->tenant));
        $this->getJson('/api/v1/access-logs')->assertJsonCount(3, 'data');
    }

    public function test_admins_cannot_change_their_own_access(): void
    {
        $this->patchJson("/api/v1/members/{$this->admin->id}", ['access_level' => 'operator'])->assertUnprocessable();
        $this->deleteJson("/api/v1/members/{$this->admin->id}")->assertUnprocessable();
    }

    public function test_operators_can_list_but_not_manage_members(): void
    {
        Sanctum::actingAs($this->memberOf($this->tenant, AccessLevel::OPERATOR));

        $this->getJson('/api/v1/members')->assertOk();
        $this->postJson('/api/v1/members', ['email' => 'x@example.com', 'firstname' => 'X', 'access_level' => 'operator'])->assertForbidden();
    }

    public function test_people_outside_the_workspace_cannot_be_changed(): void
    {
        $stranger = $this->memberOf(Tenant::factory()->create(), AccessLevel::OPERATOR);

        $this->patchJson("/api/v1/members/{$stranger->id}", ['access_level' => 'producer'])->assertNotFound();
    }
}
