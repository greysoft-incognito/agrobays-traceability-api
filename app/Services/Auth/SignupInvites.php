<?php

namespace App\Services\Auth;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Enums\InviteKind;
use App\Models\SignupInvite;
use App\Models\User;
use App\Notifications\SignupInvitation;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

/**
 * Issues, resends and withdraws sign-up invites for platform admins.
 */
class SignupInvites
{
    /**
     * Most invites one request may create.
     */
    public const MAX_PER_REQUEST = 500;

    public const EMAIL_INVITE_DAYS = 14;

    protected const CHUNK = 100;

    protected const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Invites each address that has no account yet and emails the link. An address that already
     * holds a usable invite gets that invite again with the new expiry and workspace.
     *
     * @param  list<string>  $emails
     * @param  array{expires_at?: ?Carbon, workspace?: ?Tenant, access_level?: ?AccessLevel}  $options
     * @return array{invites: Collection<int, SignupInvite>, registered: list<string>}
     */
    public function inviteEmails(array $emails, array $options, User $by): array
    {
        $emails = collect($emails)->map(fn (string $email) => mb_strtolower(trim($email)))->filter()->unique()->values();

        $registered = User::query()
            ->whereIn(DB::raw('lower(email)'), $emails->all())
            ->pluck('email')
            ->map(fn (string $email) => mb_strtolower($email));

        $pending = SignupInvite::query()
            ->where('kind', InviteKind::EMAIL)
            ->whereIn(DB::raw('lower(email)'), $emails->all())
            ->usable()
            ->get()
            ->keyBy(fn (SignupInvite $invite) => mb_strtolower($invite->email));

        $attributes = $this->attributes($options + ['expires_at' => now()->addDays(self::EMAIL_INVITE_DAYS)], $by) + ['sent_at' => now()];
        $invites = new Collection;

        DB::transaction(function () use ($emails, $registered, $pending, $attributes, $invites) {
            foreach ($emails->diff($registered)->chunk(self::CHUNK) as $chunk) {
                foreach ($chunk as $email) {
                    $invite = $pending->get($email) ?? new SignupInvite([
                        'kind' => InviteKind::EMAIL,
                        'email' => $email,
                        'code' => $this->code(24),
                    ]);

                    $invite->fill($attributes)->save();
                    $invites->push($invite);
                }
            }
        });

        Notification::send($invites, new SignupInvitation);

        return ['invites' => $invites, 'registered' => $registered->unique()->values()->all()];
    }

    /**
     * Generates codes that each admit up to `$maxUses` people, sharing one batch id so the set
     * can be listed and exported together.
     *
     * @param  array{expires_at?: ?Carbon, workspace?: ?Tenant, access_level?: ?AccessLevel}  $options
     * @return Collection<int, SignupInvite>
     */
    public function generateCodes(int $count, int $maxUses, array $options, User $by): Collection
    {
        $batch = (string) Str::uuid();
        $attributes = $this->attributes($options, $by) + ['kind' => InviteKind::CODE->value, 'batch' => $batch, 'max_uses' => $maxUses];

        DB::transaction(function () use ($count, $attributes) {
            foreach (array_chunk(range(1, $count), self::CHUNK) as $chunk) {
                SignupInvite::insert(array_map(fn () => [
                    ...$attributes,
                    'code' => $this->code(10),
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $chunk));
            }
        });

        return SignupInvite::with('workspace')->where('batch', $batch)->orderBy('id')->get();
    }

    public function send(SignupInvite $invite): void
    {
        $invite->notify(new SignupInvitation);
        $invite->forceFill(['sent_at' => now()])->save();
    }

    /**
     * Withdraws invites so their links and codes stop working. Used-up ones are left as they are.
     *
     * @param  list<int>  $ids
     */
    public function revoke(array $ids): int
    {
        return SignupInvite::whereIn('id', $ids)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
    }

    /**
     * @param  array{expires_at?: ?Carbon, workspace?: ?Tenant, access_level?: ?AccessLevel}  $options
     * @return array<string, mixed>
     */
    protected function attributes(array $options, User $by): array
    {
        $workspace = $options['workspace'] ?? null;

        return [
            'expires_at' => $options['expires_at'] ?? null,
            'workspace_id' => $workspace?->id,
            'access_level' => $workspace ? ($options['access_level'] ?? null)?->value : null,
            'invited_by' => $by->id,
        ];
    }

    protected function code(int $length): string
    {
        $max = strlen(self::ALPHABET) - 1;

        return implode('', array_map(fn () => self::ALPHABET[random_int(0, $max)], range(1, $length)));
    }
}
