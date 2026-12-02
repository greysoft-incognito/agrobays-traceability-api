<?php

namespace App\Http\Controllers\Assurance;

use App\Core\Assurance\Enums\SubmissionStatus;
use App\Core\Assurance\Models\Document;
use App\Core\Assurance\Models\Submission;
use App\Enums\HttpStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\Assurance\SubmissionCollection;
use App\Http\Resources\Assurance\SubmissionResource;
use App\Profiles\ProfileCatalog;
use App\Trace\Assurance\Contracts\SubmitsDocuments;
use App\Trace\Assurance\DocumentSubmitter;
use App\Trace\Assurance\SubmissionAdapters;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Filing issued documents directly with the authority their profile names.
 */
class SubmissionController extends Controller
{
    /**
     * Filings, newest first. Filter by `status` or `document_id`.
     */
    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', Rule::enum(SubmissionStatus::class)],
            'document_id' => ['nullable', 'uuid'],
        ]);

        $submissions = Submission::query()
            ->with('document:id,number')
            ->when($request->input('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->input('document_id'), fn ($q, $document) => $q->where('document_id', $document))
            ->orderByDesc('created_at')
            ->paginate($this->perPage($request));

        return new SubmissionCollection($submissions);
    }

    public function show(Submission $submission)
    {
        return new SubmissionResource($submission->load('document:id,number'));
    }

    /**
     * File a document through its profile's pathway. The filing is sent by the queue; poll it,
     * or wait for the hourly check to fill in the authority's reference number.
     */
    public function store(Request $request, Document $document, ProfileCatalog $catalog, SubmissionAdapters $adapters, DocumentSubmitter $submitter)
    {
        $version = $document->validationRun->profileVersion;
        $profile = $catalog->definition($version->slug, $version->version);

        if (! $profile instanceof SubmitsDocuments || ! $adapters->has($profile->submissionPathway())) {
            throw ValidationException::withMessages(['document' => __(':profile documents cannot be filed directly.', ['profile' => $version->name])]);
        }

        $pathway = $profile->submissionPathway();
        $inputs = $request->validate($adapters->get($pathway)->inputRules());
        $submission = $submitter->queue($document, $pathway, $inputs, $request->user()->id);

        return (new SubmissionResource($submission->refresh()->load('document:id,number')))
            ->respond(HttpStatus::ACCEPTED, __('Filing queued.'));
    }

    /**
     * Send a failed filing again.
     */
    public function retry(Submission $submission, DocumentSubmitter $submitter)
    {
        $submitter->retry($submission);

        return (new SubmissionResource($submission->refresh()->load('document:id,number')))
            ->respond(HttpStatus::ACCEPTED, __('Filing queued again.'));
    }

    /**
     * Ask the authority for its answer now instead of waiting for the hourly check.
     */
    public function check(Submission $submission, DocumentSubmitter $submitter)
    {
        $submitter->check($submission);

        return new SubmissionResource($submission->refresh()->load('document:id,number'));
    }
}
