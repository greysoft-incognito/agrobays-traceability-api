<?php

namespace App\Core\Capture\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A block of codes reserved for one device, so codes it hands out offline never clash.
 *
 * @property string $id
 * @property int|null $user_id
 * @property string $device_id
 * @property string $prefix
 * @property int $first
 * @property int $last
 * @property int $width
 * @property CarbonImmutable $created_at
 */
class DeviceCodeRange extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'device_id', 'prefix', 'first', 'last', 'width'];

    protected function casts(): array
    {
        return [
            'first' => 'integer',
            'last' => 'integer',
            'width' => 'integer',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function size(): int
    {
        return $this->last - $this->first + 1;
    }
}
