<?php

namespace App\Core\Assurance\Enums;

/**
 * Where a document stands with the authority it was filed with.
 */
enum SubmissionStatus: string
{
    /** Waiting for the queue worker to send it. */
    case QUEUED = 'queued';

    /** Accepted for processing; the authority has not issued its reference yet. */
    case SUBMITTED = 'submitted';

    /** Registered, with a reference number later shipments can cite. */
    case AVAILABLE = 'available';

    case REJECTED = 'rejected';

    case WITHDRAWN = 'withdrawn';

    /** Not sent: bad credentials, a refused request or the service unreachable. Can be retried. */
    case FAILED = 'failed';

    public function awaitsAuthority(): bool
    {
        return $this === self::SUBMITTED;
    }
}
