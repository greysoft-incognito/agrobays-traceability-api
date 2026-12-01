<?php

namespace App\Core\Assurance\Models;

use App\Core\Assurance\Enums\RunStatus;
use App\Core\Genealogy\Models\Batch;
use App\Core\Support\Casts\AsCanonicalJson;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One check of a batch against a profile version, with the lineage snapshot it was judged on.
 * Rows are append-only.
 *
 * @property string $id
 * @property string $batch_id
 * @property string $profile_version_id
 * @property RunStatus $status
 * @property int $met
 * @property int $total
 * @property string $headline
 * @property string $summary
 * @property array $requirements
 * @property array|null $blocking_subject
 * @property array $snapshot
 * @property string $snapshot_hash
 * @property int|null $run_by
 * @property CarbonImmutable $checked_at
 */
class ValidationRun extends Model
{
    use BelongsToTenant;
    use HasUuids;

    public const CREATED_AT = 'checked_at';

    public const UPDATED_AT = null;

    protected $fillable = [
        'batch_id',
        'profile_version_id',
        'status',
        'met',
        'total',
        'headline',
        'summary',
        'requirements',
        'blocking_subject',
        'snapshot',
        'snapshot_hash',
        'run_by',
    ];

    protected function casts(): array
    {
        return [
            'status' => RunStatus::class,
            'met' => 'integer',
            'total' => 'integer',
            'requirements' => 'array',
            'blocking_subject' => 'array',
            'snapshot' => AsCanonicalJson::class,
            'checked_at' => 'immutable_datetime',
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

    public function profileVersion(): BelongsTo
    {
        return $this->belongsTo(ProfileVersion::class);
    }

    public function scopeLatestFor(Builder $query, Batch $batch, ProfileVersion $version): void
    {
        $query->where('batch_id', $batch->id)
            ->where('profile_version_id', $version->id)
            ->orderByDesc('checked_at')
            ->orderByDesc('id');
    }

    public function isMet(): bool
    {
        return $this->status === RunStatus::MET;
    }
}
