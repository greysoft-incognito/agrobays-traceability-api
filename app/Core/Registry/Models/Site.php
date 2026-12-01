<?php

namespace App\Core\Registry\Models;

use App\Core\Registry\Enums\SiteKind;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A place where chain work happens, such as a collection point or cold room.
 *
 * @property string $id
 * @property string $code
 * @property string $name
 * @property SiteKind $kind
 */
class Site extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CODE_PREFIX = 'ST';

    protected $fillable = ['code', 'name', 'kind'];

    protected function casts(): array
    {
        return ['kind' => SiteKind::class];
    }

    /**
     * Sites named by code or id, as event envelopes reference them.
     *
     * @param  array<int, string>  $refs
     */
    public function scopeReferencedBy(Builder $query, array $refs): void
    {
        $ids = array_values(array_filter($refs, fn (string $ref) => str()->isUuid($ref)));

        $query->where(fn ($inner) => $inner->whereIn('code', $refs)->when($ids, fn ($any) => $any->orWhereIn('id', $ids)));
    }
}
