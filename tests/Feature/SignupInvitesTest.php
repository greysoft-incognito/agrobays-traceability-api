<?php

namespace Tests\Feature;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Helpers\Provider;
use App\Models\SignupInvite;
use App\Models\User;
use App\Notifications\SignupInvitation;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SignupInvitesTest extends TestCase
{
    use InteractsWithTenants;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('app:sync-roles');
        $this->admin = $this->grantPlatformRoles($this->memberOf(Tenant::platform()));
    }

    protected function asGuest(): static
    {
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->flushSession();

        return $this;
    }

    protected function signUp(string $email, ?string $invite = null)
    {
        $this->asGuest();

        return $this->postJson('/api/v1/auth/register', array_filter([
            'invite' => $invite,
            'email' => $email,
            'firstname' => 'New',
            'lastname' => 'Person',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]));
    }

    public function test_emailed_invites_let_people_sign_up_while_sign_ups_are_closed(): void
    {
        Notification::fake();
        $workspace = Tenant::factory()->create(['name' => 'Kano Grain']);
        User::factory()->create(['email' => 'taken@example.com']);

        Sanctum::actingAs($this->admin->fresh());
        $response = $this->postJson('/api/v1/admin/invites/emails', [
            'emails' => ['Ada@Example.com', 'ada@example.com', 'bala@example.com', 'taken@example.com'],
            'workspace_id' => $workspace->id,
            'access_level' => AccessLevel::OPERATOR->value,
        ])->assertCreated()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('registered', ['taken@example.com'])
            ->assertJsonPath('data.0.kind', 'email')
            ->assertJsonPath('data.0.status', 'active')
            ->assertJsonPath('data.0.workspace.name', 'Kano Grain');

        $invite = SignupInvite::where('email', 'ada@example.com')->sole();
        $this->assertNotNull($invite->expires_at);
        Notification::assertSentTo($invite, SignupInvitation::class, function (SignupInvitation $notification) use ($invite) {
            $mail = $notification->toMail($invite);

            return str_contains($mail->subject, 'Kano Grain') && str_contains(json_encode($mail->viewData), "signup?invite={$invite->code}");
        });

        $this->asGuest()->getJson("/api/v1/auth/invites/{$invite->code}")
            ->assertOk()
            ->assertJsonPath('data.email', 'ada@example.com')
            ->assertJsonPath('data.workspace', 'Kano Grain');

        $this->signUp('someone-else@example.com', $invite->code)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->signUp('ada@example.com')->assertForbidden();
        $this->signUp('ADA@example.com', $invite->code)->assertCreated();

        $user = User::where('email', 'ADA@example.com')->sole();
        $this->assertNotNull($user->email_verified_at);
        $this->assertSame(AccessLevel::OPERATOR, $user->accessLevelIn($workspace));
        $this->assertSame('used', $invite->fresh()->status()->value);

        $this->signUp('ada2@example.com', $invite->code)->assertUnprocessable()->assertJsonValidationErrors('invite');
    }

    public function test_inviting_an_address_again_refreshes_its_open_invite(): void
    {
        Notification::fake();
        Sanctum::actingAs($this->admin->fresh());

        $this->postJson('/api/v1/admin/invites/emails', ['emails' => ['ada@example.com']])->assertCreated();
        $this->postJson('/api/v1/admin/invites/emails', ['emails' => ['ada@example.com'], 'expires_at' => now()->addDays(30)->toIso8601String()])->assertCreated();

        $invite = SignupInvite::sole();
        $this->assertTrue($invite->expires_at->isAfter(now()->addDays(29)));
        Notification::assertSentToTimes($invite, SignupInvitation::class, 2);

        $this->postJson("/api/v1/admin/invites/{$invite->id}/resend")->assertStatus(202);
        Notification::assertSentToTimes($invite, SignupInvitation::class, 3);
    }

    public function test_codes_admit_up_to_their_limit_until_they_expire(): void
    {
        Sanctum::actingAs($this->admin->fresh());

        $response = $this->postJson('/api/v1/admin/invites/codes', [
            'count' => 3,
            'max_uses' => 2,
            'expires_at' => now()->addWeek()->toIso8601String(),
        ])->assertCreated()->assertJsonCount(3, 'data');

        $batch = $response->json('batch');
        $code = $response->json('data.0.code');
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{10}$/', $code);

        Sanctum::actingAs($this->admin->fresh());
        $this->getJson("/api/v1/admin/invites?batch={$batch}&kind=code")->assertOk()->assertJsonCount(3, 'data');

        $typed = strtolower(substr($code, 0, 5).'-'.substr($code, 5));
        $this->signUp('one@example.com', $typed)->assertCreated();
        $this->signUp('two@example.com', $code)->assertCreated();
        $this->signUp('three@example.com', $code)->assertUnprocessable()->assertJsonValidationErrors('invite');

        $other = $response->json('data.1.code');
        $this->travel(8)->days();
        $this->signUp('late@example.com', $other)->assertUnprocessable()->assertJsonValidationErrors('invite');

        Sanctum::actingAs($this->admin->fresh());
        $this->getJson('/api/v1/admin/invites?status=used')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.uses', 2);
        $this->getJson('/api/v1/admin/invites?status=expired')->assertOk()->assertJsonCount(2, 'data');
    }

    public function test_withdrawn_invites_stop_working(): void
    {
        Sanctum::actingAs($this->admin->fresh());

        $codes = $this->postJson('/api/v1/admin/invites/codes', ['count' => 2, 'max_uses' => 5])->assertCreated()->json('data');

        $this->postJson('/api/v1/admin/invites/revoke', ['ids' => [$codes[0]['id']]])
            ->assertStatus(202)
            ->assertJsonPath('data.0.status', 'revoked');

        $this->asGuest()->getJson("/api/v1/auth/invites/{$codes[0]['code']}")->assertUnprocessable();
        $this->signUp('one@example.com', $codes[0]['code'])->assertUnprocessable();
        $this->signUp('two@example.com', $codes[1]['code'])->assertCreated();
    }

    public function test_an_invite_still_places_people_when_sign_ups_are_open(): void
    {
        Provider::config(['registration_open' => true]);
        $workspace = Tenant::factory()->create();

        Sanctum::actingAs($this->admin->fresh());
        $code = $this->postJson('/api/v1/admin/invites/codes', [
            'count' => 1,
            'max_uses' => 1,
            'workspace_id' => $workspace->id,
            'access_level' => AccessLevel::PRODUCER->value,
        ])->assertCreated()->json('data.0.code');

        $this->signUp('open@example.com')->assertCreated();
        $this->signUp('invited@example.com', $code)->assertCreated();

        $this->assertSame(AccessLevel::PRODUCER, User::where('email', 'invited@example.com')->sole()->accessLevelIn($workspace));
    }

    public function test_only_platform_admins_manage_invites(): void
    {
        Sanctum::actingAs($this->memberOf(Tenant::factory()->create(), AccessLevel::CLIENT_ADMIN));

        $this->getJson('/api/v1/admin/invites')->assertForbidden();
        $this->postJson('/api/v1/admin/invites/codes', ['count' => 1, 'max_uses' => 1])->assertForbidden();
    }

    public function test_bulk_requests_are_bounded(): void
    {
        Sanctum::actingAs($this->admin->fresh());

        $this->postJson('/api/v1/admin/invites/codes', ['count' => 501, 'max_uses' => 1])->assertUnprocessable()->assertJsonValidationErrors('count');
        $this->postJson('/api/v1/admin/invites/emails', [
            'emails' => array_map(fn ($i) => "p{$i}@example.com", range(1, 501)),
        ])->assertUnprocessable()->assertJsonValidationErrors('emails');
    }
}
