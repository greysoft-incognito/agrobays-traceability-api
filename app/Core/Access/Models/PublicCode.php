<?php

namespace App\Core\Access\Models;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A label code that can be looked up anonymously, and the tenant it belongs to.
 *
 * @property string $code
 * @property string $tenant_id
 * @property string $batch_id
 */
class PublicCode extends Model
{
    public const UPDATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected $fillable = ['code', 'tenant_id', 'batch_id'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
