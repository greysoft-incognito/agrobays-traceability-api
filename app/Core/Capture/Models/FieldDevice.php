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
 * A phone that syncs with the workspace: who used it last, when, and how many events it still holds.
 *
 * @property string $id
 * @property string $device_id
 * @property int|null $user_id
 * @property int $queued
 * @property CarbonImmutable $last_seen_at
 */
class FieldDevice extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['device_id', 'user_id', 'queued', 'last_seen_at'];

    protected function casts(): array
    {
        return [
            'queued' => 'integer',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Devices that reported events still waiting on the phone.
     */
    public function scopeHoldingEvents(Builder $query): void
    {
        $query->where('queued', '>', 0);
    }
}
