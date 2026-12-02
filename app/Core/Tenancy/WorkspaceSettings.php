<?php

namespace App\Core\Tenancy;

use App\Core\Tenancy\Models\Tenant;
use Illuminate\Validation\ValidationException;

/**
 * Changes a workspace's name, status and the settings its admins control.
 */
class WorkspaceSettings
{
    /**
     * @param  array{name?: string, status?: string, active_profile?: string, public_lookup?: bool}  $changes
     */
    public function update(Tenant $tenant, array $changes): Tenant
    {
        $settings = $tenant->settings;

        if (array_key_exists('active_profile', $changes)) {
            if (! $tenant->enablesProfile($changes['active_profile'])) {
                throw ValidationException::withMessages(['active_profile' => __('Enable :profile in this workspace first.', ['profile' => $changes['active_profile']])]);
            }

            $settings = $settings->put('active_profile', $changes['active_profile']);
        }

        if (array_key_exists('public_lookup', $changes)) {
            $settings = $settings->put('public_lookup', (bool) $changes['public_lookup']);
        }

        $tenant->update([
            ...collect($changes)->only(['name', 'status'])->all(),
            'settings' => $settings,
        ]);

        return $tenant;
    }
}
