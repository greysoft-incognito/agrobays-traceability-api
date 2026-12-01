<?php

namespace App\Core\Registry\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Personal details of an actor, encrypted at rest. The phone is also kept as a keyed hash for lookups.
 *
 * @property string $legal_name
 * @property string|null $phone
 * @property array|null $documents
 */
class ActorIdentity extends Model
{
    use BelongsToTenant;

    protected $primaryKey = 'actor_id';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'legal_name',
        'phone',
        'documents',
    ];

    protected function casts(): array
    {
        return [
            'legal_name' => 'encrypted',
            'phone' => 'encrypted',
            'documents' => 'encrypted:array',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (ActorIdentity $identity) {
            $identity->phone_hash = $identity->phone ? static::hashPhone($identity->phone) : null;
        });
    }

    public static function hashPhone(string $phone): string
    {
        return hash_hmac('sha256', preg_replace('/\D+/', '', $phone), config('app.key'));
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }
}
