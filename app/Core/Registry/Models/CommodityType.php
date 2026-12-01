<?php

namespace App\Core\Registry\Models;

use App\Core\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A commodity a tenant trades, with its counting unit, grades and the chain stages it uses.
 *
 * @property string $key
 * @property string $name
 * @property string $unit
 * @property int|null $pieces_per_unit
 * @property string|null $piece_name
 * @property Collection $grades
 * @property Collection $stages
 */
class CommodityType extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = ['key', 'name', 'unit', 'pieces_per_unit', 'piece_name', 'grades', 'stages'];

    protected $attributes = [
        'grades' => '[]',
        'stages' => '[]',
    ];

    protected function casts(): array
    {
        return [
            'pieces_per_unit' => 'integer',
            'grades' => 'collection',
            'stages' => 'collection',
        ];
    }

    /**
     * The piece count of a quantity in this commodity's unit, e.g. "30 eggs".
     */
    public function pieces(float $quantity, string $unit): ?string
    {
        if (! $this->pieces_per_unit || ! $this->piece_name || $unit !== $this->unit) {
            return null;
        }

        $count = (int) round($quantity * $this->pieces_per_unit);

        return $count.' '.str($this->piece_name)->plural($count);
    }
}
