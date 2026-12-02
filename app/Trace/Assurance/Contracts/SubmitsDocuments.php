<?php

namespace App\Trace\Assurance\Contracts;

/**
 * A profile whose documents can be filed directly with an authority.
 */
interface SubmitsDocuments
{
    /**
     * The pathway that files this profile's documents, as registered in SubmissionAdapters.
     */
    public function submissionPathway(): string;
}
