<?php

namespace App\Core\Metering\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A closed month of usage for one workspace, priced at the rate in force when it closed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property CarbonImmutable $month
 * @property int $active_devices
 * @property string|null $rate
 * @property string|null $currency
 * @property string|null $amount
 * @property CarbonImmutable $closed_at
 */
class UsageStatement extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public $timestamps = false;

    protected $fillable = ['month', 'active_devices', 'rate', 'currency', 'amount', 'closed_at'];

    protected function casts(): array
    {
        return [
            'month' => 'immutable_date',
            'active_devices' => 'integer',
            'rate' => 'decimal:2',
            'amount' => 'decimal:2',
            'closed_at' => 'immutable_datetime',
        ];
    }
}
