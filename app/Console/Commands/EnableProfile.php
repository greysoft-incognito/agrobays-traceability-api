<?php

namespace App\Console\Commands;

use App\Core\Tenancy\Models\Tenant;
use App\Profiles\ProfileCatalog;
use App\Trace\Assurance\ProfileEnabler;
use Illuminate\Console\Command;

class EnableProfile extends Command
{
    protected $signature = 'profiles:enable
        {workspace : Workspace slug}
        {profile : Profile slug, e.g. eu-deforestation}
        {--active : Also make it the profile the workspace checks lots against by default}';

    protected $description = 'Enable a destination profile in a workspace and add the dictionary keys it reads';

    public function handle(ProfileCatalog $catalog, ProfileEnabler $enabler): int
    {
        $tenant = Tenant::where('slug', $this->argument('workspace'))->first();
        $profile = collect($catalog->entries())->firstWhere('slug', $this->argument('profile'))?->latest;

        if (! $tenant || ! $profile) {
            $this->error(__('Unknown workspace or profile.'));

            return self::FAILURE;
        }

        $keys = $enabler->enable($tenant, $profile, (bool) $this->option('active'));

        $this->line(__(':profile is enabled in :workspace.', ['profile' => $profile->name(), 'workspace' => $tenant->name]));
        $this->line($keys ? __('Added dictionary keys: :keys', ['keys' => implode(', ', $keys)]) : __('No dictionary keys added.'));

        return self::SUCCESS;
    }
}
