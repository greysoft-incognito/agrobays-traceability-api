<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;
use Carbon\CarbonImmutable;

/**
 * Every origin behind the batch has a responsible actor, and every such actor is verified.
 */
class ActorVerified implements Requirement
{
    use ReadsHarvests;

    public function key(): string
    {
        return 'actor.verified';
    }

    public function title(): string
    {
        return __('Responsible actor is verified');
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $origins = collect($this->harvests($snapshot))
            ->map(fn (array $harvest) => $snapshot->origin($harvest['origin']))
            ->filter()
            ->unique('code')
            ->values();

        if ($origins->isEmpty()) {
            return $this->noHarvest($snapshot, __('Every responsible actor'));
        }

        if ($orphan = $origins->first(fn (array $origin) => ! $snapshot->actorOf($origin))) {
            return RequirementResult::gap($this, $orphan['name'], $orphan['code'], __('Origin :code has no responsible actor. Link it to its actor in the registry.', [
                'code' => $orphan['code'],
            ]), __('No responsible actor'), ['kind' => 'origin', 'ref' => $orphan['code'], 'label' => $orphan['name']]);
        }

        $actors = $origins->map(fn (array $origin) => $snapshot->actorOf($origin))->unique('code')->values();
        $pending = $actors->reject(fn (array $actor) => $actor['status'] === 'verified')->values();

        if ($actor = $pending->first()) {
            $scope = $this->label($actor).($pending->count() > 1 ? ' '.__('and :count more', ['count' => $pending->count() - 1]) : '');

            return RequirementResult::gap($this, $scope, $actor['code'], $actor['status'] === 'rejected'
                ? __('Verification was rejected. Review the actor\'s documents and verify again.')
                : __('Verification pending since :date. Upload ID and confirm the phone number, then verify the actor.', [
                    'date' => CarbonImmutable::parse($actor['registered_at'])->isoFormat('D MMM'),
                ]), __('Actor not verified'), ['kind' => 'actor', 'ref' => $actor['code'], 'label' => $actor['name']]);
        }

        $scope = $actors->count() === 1
            ? $this->label($actors->first())
            : __(':count actors, all verified', ['count' => $actors->count()]);

        return RequirementResult::met($this, $scope, $actors->count() === 1 ? $actors->first()['code'] : null);
    }

    protected function label(array $actor): string
    {
        return "{$actor['name']} ({$actor['code']})";
    }
}
