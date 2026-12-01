<?php

namespace App\Trace\Assurance;

use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Trace\Assurance\Contracts\DeclaresDictionaryKeys;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use Illuminate\Support\Facades\DB;

/**
 * Enables a profile in a workspace: lists it in `enabled_profiles` and adds the dictionary keys
 * it declares, owned by the profile. Keys the workspace already has are left as they are.
 */
class ProfileEnabler
{
    public function __construct(protected TenantContext $context) {}

    /**
     * @return array<int, string> The dictionary keys added.
     */
    public function enable(Tenant $tenant, ProfileDefinition $profile, bool $active = false): array
    {
        return DB::transaction(function () use ($tenant, $profile, $active) {
            $enabled = collect($tenant->settings->get('enabled_profiles', []))->push($profile->slug())->unique()->values()->all();
            $settings = $tenant->settings->put('enabled_profiles', $enabled);

            $tenant->update(['settings' => $active ? $settings->put('active_profile', $profile->slug()) : $settings]);

            return $this->context->runAs($tenant, fn () => $this->addKeys($profile));
        });
    }

    protected function addKeys(ProfileDefinition $profile): array
    {
        if (! $profile instanceof DeclaresDictionaryKeys) {
            return [];
        }

        return collect($profile->dictionaryKeys())
            ->map(fn (array $key) => DictionaryKey::firstOrCreate(['key' => $key['key']], [...$key, 'owner' => $profile->slug()]))
            ->filter(fn (DictionaryKey $key) => $key->wasRecentlyCreated)
            ->pluck('key')
            ->values()
            ->all();
    }
}
