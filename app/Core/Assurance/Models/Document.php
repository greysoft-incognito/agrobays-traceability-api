<?php

namespace App\Core\Assurance\Models;

use App\Core\Genealogy\Models\Batch;
use App\Core\Support\Casts\AsCanonicalJson;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An issued document, such as a movement certificate. `content` is the exact package the
 * content hash covers. Rows are append-only.
 *
 * @property string $id
 * @property string $number
 * @property string $type
 * @property string $batch_id
 * @property string $validation_run_id
 * @property array $content
 * @property string $content_hash
 * @property int|null $issued_by
 * @property CarbonImmutable $issued_at
 */
class Document extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CREATED_AT = 'issued_at';

    public const UPDATED_AT = null;

    protected $fillable = ['number', 'type', 'batch_id', 'validation_run_id', 'content', 'content_hash', 'issued_by', 'issued_at'];

    protected function casts(): array
    {
        return [
            'content' => AsCanonicalJson::class,
            'issued_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) str()->uuid7();
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    public function validationRun(): BelongsTo
    {
        return $this->belongsTo(ValidationRun::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
