<?php

namespace App\Core\Registry\Models;

use App\Core\Registry\Enums\ActorType;
use App\Core\Registry\Enums\VerificationStatus;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\ActorFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * A participant in a value chain. External views see only the code and pseudonym;
 * personal details live in the separate, encrypted ActorIdentity.
 *
 * @property string $id
 * @property string $code
 * @property ActorType $type
 * @property Collection $roles
 * @property string $pseudonym
 * @property VerificationStatus $verification_status
 * @property CarbonImmutable|null $verified_at
 * @property bool $discloses_name_publicly
 */
#[UseFactory(ActorFactory::class)]
class Actor extends Model
{
    use BelongsToTenant;
    use HasFactory;
    use HasUuids;

    public const CODE_PREFIX = 'ACT';

    protected $fillable = [
        'user_id',
        'site_id',
        'code',
        'type',
        'roles',
        'pseudonym',
        'verification_status',
        'discloses_name_publicly',
    ];

    protected $attributes = [
        'roles' => '[]',
        'verification_status' => 'unverified',
    ];

    protected function casts(): array
    {
        return [
            'type' => ActorType::class,
            'roles' => 'collection',
            'verification_status' => VerificationStatus::class,
            'verified_at' => 'immutable_datetime',
            'discloses_name_publicly' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Actor $actor) {
            if ($actor->isDirty('verification_status')) {
                $actor->verified_at = $actor->verification_status === VerificationStatus::VERIFIED ? now() : null;
            }
        });
    }

    public function identity(): HasOne
    {
        return $this->hasOne(ActorIdentity::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function site(): BelongsTo
    {
        return $this->belongsTo(Site::class);
    }

    public function origins(): HasMany
    {
        return $this->hasMany(Origin::class);
    }
}
