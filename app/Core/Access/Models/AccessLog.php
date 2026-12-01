<?php

namespace App\Core\Access\Models;

use App\Core\Access\Enums\AccessAction;
use App\Core\Access\Enums\AccessChannel;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One audited read or change. Rows are append-only at the database level.
 *
 * @property string $id
 * @property int|null $user_id
 * @property AccessChannel $channel
 * @property AccessAction $action
 * @property string|null $subject_ref
 * @property string $decision
 * @property array $context
 * @property CarbonImmutable $occurred_at
 */
class AccessLog extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CREATED_AT = 'occurred_at';

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'channel', 'action', 'subject_ref', 'decision', 'context', 'ip_hash'];

    protected $attributes = [
        'context' => '{}',
    ];

    protected function casts(): array
    {
        return [
            'channel' => AccessChannel::class,
            'action' => AccessAction::class,
            'context' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) str()->uuid7();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
