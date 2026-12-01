<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Assurance\Models\ValidationRun;
use App\Core\Genealogy\Models\Batch;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\Contracts\Requirement;

/**
 * Checks batches against a profile version: `evaluate` only reports, `run` also records the
 * result and the snapshot it was judged on.
 */
class ProfileValidator
{
    public function __construct(protected LineageSnapshotBuilder $snapshots) {}

    public function evaluate(Batch $batch, ProfileDefinition $profile): Evaluation
    {
        $snapshot = $this->snapshots->build($batch);

        return new Evaluation(
            $profile,
            $snapshot,
            array_map(fn (Requirement $requirement) => $requirement->check($snapshot), $this->requirements($profile, $snapshot)),
        );
    }

    public function run(Batch $batch, ProfileDefinition $profile, ProfileVersion $version, ?int $userId): ValidationRun
    {
        $evaluation = $this->evaluate($batch, $profile);

        return ValidationRun::create([
            'batch_id' => $batch->id,
            'profile_version_id' => $version->id,
            'status' => $evaluation->status(),
            'met' => $evaluation->met(),
            'total' => $evaluation->total(),
            'headline' => $evaluation->headline(),
            'summary' => $evaluation->summary(),
            'requirements' => array_map(fn (RequirementResult $result) => $result->toArray(), $evaluation->results),
            'blocking_subject' => $evaluation->blockingSubject(),
            'snapshot' => $evaluation->snapshot->toArray(),
            'snapshot_hash' => $evaluation->snapshot->hash(),
            'run_by' => $userId,
        ])->setRelation('batch', $batch)->setRelation('profileVersion', $version);
    }

    /**
     * The profile's requirements, led by a completeness gap when the snapshot was cut short.
     *
     * @return array<int, Requirement>
     */
    protected function requirements(ProfileDefinition $profile, LineageSnapshot $snapshot): array
    {
        return $snapshot->isComplete() ? $profile->requirements() : [new CompleteLineage, ...$profile->requirements()];
    }
}
