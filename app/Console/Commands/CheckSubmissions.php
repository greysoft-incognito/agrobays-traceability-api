<?php

namespace App\Console\Commands;

use App\Core\Assurance\Enums\SubmissionStatus;
use App\Core\Assurance\Models\Submission;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Trace\Assurance\DocumentSubmitter;
use Illuminate\Console\Command;

class CheckSubmissions extends Command
{
    /**
     * Most filings checked per workspace in one run.
     */
    public const BATCH = 100;

    protected $signature = 'submissions:check';

    protected $description = 'Ask filing authorities for the reference numbers of documents waiting on them';

    public function handle(TenantContext $context, DocumentSubmitter $submitter): int
    {
        $due = now()->subMinutes(DocumentSubmitter::CHECK_INTERVAL_MINUTES);
        $checked = 0;

        Tenant::query()->orderBy('slug')->each(function (Tenant $tenant) use ($context, $submitter, $due, &$checked) {
            $context->runAs($tenant, function () use ($submitter, $due, &$checked) {
                Submission::query()
                    ->where('status', SubmissionStatus::SUBMITTED)
                    ->where('submitted_at', '<=', $due)
                    ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<=', $due))
                    ->orderBy('submitted_at')
                    ->limit(self::BATCH)
                    ->get()
                    ->each(function (Submission $submission) use ($submitter, &$checked) {
                        $submitter->check($submission);
                        $checked++;
                    });
            });
        });

        $this->info(trans_choice(':count filing checked.|:count filings checked.', $checked));

        return self::SUCCESS;
    }
}
