<?php

namespace App\Trace\Workspace;

use App\Core\Registry\CommodityInstaller;
use App\Core\Tenancy\Enums\AccessLevel;
use App\Core\Tenancy\MemberEnroller;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use App\Trace\Assurance\Contracts\ProfileDefinition;
use App\Trace\Assurance\ProfileEnabler;
use Illuminate\Support\Facades\DB;

/**
 * Sets up a new client workspace in one step: the tenant, its starter commodity and dictionary,
 * the destination profiles it checks against, and its first admin.
 */
class WorkspaceOnboarding
{
    public function __construct(
        protected TenantContext $context,
        protected CommodityInstaller $commodities,
        protected ProfileEnabler $profiles,
        protected MemberEnroller $members,
    ) {}

    /**
     * @param  list<ProfileDefinition>  $profiles  The first one becomes the active profile.
     * @param  array{email?: ?string, phone?: ?string, firstname: string, lastname?: ?string}  $admin
     */
    public function onboard(string $name, string $slug, string $template, array $profiles, array $admin, bool $publicLookup = false): Tenant
    {
        return DB::transaction(function () use ($name, $slug, $template, $profiles, $admin, $publicLookup) {
            $tenant = Tenant::create([
                'name' => $name,
                'slug' => $slug,
                'settings' => ['commodity' => $template, 'public_lookup' => $publicLookup],
            ]);

            $this->context->runAs($tenant, fn () => $this->commodities->install($template));

            foreach (array_values($profiles) as $index => $profile) {
                $this->profiles->enable($tenant, $profile, active: $index === 0);
            }

            $this->members->enroll($tenant, $admin, AccessLevel::CLIENT_ADMIN);

            return $tenant->refresh();
        });
    }
}
