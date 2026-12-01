<?php

namespace App\Profiles\Rules;

use App\Trace\Assurance\Contracts\Requirement;
use App\Trace\Assurance\LineageSnapshot;
use App\Trace\Assurance\RequirementResult;

/**
 * Every origin, or every responsible actor, behind the batch has a dictionary fact set to true
 * with an evidence file attached, such as a land-rights document.
 */
class FactWithEvidence implements Requirement
{
    use ReadsOrigins;

    /**
     * @param  'origin'|'actor'  $subject
     */
    public function __construct(
        protected string $ruleKey,
        protected string $subject,
        protected string $factKey,
        protected string $ruleTitle,
        protected string $missingLabel,
        protected string $missingFix,
    ) {}

    public function key(): string
    {
        return $this->ruleKey;
    }

    public function title(): string
    {
        return $this->ruleTitle;
    }

    public function check(LineageSnapshot $snapshot): RequirementResult
    {
        $origins = $this->origins($snapshot);
        $subjects = $this->subject === 'actor'
            ? collect($origins)->map(fn (array $origin) => $snapshot->actorOf($origin))->filter()->unique('code')->values()->all()
            : $origins;
        $scope = $this->subject === 'actor' ? __('Every responsible actor') : __('Every contributing plot');

        if (! $subjects) {
            return $this->noHarvest($snapshot, $scope);
        }

        foreach ($subjects as $subject) {
            $fact = $snapshot->fact($this->subject, $subject['code'], $this->factKey);

            if (($fact['value'] ?? null) !== true || ! $fact['evidence']) {
                return RequirementResult::gap($this, $scope, $subject['code'], __($this->missingFix, [
                    'name' => $subject['name'],
                    'code' => $subject['code'],
                    'key' => $this->factKey,
                ]), __($this->missingLabel), ['kind' => $this->subject, 'ref' => $subject['code'], 'label' => $subject['name']]);
            }
        }

        return RequirementResult::met($this, $scope);
    }
}
