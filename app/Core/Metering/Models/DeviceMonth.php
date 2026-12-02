<?php

namespace App\Core\Metering\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A field device that contacted the server at least once in a calendar month.
 *
 * @property string $device_id
 * @property CarbonImmutable $month
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 */
class DeviceMonth extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['device_id', 'month', 'first_seen_at', 'last_seen_at'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }
}
