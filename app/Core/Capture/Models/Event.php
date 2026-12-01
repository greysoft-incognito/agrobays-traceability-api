<?php

namespace App\Core\Capture\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * An immutable record of one real-world action. Rows are append-only at the database level;
 * a mistake is fixed by a new event whose `supersedes` points at the one it replaces.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $type
 * @property string $stage
 * @property int $schema_version
 * @property array $payload
 * @property string|null $supersedes
 * @property string $status
 * @property array $flags
 * @property string|null $device_id
 * @property int|null $actor_id
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $recorded_at
 */
class Event extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CREATED_AT = 'recorded_at';

    public const UPDATED_AT = null;

    public const CORRECTION = 'entry.corrected';

    protected $fillable = [
        'id',
        'type',
        'stage',
        'schema_version',
        'actor_id',
        'device_id',
        'site_id',
        'occurred_at',
        'payload',
        'supersedes',
        'status',
        'flags',
    ];

    protected $attributes = [
        'status' => 'accepted',
        'flags' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'schema_version' => 'integer',
            'occurred_at' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'payload' => 'array',
            'flags' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Event $event) {
            $event->payload_hash = hash('sha256', json_encode($event->payload));
        });
    }

    /**
     * Client-generated UUIDv7 ids are kept; server-created events get a fresh one.
     */
    public function newUniqueId(): string
    {
        return (string) str()->uuid7();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function superseded(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes');
    }

    public function supersededBy(): HasOne
    {
        return $this->hasOne(self::class, 'supersedes');
    }

    /**
     * Events no later event replaces.
     */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereNotExists(fn ($sub) => $sub->selectRaw('1')
            ->from('events as newer')
            ->whereColumn('newer.supersedes', 'events.id'));
    }

    /**
     * The type whose data this event carries; a correction carries its corrected type.
     */
    public function effectiveType(): string
    {
        return $this->type === self::CORRECTION ? $this->payload['corrected_type'] : $this->type;
    }

    public function effectivePayload(): array
    {
        return $this->type === self::CORRECTION ? $this->payload['corrected_payload'] : $this->payload;
    }
}
