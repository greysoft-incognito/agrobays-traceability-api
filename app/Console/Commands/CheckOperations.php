<?php

namespace App\Console\Commands;

use App\Core\Capture\Models\Event;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Profiles\ProfileCatalog;
use App\Support\Operations\OperationsAlerts;
use App\Trace\Assurance\ProfilePublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CheckOperations extends Command
{
    public const STALE_JOB_MINUTES = 15;

    protected $signature = 'ops:check';

    protected $description = 'Report failed or stuck jobs, unpublished profiles and events flagged in the last 24 hours, and alert the people on call';

    public function handle(TenantContext $context, ProfileCatalog $catalog, ProfilePublisher $publisher, OperationsAlerts $alerts): int
    {
        $problems = [];

        if ($failed = DB::table('failed_jobs')->count()) {
            $problems[] = trans_choice(':count queued job failed. See `php artisan queue:failed`.|:count queued jobs failed. See `php artisan queue:failed`.', $failed);
        }

        $stale = DB::table('jobs')->where('available_at', '<', now()->subMinutes(self::STALE_JOB_MINUTES)->getTimestamp())->count();

        if ($stale) {
            $problems[] = __(':count jobs have waited over :minutes minutes. Check the queue worker.', ['count' => $stale, 'minutes' => self::STALE_JOB_MINUTES]);
        }

        foreach ($catalog->definitions() as $definition) {
            if (! $publisher->find($definition)) {
                $problems[] = __(':profile v:version is not published. Run `php artisan profiles:publish`.', ['profile' => $definition->name(), 'version' => $definition->version()]);
            }
        }

        Tenant::query()->orderBy('slug')->each(function (Tenant $tenant) use ($context, &$problems) {
            $flagged = $context->runAs($tenant, fn () => Event::current()
                ->where('status', 'flagged')
                ->where('recorded_at', '>=', now()->subDay())
                ->count());

            if ($flagged) {
                $problems[] = __(':tenant: :count flagged in the last 24 hours.', ['tenant' => $tenant->name, 'count' => trans_choice(':count event|:count events', $flagged)]);
            }
        });

        foreach ($problems as $problem) {
            $this->warn($problem);
            Log::warning("ops:check {$problem}");
        }

        if ($alerts->report($problems)) {
            $this->info(__('Alert sent.'));
        }

        if (! $problems) {
            $this->info(__('All checks passed.'));
        }

        return $problems ? self::FAILURE : self::SUCCESS;
    }
}
