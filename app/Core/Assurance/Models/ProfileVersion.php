<?php

namespace App\Core\Assurance\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * A published profile contract. Rows are append-only: a changed contract is a new version.
 *
 * @property string $id
 * @property string $slug
 * @property string $version
 * @property string $name
 * @property array $contract
 * @property string $fingerprint
 * @property CarbonImmutable $published_at
 */
class ProfileVersion extends Model
{
    use HasUuids;

    public const CREATED_AT = 'published_at';

    public const UPDATED_AT = null;

    protected $fillable = ['slug', 'version', 'name', 'contract', 'fingerprint'];

    protected function casts(): array
    {
        return [
            'contract' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function label(): string
    {
        return "{$this->name} v{$this->version}";
    }
}
