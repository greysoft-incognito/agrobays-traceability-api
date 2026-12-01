<?php

namespace Tests\Feature\Registry;

use App\Core\Registry\Models\Actor;
use App\Core\Registry\Models\Site;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use App\Notifications\SendCode;
use App\Services\Auth\PhoneLogin;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class PhoneLoginTest extends TestCase
{
    use InteractsWithTenants;

    protected function setUp(): void
    {
        parent::setUp();

        // The settings package flushes the cache on every request under test unless its own caching is off.
        config(['laravel-dbconfig.disable_cache' => true]);
    }

    protected function fieldAgent(): User
    {
        $tenant = Tenant::where('slug', 'eggs-agrobays')->firstOrFail();
        $user = $this->memberOf($tenant, AccessLevel::OPERATOR);
        $user->forceFill(['phone' => '+2348030000009'])->save();

        $this->tenantContext()->runAs($tenant, fn () => Actor::factory()->create([
            'type' => 'agent',
            'roles' => ['agent', 'aggregator'],
            'user_id' => $user->id,
            'site_id' => Site::first()->id,
        ]));

        return $user;
    }

    public function test_an_agent_signs_in_with_a_code_sent_by_sms(): void
    {
        Notification::fake();
        $user = $this->fieldAgent();

        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone])
            ->assertStatus(202)
            ->assertJsonPath('data.expires_in', 600);

        Notification::assertSentTo($user, SendCode::class);

        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => $user->phone,
            'code' => $user->refresh()->phone_verify_code,
            'device_name' => 'Tecno Spark 10',
        ])->assertStatus(202)
            ->assertJsonStructure(['data' => ['token', 'expires_at', 'user', 'actor' => ['id', 'code', 'name', 'type', 'roles', 'tenant', 'site']]])
            ->assertJsonPath('data.actor.roles', ['agent', 'aggregator'])
            ->assertJsonPath('data.actor.tenant.name', 'Eggs@Agrobays')
            ->assertJsonPath('data.actor.site.kind', 'collection_point');

        $this->assertNull($user->refresh()->phone_verify_code);
    }

    public function test_a_wrong_or_expired_code_is_rejected(): void
    {
        Notification::fake();
        $user = $this->fieldAgent();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone]);
        $code = $user->refresh()->phone_verify_code;

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => $user->phone, 'code' => '000000', 'device_name' => 'x'])
            ->assertUnprocessable();

        $this->travel(11)->minutes();

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => $user->phone, 'code' => $code, 'device_name' => 'x'])
            ->assertUnprocessable();
    }

    public function test_a_code_is_withdrawn_after_too_many_wrong_guesses_from_any_address(): void
    {
        Notification::fake();
        $user = $this->fieldAgent();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone]);
        $code = $user->refresh()->phone_verify_code;
        $wrong = $code === '000000' ? '111111' : '000000';

        foreach (range(1, PhoneLogin::MAX_FAILED_ATTEMPTS) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$attempt}"])
                ->postJson('/api/v1/auth/otp/verify', ['phone' => $user->phone, 'code' => $wrong, 'device_name' => 'x'])
                ->assertUnprocessable();
        }

        $this->assertNull($user->refresh()->phone_verify_code);
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => $user->phone, 'code' => $code, 'device_name' => 'x'])
            ->assertUnprocessable();
    }

    public function test_a_phone_is_sent_a_limited_number_of_codes_per_hour(): void
    {
        Notification::fake();
        $user = $this->fieldAgent();

        foreach (range(1, PhoneLogin::MAX_CODES_PER_HOUR + 2) as $request) {
            $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone])->assertStatus(202);
            $this->travel(1)->minutes();
        }

        Notification::assertSentToTimes($user, SendCode::class, PhoneLogin::MAX_CODES_PER_HOUR);

        $this->travel(1)->hours();
        $this->postJson('/api/v1/auth/otp/request', ['phone' => $user->phone])->assertStatus(202);
        Notification::assertSentToTimes($user, SendCode::class, PhoneLogin::MAX_CODES_PER_HOUR + 1);
    }

    public function test_unknown_phones_get_the_same_answer(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/auth/otp/request', ['phone' => '+2340000000000'])->assertStatus(202);

        Notification::assertNothingSent();
    }
}
