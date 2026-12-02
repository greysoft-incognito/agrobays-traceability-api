<?php

namespace App\Trace\Assurance\Jobs;

use App\Core\Assurance\Models\Submission;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Trace\Assurance\DocumentSubmitter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Sends one queued filing to its authority, inside its workspace.
 */
class SendSubmission implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * One try: a filing that may have reached the authority is never sent twice by the queue.
     */
    public int $tries = 1;

    public function __construct(public string $tenantId, public string $submissionId) {}

    public function handle(TenantContext $context, DocumentSubmitter $submitter): void
    {
        $tenant = Tenant::find($this->tenantId);

        if (! $tenant) {
            return;
        }

        $context->runAs($tenant, function () use ($submitter) {
            if ($submission = Submission::find($this->submissionId)) {
                $submitter->send($submission);
            }
        });
    }
}
