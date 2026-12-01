<?php

namespace App\Services\Auth;

use App\Core\Registry\Models\Actor;
use App\Core\Tenancy\TenantContext;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\NewAccessToken;

/**
 * One-time-code sign in by phone for field staff, built on the starter's phone verification code.
 */
class PhoneLogin
{
    public const CODE_TTL_MINUTES = 10;

    public const TOKEN_TTL_DAYS = 30;

    /**
     * Wrong codes a phone may enter before its code is withdrawn.
     */
    public const MAX_FAILED_ATTEMPTS = 5;

    /**
     * Codes a phone may be sent per hour.
     */
    public const MAX_CODES_PER_HOUR = 5;

    public function __construct(protected TenantContext $context) {}

    /**
     * Send a code if the phone belongs to a user. Unknown phones are ignored so callers can't probe accounts.
     */
    public function requestCode(string $phone): void
    {
        $user = $this->findUser($phone);

        if (! $user || RateLimiter::tooManyAttempts($this->key('send', $phone), self::MAX_CODES_PER_HOUR)) {
            return;
        }

        RateLimiter::hit($this->key('send', $phone), 3600);
        RateLimiter::clear($this->key('verify', $phone));

        $user->sendPhoneVerificationNotification();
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
            $this->recordFailure($phone, $user);

            throw ValidationException::withMessages(['code' => __('The code is invalid or has expired.')]);
        }

        RateLimiter::clear($this->key('verify', $phone));

        $user->markPhoneAsVerified();

        $user->tokens()->where('name', $deviceName)->delete();
        $token = $user->createToken($deviceName, ['user:access', 'field:sync'], now()->addDays(self::TOKEN_TTL_DAYS));

        $actor = $user->currentTenant
            ? $this->context->runAs($user->currentTenant, fn () => Actor::with('site')->firstWhere('user_id', $user->id))
            : null;

        return ['token' => $token, 'user' => $user, 'actor' => $actor];
    }

    /**
     * Counts a wrong code and withdraws the phone's code once too many were tried, so a code
     * can't be guessed by spreading attempts over many addresses.
     */
    protected function recordFailure(string $phone, ?User $user): void
    {
        RateLimiter::hit($this->key('verify', $phone), self::CODE_TTL_MINUTES * 60);

        if ($user?->phone_verify_code && RateLimiter::tooManyAttempts($this->key('verify', $phone), self::MAX_FAILED_ATTEMPTS)) {
            $user->forceFill(['phone_verify_code' => null])->save();
        }
    }

    protected function key(string $action, string $phone): string
    {
        return "phone-login:{$action}:".sha1($phone);
    }

    protected function findUser(string $phone): ?User
    {
        return User::where('phone', $phone)->first();
    }
}
