<?php

namespace App\Trace\Assurance;

use App\Core\Assurance\Enums\SubmissionStatus;
use App\Core\Assurance\Models\Document;
use App\Core\Assurance\Models\Submission;
use App\Core\Assurance\Models\SubmissionCredential;
use App\Trace\Assurance\Jobs\SendSubmission;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Validation\ValidationException;

/**
 * Files issued documents through their profile's pathway and writes back what the authority
 * answers. A failed filing is never resent on its own, so an authority never gets a duplicate.
 */
class DocumentSubmitter
{
    /**
     * How long to wait between asking the authority about a filing.
     */
    public const CHECK_INTERVAL_MINUTES = 60;

    public function __construct(protected SubmissionAdapters $adapters) {}

    /**
     * @param  array<string, mixed>  $inputs
     */
    public function queue(Document $document, string $pathway, array $inputs, ?int $userId): Submission
    {
        $credential = SubmissionCredential::where('pathway', $pathway)->first()
            ?? throw ValidationException::withMessages(['pathway' => __('Add this workspace\'s :pathway credentials first.', ['pathway' => $this->adapters->get($pathway)->label()])]);

        $problems = $this->adapters->get($pathway)->inputProblems($document->content, $inputs);

        if ($problems) {
            throw ValidationException::withMessages($problems);
        }

        $active = Submission::where('document_id', $document->id)
            ->whereIn('status', [SubmissionStatus::QUEUED, SubmissionStatus::SUBMITTED, SubmissionStatus::AVAILABLE])
            ->exists();

        if ($active) {
            throw ValidationException::withMessages(['document' => __(':number is already filed.', ['number' => $document->number])]);
        }

        $submission = Submission::create([
            'document_id' => $document->id,
            'pathway' => $pathway,
            'environment' => $credential->environment,
            'inputs' => $inputs,
            'status' => SubmissionStatus::QUEUED,
            'submitted_by' => $userId,
        ]);

        SendSubmission::dispatch($submission->tenant_id, $submission->id)->afterCommit();

        return $submission;
    }

    /**
     * Puts a failed filing back in the queue.
     */
    public function retry(Submission $submission): Submission
    {
        if ($submission->status !== SubmissionStatus::FAILED) {
            throw ValidationException::withMessages(['submission' => __('Only a failed filing can be sent again.')]);
        }

        $submission->update(['status' => SubmissionStatus::QUEUED, 'detail' => null]);

        SendSubmission::dispatch($submission->tenant_id, $submission->id)->afterCommit();

        return $submission;
    }

    public function send(Submission $submission): Submission
    {
        if ($submission->status !== SubmissionStatus::QUEUED) {
            return $submission;
        }

        $submission->increment('attempts');

        try {
            $reply = $this->adapters->get($submission->pathway)->submit(
                $submission->document->content,
                $submission->inputs,
                $submission->environment,
                $this->secrets($submission),
            );
        } catch (SubmissionRefused|ConnectionException $exception) {
            $submission->update(['status' => SubmissionStatus::FAILED, 'detail' => str($exception->getMessage())->limit(990)->value()]);

            return $submission;
        }

        return $this->record($submission, $reply, ['submitted_at' => now()]);
    }

    /**
     * Asks the authority for its answer on a filing that is waiting for one.
     */
    public function check(Submission $submission): Submission
    {
        if (! $submission->status->awaitsAuthority() || ! $submission->external_id) {
            return $submission;
        }

        try {
            $reply = $this->adapters->get($submission->pathway)->check($submission->external_id, $submission->environment, $this->secrets($submission));
        } catch (SubmissionRefused|ConnectionException $exception) {
            $submission->update(['checked_at' => now(), 'detail' => str($exception->getMessage())->limit(990)->value()]);

            return $submission;
        }

        return $this->record($submission, $reply, ['checked_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    protected function record(Submission $submission, SubmissionReply $reply, array $extra): Submission
    {
        $submission->update([
            ...$extra,
            'status' => $reply->status,
            'external_id' => $reply->externalId ?? $submission->external_id,
            'reference_number' => $reply->referenceNumber ?? $submission->reference_number,
            'verification_number' => $reply->verificationNumber ?? $submission->verification_number,
            'detail' => $reply->detail,
        ]);

        return $submission;
    }

    /**
     * @return array<string, string>
     */
    protected function secrets(Submission $submission): array
    {
        return SubmissionCredential::where('pathway', $submission->pathway)->first()?->secrets ?? [];
    }
}
