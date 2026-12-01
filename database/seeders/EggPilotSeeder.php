<?php

namespace Database\Seeders;

use App\Core\Dictionary\Models\DictionaryKey;
use App\Core\Registry\Models\CommodityType;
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
    public function run(TenantContext $context, CodeSequence $codes): void
    {
        $config = require __DIR__.'/data/egg-pilot.php';

        $tenant = Tenant::firstOrCreate(['slug' => $config['tenant']['slug']], $config['tenant']);

        $context->runAs($tenant, function () use ($config, $codes) {
            CommodityType::updateOrCreate(['key' => $config['commodity']['key']], $config['commodity']);

            foreach ($config['sites'] as $site) {
                Site::firstOrCreate(['name' => $site['name']], [...$site, 'code' => $codes->next(Site::CODE_PREFIX)]);
            }

            foreach ($config['dictionary'] as $key) {
                DictionaryKey::updateOrCreate(['key' => $key['key']], $key);
            }
        });
    }
}
