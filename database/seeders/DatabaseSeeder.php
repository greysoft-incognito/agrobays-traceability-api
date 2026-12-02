<?php

namespace Database\Seeders;

use App\Console\Commands\PublishProfiles;
use App\Console\Commands\SyncRoles;
use App\Core\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seeds the Agrobays platform workspace, its default super admin and the egg pilot tenant.
     */
    public function run(): void
    {
        $platform = Tenant::platform();

        if (! User::whereEmail('admin@example.com')->exists()) {
            $admin = User::forceCreate([
                'firstname' => 'Default',
                'lastname' => 'Admin',
                'username' => 'admin',
                'email' => 'admin@example.com',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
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
