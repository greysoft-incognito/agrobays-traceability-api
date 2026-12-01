<?php

namespace App\Core\Dictionary\Models;

use App\Core\Dictionary\Enums\FactSubject;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A generic, append-only observation about an actor, origin or batch, keyed by the data dictionary.
 * The newest fact for a subject and key is the current value.
 *
 * @property string $subject_type
 * @property string $subject_id
 * @property string $key
 * @property mixed $value
 */
class Fact extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CREATED_AT = 'recorded_at';

    public const UPDATED_AT = null;

    protected $fillable = [
        'subject_type',
        'subject_id',
        'key',
        'value',
        'unit',
        'evidence_file_id',
        'recorded_by',
        'event_id',
    ];

    protected function casts(): array
    {
        return [
            'subject_type' => FactSubject::class,
            'value' => 'json',
            'recorded_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) str()->uuid7();
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeAbout(Builder $query, FactSubject $subject, string $id): Builder
    {
        return $query->where('subject_type', $subject)->where('subject_id', $id);
    }

    /**
     * Only the newest fact per subject and key. Ids are UUIDv7, so a larger id is a later fact.
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNotExists(fn ($newer) => $newer
            ->from('facts as newer')
            ->whereColumn('newer.subject_type', 'facts.subject_type')
            ->whereColumn('newer.subject_id', 'facts.subject_id')
            ->whereColumn('newer.key', 'facts.key')
            ->whereColumn('newer.id', '>', 'facts.id'));
    }
}
