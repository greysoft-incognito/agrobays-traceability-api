<?php

namespace App\Trace\Assurance;

use App\Trace\Assurance\Contracts\Requirement;

/**
 * The outcome of one requirement. A gap names the batch, origin or actor to fix and how; when
 * the fix belongs to an actor or origin, `blocking` points at it.
 */
final class RequirementResult
{
    /**
     * @param  array{kind: 'actor'|'origin', ref: string, label: string}|null  $blocking
     */
    public function __construct(
        public readonly string $key,
        public readonly string $title,
        public readonly string $scope,
        public readonly bool $met,
        public readonly ?string $subject = null,
        public readonly ?string $fix = null,
        public readonly ?string $gapLabel = null,
        public readonly ?array $blocking = null,
    ) {}

    public static function met(Requirement $requirement, string $scope, ?string $subject = null): self
    {
        return new self($requirement->key(), $requirement->title(), $scope, true, $subject);
    }

    /**
     * @param  array{kind: 'actor'|'origin', ref: string, label: string}|null  $blocking
     */
    public static function gap(Requirement $requirement, string $scope, string $subject, string $fix, string $gapLabel, ?array $blocking = null): self
    {
        return new self($requirement->key(), $requirement->title(), $scope, false, $subject, $fix, $gapLabel, $blocking);
    }

    /**
     * @return array{key: string, title: string, scope: string, result: 'met'|'gap', subject: string|null, fix: string|null, gap_label: string|null}
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'title' => $this->title,
            'scope' => $this->scope,
            'result' => $this->met ? 'met' : 'gap',
            'subject' => $this->subject,
            'fix' => $this->fix,
            'gap_label' => $this->gapLabel,
        ];
    }
}
