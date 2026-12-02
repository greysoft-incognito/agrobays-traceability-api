<?php

namespace App\Core\Assurance\Models;

use App\Core\Assurance\Enums\SubmissionStatus;
use App\Core\Tenancy\Concerns\BelongsToTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One filing of an issued document with an authority, and what the authority answered.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $document_id
 * @property string $pathway
 * @property string $environment
 * @property array<string, mixed> $inputs
 * @property SubmissionStatus $status
 * @property string|null $external_id
 * @property string|null $reference_number
 * @property string|null $verification_number
 * @property string|null $detail
 * @property int $attempts
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $checked_at
 */
class Submission extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $fillable = [
        'document_id', 'pathway', 'environment', 'inputs', 'status', 'external_id', 'reference_number',
        'verification_number', 'detail', 'attempts', 'submitted_by', 'submitted_at', 'checked_at',
    ];

    protected $attributes = [
        'inputs' => '{}',
        'attempts' => 0,
    ];

    protected function casts(): array
    {
        return [
            'inputs' => 'array',
            'status' => SubmissionStatus::class,
            'attempts' => 'integer',
            'submitted_at' => 'immutable_datetime',
            'checked_at' => 'immutable_datetime',
        ];
    }

    public function newUniqueId(): string
    {
        return (string) str()->uuid7();
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
