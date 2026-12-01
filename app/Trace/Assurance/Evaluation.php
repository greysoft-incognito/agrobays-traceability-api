<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Enums\RunStatus;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use Illuminate\Support\Arr;

/**
 * A profile's requirements checked against one lineage snapshot.
 */
final class Evaluation
{
    /**
     * @param  array<int, RequirementResult>  $results
     */
    public function __construct(
        public readonly ProfileDefinition $profile,
        public readonly LineageSnapshot $snapshot,
        public readonly array $results,
    ) {}

    public function met(): int
    {
        return count(array_filter($this->results, fn (RequirementResult $result) => $result->met));
    }

    public function total(): int
    {
        return count($this->results);
    }

    public function status(): RunStatus
    {
        return $this->met() === $this->total() ? RunStatus::MET : RunStatus::GAPS;
    }

    /**
     * @return array<int, RequirementResult>
     */
    public function gaps(): array
    {
        return array_values(array_filter($this->results, fn (RequirementResult $result) => ! $result->met));
    }

    public function headline(): string
    {
        $gaps = count($this->gaps());

        return $gaps
            ? trans_choice(':code has :count gap|:code has :count gaps', $gaps, ['code' => $this->snapshot->root])
            : __(':code meets :profile', ['code' => $this->snapshot->root, 'profile' => $this->profile->name()]);
    }

    public function summary(): string
    {
        if ($gaps = $this->gaps()) {
            $subjects = collect($gaps)
                ->map(fn (RequirementResult $gap) => $gap->blocking ? "{$gap->blocking['label']} ({$gap->blocking['ref']})" : $gap->subject)
                ->unique()
                ->values()
                ->all();

            return trans_choice('The gap traces back to :subjects.|The gaps trace back to :subjects.', count($gaps), [
                'subjects' => Arr::join($subjects, ', ', __(' and ')),
            ]);
        }

        $kinds = collect(['harvest' => ':count harvest batch|:count harvest batches', 'lot' => ':count collection lot|:count collection lots', 'graded' => ':count graded lot|:count graded lots'])
            ->map(fn (string $phrase, string $kind) => count($this->snapshot->ofKind($kind)) ? trans_choice($phrase, count($this->snapshot->ofKind($kind))) : null)
            ->filter()
            ->values()
            ->all();

        return $kinds
            ? __('Every requirement holds across :kinds.', ['kinds' => Arr::join($kinds, ', ', __(' and '))])
            : __('Every requirement holds for this batch.');
    }

    /**
     * @return array{kind: 'actor'|'origin', ref: string, label: string}|null
     */
    public function blockingSubject(): ?array
    {
        return collect($this->gaps())->first(fn (RequirementResult $gap) => $gap->blocking !== null)?->blocking;
    }
}
