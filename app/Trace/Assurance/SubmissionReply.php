<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Enums\SubmissionStatus;

/**
 * What an authority answered to a filing or a status check.
 */
final class SubmissionReply
{
    public function __construct(
        public readonly SubmissionStatus $status,
        public readonly ?string $externalId = null,
        public readonly ?string $referenceNumber = null,
        public readonly ?string $verificationNumber = null,
        public readonly ?string $detail = null,
    ) {}

    /**
     * The authority took the filing and has not decided on it yet.
     */
    public static function pending(string $externalId, ?string $detail = null): self
    {
        return new self(SubmissionStatus::SUBMITTED, $externalId, detail: $detail);
    }

    public static function available(string $externalId, ?string $referenceNumber, ?string $verificationNumber, ?string $detail = null): self
    {
        return new self(SubmissionStatus::AVAILABLE, $externalId, $referenceNumber, $verificationNumber, $detail);
    }

    public static function rejected(string $externalId, ?string $detail = null): self
    {
        return new self(SubmissionStatus::REJECTED, $externalId, detail: $detail);
    }

    public static function withdrawn(string $externalId, ?string $detail = null): self
    {
        return new self(SubmissionStatus::WITHDRAWN, $externalId, detail: $detail);
    }
}
