<?php

namespace App\Services\Auth;

use App\Enums\InviteKind;
use App\Helpers\Provider;
use App\Models\SignupInvite;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Decides who may create an account: anyone while open sign-up is on, and holders of a usable
 * invite at any time.
 */
class SignupGate
{
    public function isOpen(): bool
    {
        return (bool) Provider::config('registration_open', false);
    }

    /**
     * The usable invite behind a code or emailed link.
     *
     * @throws ValidationException
     */
    public function invite(string $code): SignupInvite
    {
        $invite = SignupInvite::with('workspace')->where('code', SignupInvite::normalize($code))->first();

        if (! $invite?->isUsable()) {
            throw ValidationException::withMessages([
                'invite' => __('This invite is not valid. It may have expired, been used up or withdrawn.'),
            ]);
        }

        return $invite;
    }

    /**
     * Checks a sign-up before the account is made and returns the invite it rides on, if any.
     *
     * @throws AccessDeniedHttpException|ValidationException
     */
    public function admit(?string $code, ?string $email): ?SignupInvite
    {
        if (! $code) {
            if (! $this->isOpen()) {
                throw new AccessDeniedHttpException(__('Sign-ups are closed. Ask an admin for an invite.'));
            }

            return null;
        }

        $invite = $this->invite($code);

        if ($invite->kind === InviteKind::EMAIL && mb_strtolower((string) $email) !== mb_strtolower((string) $invite->email)) {
            throw ValidationException::withMessages([
                'email' => __('This invite was sent to :email. Sign up with that address.', ['email' => $invite->email]),
            ]);
        }

        return $invite;
    }

    /**
     * Uses up one place on the invite for the new account and adds them to its workspace. Call
     * inside the transaction that creates the user, so a lost race rolls the account back.
     *
     * @throws ValidationException
     */
    public function redeem(SignupInvite $invite, User $user): void
    {
        $taken = SignupInvite::whereKey($invite->id)->usable()->update([
            'uses' => DB::raw('uses + 1'),
            'updated_at' => now(),
        ]);

        if (! $taken) {
            throw ValidationException::withMessages(['invite' => __('This invite has just been used up.')]);
        }

        $invite->redeemers()->attach($user->id, ['created_at' => now()]);

        if ($invite->kind === InviteKind::EMAIL) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        if ($invite->workspace && $invite->access_level) {
            $user->joinTenant($invite->workspace, $invite->access_level);
        }
    }
}
