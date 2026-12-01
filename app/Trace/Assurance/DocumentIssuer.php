<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Models\Document;
use App\Core\Assurance\Models\ValidationRun;
use App\Core\Support\CanonicalJson;
use App\Core\Support\CodeSequence;
use App\Trace\Assurance\Contracts\IssuesPackage;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use Illuminate\Validation\ValidationException;

/**
 * Issues a profile's document from a validation run that met every requirement. The document
 * content is built from the run's snapshot, so it certifies exactly what was checked.
 */
class DocumentIssuer
{
    public const NUMBER_WIDTH = 6;

    public function __construct(protected CodeSequence $sequence) {}

    public function issue(ValidationRun $run, ProfileDefinition $profile, ?int $userId): Document
    {
        $version = $run->profileVersion;
        $latest = ValidationRun::latestFor($run->batch, $version)->value('id');

        if (! $run->isMet()) {
            throw ValidationException::withMessages(['validation_run_id' => __('Only a run with every requirement met can produce a document.')]);
        }

        if ($latest !== $run->id) {
            throw ValidationException::withMessages(['validation_run_id' => __(':code was checked again after this run. Issue from the latest run.', ['code' => $run->batch->code])]);
        }

        $snapshot = LineageSnapshot::fromArray($run->snapshot);
        $issuedAt = now()->toImmutable()->startOfSecond();
        $number = $this->sequence->next($profile->numberPrefix().'-'.$issuedAt->year, self::NUMBER_WIDTH);

        $content = [
            'number' => $number,
            'type' => $profile->documentType(),
            'type_label' => $profile->documentLabel(),
            'batch_code' => $snapshot->root,
            'issued_at' => $issuedAt->toIso8601String(),
            'profile_version' => [
                'id' => $version->id,
                'slug' => $version->slug,
                'name' => $version->name,
                'version' => $version->version,
                'met' => $run->met,
                'total' => $run->total,
            ],
            'validation_run_id' => $run->id,
            'snapshot_hash' => $run->snapshot_hash,
            'verify_path' => '/c/'.$snapshot->root,
            'fields' => [
                ...$profile->documentFields($snapshot),
                ['label' => __('Profile'), 'value' => __(':profile · :met of :total met', ['profile' => $version->label(), 'met' => $run->met, 'total' => $run->total])],
            ],
            'lineage' => $snapshot->mainPath(),
        ];

        if ($profile instanceof IssuesPackage) {
            $content['package'] = $profile->package($snapshot);
        }

        return Document::create([
            'number' => $number,
            'type' => $profile->documentType(),
            'batch_id' => $run->batch_id,
            'validation_run_id' => $run->id,
            'content' => $content,
            'content_hash' => CanonicalJson::hash($content),
            'issued_by' => $userId,
            'issued_at' => $issuedAt,
        ]);
    }
}
