<?php

namespace App\Services\Auth;

use App\Core\Registry\Models\Actor;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

/**
 * One-time-code sign in by phone for field staff, built on the starter's phone verification code.
 */
class PhoneLogin
{
    public const CODE_TTL_MINUTES = 10;

    public const TOKEN_TTL_DAYS = 30;

    public function __construct(protected TenantContext $context) {}

    /**
     * Send a code if the phone belongs to a user. Unknown phones are ignored so callers can't probe accounts.
     */
    public function requestCode(string $phone): void
    {
        $this->findUser($phone)?->sendPhoneVerificationNotification();
    }

    /**
     * @return array{token: NewAccessToken, user: User, actor: ?Actor}
     */
    public function verify(string $phone, string $code, string $deviceName): array
    {
        $user = $this->findUser($phone);

        $valid = $user
            && $user->phone_verify_code
            && hash_equals($user->phone_verify_code, $code)
            && $user->last_attempt?->gt(now()->subMinutes(self::CODE_TTL_MINUTES));

        if (! $valid) {
            throw ValidationException::withMessages(['code' => __('The code is invalid or has expired.')]);
        }

        $user->markPhoneAsVerified();

        $user->tokens()->where('name', $deviceName)->delete();
        $token = $user->createToken($deviceName, ['user:access', 'field:sync'], now()->addDays(self::TOKEN_TTL_DAYS));

        $actor = $user->currentTenant
            ? $this->context->runAs($user->currentTenant, fn () => Actor::with('site')->firstWhere('user_id', $user->id))
            : null;

        return ['token' => $token, 'user' => $user, 'actor' => $actor];
    }

    protected function findUser(string $phone): ?User
    {
        return User::where('phone', $phone)->first();
    }
}
