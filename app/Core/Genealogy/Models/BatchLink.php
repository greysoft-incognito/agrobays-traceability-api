<?php

namespace App\Core\Genealogy\Models;

use App\Core\Genealogy\Enums\LinkKind;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A quantity that moved from a parent batch into a child batch through one event.
 *
 * @property string $parent_id
 * @property string $child_id
 * @property LinkKind $kind
 * @property float $quantity
 * @property string $unit
 * @property string $event_id
 */
class BatchLink extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = ['parent_id', 'child_id', 'kind', 'quantity', 'unit', 'event_id'];

    protected function casts(): array
    {
        return [
            'kind' => LinkKind::class,
            'quantity' => 'float',
        ];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'parent_id');
    }

    public function child(): BelongsTo
    {
        return $this->belongsTo(Batch::class, 'child_id');
    }
}
