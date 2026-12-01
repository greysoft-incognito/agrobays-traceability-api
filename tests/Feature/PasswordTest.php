<?php

namespace Tests\Feature;

use App\Helpers\Url;
use App\Models\PasswordCodeResets;
use App\Models\User;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    public function test_reset_codes_cannot_be_guessed_without_limit(): void
    {
        // The settings package flushes the cache on every request under test unless its own caching is off.
        config(['laravel-dbconfig.disable_cache' => true]);

        foreach (range(1, 6) as $attempt) {
            $this->postJson('/api/v1/auth/reset-password/check-code', ['code' => (string) (100000 + $attempt)])
                ->assertUnprocessable();
        }

        $this->postJson('/api/v1/auth/reset-password/check-code', ['code' => '100007'])->assertTooManyRequests();
        $this->postJson('/api/v1/auth/reset-password', [
            'code' => '100008',
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])->assertUnprocessable();
    }

    public function test_can_request_password_reset(): void
    {
        $user = User::factory()->unverified()->create();

        $response = $this->post(
            '/api/v1/auth/forgot-password',
            ['email' => $user->email]
        );

        $response->assertCreated();
    }

    public function test_can_check_password_reset_code(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(
            '/api/v1/auth/forgot-password',
            ['email' => $user->email]
        );

        $code = PasswordCodeResets::latest()->firstWhere('email', $user->email);

        $response = $this->post(
            '/api/v1/auth/reset-password/check-code',
            ['code' => $code->code]
        );

        $response->assertAccepted();
    }

    public function test_can_reset_password(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(
            '/api/v1/auth/forgot-password',
            ['email' => $user->email]
        );

        $code = PasswordCodeResets::latest()->firstWhere('email', $user->email);

        $response = $this->post(
            '/api/v1/auth/reset-password/check-code',
            [
                'code' => $code->code,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]
        );

        $response->assertAccepted();
    }

    public function test_can_reset_password_with_token(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(
            '/api/v1/auth/forgot-password',
            ['email' => $user->email]
        );

        $code = PasswordCodeResets::latest()->firstWhere('email', $user->email);

        $response = $this->post(
            '/api/v1/auth/reset-password/check-code',
            [
                'code' => Url::base64urlEncode($code->code.'|'.md5(time())),
                'password' => 'password',
                'password_confirmation' => 'password',
            ]
        );

        $response->assertAccepted();
    }
}
