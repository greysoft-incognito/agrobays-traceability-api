<?php

namespace App\Core\Capture\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stored photo or document: evidence for an event, such as a collection photo, or for a fact.
 * The id can come from the device, so an upload retried after a lost connection is stored once.
 *
 * @property string $id
 * @property string|null $event_id
 * @property string $path
 * @property string|null $original_name
 * @property string $mime
 * @property int $size
 * @property string $sha256
 * @property int|null $uploaded_by
 * @property CarbonImmutable $created_at
 */
class Attachment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['id', 'event_id', 'path', 'original_name', 'mime', 'size', 'sha256', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) str()->uuid7();
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeForEvent(Builder $query, string $eventId): void
    {
        $query->where('event_id', $eventId);
    }
}
