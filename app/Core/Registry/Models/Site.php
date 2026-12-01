<?php

namespace App\Core\Registry\Models;

use App\Core\Registry\Enums\SiteKind;
use App\Core\Tenancy\Concerns\BelongsToTenant;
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
}
