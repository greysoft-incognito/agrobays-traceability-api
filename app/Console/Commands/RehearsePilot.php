<?php

namespace App\Console\Commands;

use App\Console\Pilot\PilotRehearsal;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Profiles\ProfileCatalog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class RehearsePilot extends Command
{
    protected $signature = 'pilot:rehearse
        {tenant=eggs-agrobays : Slug of the workspace to rehearse in}
        {--keep : Keep the rehearsal data instead of rolling it back}';

    protected $description = 'Play one week of the egg cycle in a workspace and check every crate traces to its farm and meets the profile';

    public function handle(TenantContext $context, ProfileCatalog $catalog, PilotRehearsal $rehearsal): int
    {
        $tenant = Tenant::where('slug', $this->argument('tenant'))->first();
        $slug = $tenant?->settings->get('active_profile');
        $profile = collect($catalog->entries())->firstWhere('slug', $slug)?->latest;

        if (! $tenant || ! $profile) {
            $this->error(__('Workspace :slug was not found or has no active profile.', ['slug' => $this->argument('tenant')]));

            return self::FAILURE;
        }

        DB::beginTransaction();

        try {
            $report = $context->runAs($tenant, fn () => $rehearsal->run($profile, (string) $tenant->settings->get('commodity', 'eggs')));
        } catch (Throwable $exception) {
            DB::rollBack();
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->option('keep') ? DB::commit() : DB::rollBack();

        $this->table(['Check', 'Result'], [
            [__('Events recorded'), $report['events']],
            [__('Events flagged'), $report['flagged']],
            [__('Crates packed and dispatched'), $report['crates']],
            [__('Crates traced to farm and collection date'), "{$report['traced']} of {$report['crates']}"],
            [__(':profile met', ['profile' => $profile->name()]), "{$report['met']} of {$report['crates']}"],
        ]);

        foreach (array_slice($report['problems'], 0, 10) as $problem) {
            $this->warn($problem);
        }

        $this->line($this->option('keep') ? __('Rehearsal data kept.') : __('Rehearsal data rolled back.'));

        return $report['problems'] || $report['flagged'] ? self::FAILURE : self::SUCCESS;
    }
}
