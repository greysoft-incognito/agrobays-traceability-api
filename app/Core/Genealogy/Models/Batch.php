<?php

namespace App\Core\Genealogy\Models;

use App\Core\Capture\Models\Event;
use App\Core\Genealogy\Enums\BatchKind;
use App\Core\Genealogy\Enums\CustodyModel;
use App\Core\Registry\Models\CommodityType;
use App\Core\Registry\Models\Origin;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A quantity of a commodity that moves through the chain under one code: a harvest, a lot, a
 * graded output or a crate. Batches are projected from events and rebuilt by corrections.
 *
 * @property string $id
 * @property string $code
 * @property BatchKind $kind
 * @property string $stage
 * @property string|null $commodity_type_id
 * @property string|null $origin_id
 * @property string|null $grade
 * @property CustodyModel|null $custody_model
 * @property float $quantity
 * @property string $unit
 * @property CarbonImmutable $produced_at
 * @property string $created_by_event_id
 * @property string|null $dispatch_code
 * @property CarbonImmutable|null $dispatched_at
 * @property string|null $holder_ref
 * @property CarbonImmutable|null $delivered_at
 */
class Batch extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = [
        'code',
        'kind',
        'stage',
        'commodity_type_id',
        'origin_id',
        'grade',
        'custody_model',
        'quantity',
        'unit',
        'produced_at',
        'created_by_event_id',
        'dispatch_code',
        'dispatched_at',
        'holder_ref',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => BatchKind::class,
            'custody_model' => CustodyModel::class,
            'quantity' => 'float',
            'produced_at' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'code';
    }

    public function commodity(): BelongsTo
    {
        return $this->belongsTo(CommodityType::class, 'commodity_type_id');
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Origin::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'created_by_event_id');
    }

    public function inputs(): HasMany
    {
        return $this->hasMany(BatchLink::class, 'child_id');
    }

    public function outputs(): HasMany
    {
        return $this->hasMany(BatchLink::class, 'parent_id');
    }

    /**
     * Quantity already sent on to child batches, optionally ignoring the links of one event.
     */
    public function allocated(?string $exceptEventId = null): float
    {
        return (float) $this->outputs()
            ->when($exceptEventId, fn ($query) => $query->where('event_id', '<>', $exceptEventId))
            ->sum('quantity');
    }
}
