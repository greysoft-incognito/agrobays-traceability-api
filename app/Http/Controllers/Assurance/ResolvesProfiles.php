<?php

namespace App\Http\Controllers\Assurance;

use App\Core\Assurance\Models\ProfileVersion;
use App\Core\Tenancy\TenantContext;
use App\Profiles\ProfileCatalog;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use Illuminate\Validation\ValidationException;

trait ResolvesProfiles
{
    /**
     * The built definition of a published version, when this workspace has the profile enabled.
     */
    protected function definitionFor(ProfileVersion $version, string $field): ProfileDefinition
    {
        $definition = app(ProfileCatalog::class)->definition($version->slug, $version->version);

        if (! $definition || ! app(TenantContext::class)->tenant()?->enablesProfile($version->slug)) {
            throw ValidationException::withMessages([$field => __(':profile is not enabled in this workspace.', ['profile' => $version->label()])]);
        }

        return $definition;
    }

    /**
     * The newest definition of the workspace's active profile.
     */
    protected function activeDefinition(): ?ProfileDefinition
    {
        $slug = app(TenantContext::class)->tenant()?->settings->get('active_profile');

        return collect(app(ProfileCatalog::class)->entries())->firstWhere('slug', $slug)?->latest;
    }
}
