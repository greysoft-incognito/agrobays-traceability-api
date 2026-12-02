<?php

namespace App\Models;

use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\Models\Tenant;
use App\Enums\InviteKind;
use App\Enums\InviteStatus;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Notifications\Notifiable;

/**
 * Lets people create an account while open sign-up is off. An email invite admits one address
 * once; a code admits anyone holding it up to `max_uses` times.
 *
 * @property int $id
 * @property InviteKind $kind
 * @property string|null $email
 * @property string $code
 * @property string|null $batch
 * @property int $max_uses
 * @property int $uses
 * @property Carbon|null $expires_at
 * @property string|null $workspace_id
 * @property AccessLevel|null $access_level
 * @property int|null $invited_by
 * @property Carbon|null $sent_at
 * @property Carbon|null $revoked_at
 * @property Carbon $created_at
 * @property-read Tenant|null $workspace
 * @property-read User|null $inviter
 */
class SignupInvite extends Model
{
    use Notifiable;

    protected $fillable = [
        'kind',
        'email',
        'code',
        'batch',
        'max_uses',
        'expires_at',
        'workspace_id',
        'access_level',
        'invited_by',
        'sent_at',
    ];

    protected $attributes = [
        'max_uses' => 1,
        'uses' => 0,
    ];

    protected function casts(): array
    {
        return [
            'kind' => InviteKind::class,
            'access_level' => AccessLevel::class,
            'max_uses' => 'integer',
            'uses' => 'integer',
            'expires_at' => 'datetime',
            'sent_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * Turns a typed or pasted code into its stored form: letters and digits only, upper case.
     */
    public static function normalize(string $code): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $code));
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'workspace_id');
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }

    public function redeemers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'signup_invite_redemptions')->withPivot('created_at');
    }

    public function status(): InviteStatus
    {
        return match (true) {
            $this->revoked_at !== null => InviteStatus::REVOKED,
            $this->uses >= $this->max_uses => InviteStatus::USED,
            $this->expires_at?->isPast() ?? false => InviteStatus::EXPIRED,
            default => InviteStatus::ACTIVE,
        };
    }

    public function isUsable(): bool
    {
        return $this->status() === InviteStatus::ACTIVE;
    }

    public function scopeUsable(Builder $query): void
    {
        $query->whereNull('revoked_at')
            ->whereColumn('uses', '<', 'max_uses')
            ->where(fn (Builder $q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function scopeWithStatus(Builder $query, InviteStatus $status): void
    {
        match ($status) {
            InviteStatus::ACTIVE => $query->usable(),
            InviteStatus::REVOKED => $query->whereNotNull('revoked_at'),
            InviteStatus::USED => $query->whereNull('revoked_at')->whereColumn('uses', '>=', 'max_uses'),
            InviteStatus::EXPIRED => $query->whereNull('revoked_at')
                ->whereColumn('uses', '<', 'max_uses')
                ->where('expires_at', '<=', now()),
        };
    }

    public function routeNotificationForMail(): ?string
    {
        return $this->email;
    }
}
