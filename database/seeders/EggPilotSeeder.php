<?php

namespace Database\Seeders;

use App\Core\Registry\CommodityInstaller;
use App\Core\Registry\Models\Site;
use App\Core\Support\CodeSequence;
use App\Core\Tenancy\Models\Tenant;
use App\Core\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Creates the Eggs@Agrobays pilot tenant with its commodity, sites and data dictionary.
 */
class EggPilotSeeder extends Seeder
{
    public function run(TenantContext $context, CodeSequence $codes, CommodityInstaller $commodities): void
    {
        $config = require __DIR__.'/data/egg-pilot.php';

        $tenant = Tenant::firstOrCreate(['slug' => $config['tenant']['slug']], $config['tenant']);

        $context->runAs($tenant, function () use ($config, $codes, $commodities) {
            $commodities->install($config['template']);

            foreach ($config['sites'] as $site) {
                Site::firstOrCreate(['name' => $site['name']], [...$site, 'code' => $codes->next(Site::CODE_PREFIX)]);
            }
        });
    }
}
