<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Adds a person to a workspace by email or phone. Someone without an account gets one they
 * sign in to with a phone code or a password reset.
 */
class MemberEnroller
{
    /**
     * @param  array{email?: ?string, phone?: ?string, firstname: string, lastname?: ?string}  $person
     */
    public function enroll(Tenant $tenant, array $person, AccessLevel $level): User
    {
        $email = $person['email'] ?? null;

        $user = User::query()
            ->when($email, fn ($q) => $q->where('email', $email))
            ->when(! $email, fn ($q) => $q->where('phone', $person['phone']))
            ->first();

        if ($user?->isMemberOf($tenant)) {
            throw ValidationException::withMessages(['email' => __('This person is already a member of this workspace.')]);
        }

        $user ??= User::create([
            'firstname' => $person['firstname'],
            'lastname' => $person['lastname'] ?? null,
            'email' => $email,
            'phone' => $person['phone'] ?? null,
            'password' => Str::random(40),
        ]);

        $user->joinTenant($tenant, $level);

        return $user;
    }
}
