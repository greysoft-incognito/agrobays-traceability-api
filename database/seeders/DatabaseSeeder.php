<?php

namespace Database\Seeders;

use App\Console\Commands\PublishProfiles;
use App\Console\Commands\SyncRoles;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the Agrobays platform workspace, its default super admin and the egg pilot tenant.
     */
    public function run(): void
    {
        $platform = Tenant::platform();

        if (! User::whereEmail('admin@example.com')->exists()) {
            $admin = User::factory()->create([
                'firstname' => 'Default',
                'lastname' => 'Admin',
                'email' => 'admin@example.com',
                'current_tenant_id' => $platform->id,
            ]);

            Artisan::call(SyncRoles::class);
            Artisan::call(SyncRoles::class, [
                'users' => [$admin->id],
                '--supes' => true,
                '--silent' => true,
                '--no-interaction' => true,
            ]);
        }

        Artisan::call(PublishProfiles::class);

        $this->call(EggPilotSeeder::class);
    }
}
