<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('configurations')->insertOrIgnore([
            'key' => 'registration_open',
            'title' => 'Open sign-ups',
            'value' => '0',
            'type' => 'boolean',
            'col' => 12,
            'autogrow' => false,
            'hint' => 'When off, nobody can create an account on their own. Workspace admins still add members.',
            'secret' => false,
            'group' => 'access',
            'choices' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Cache::forget('laravel-dbconfig.configurations::build');
    }

    public function down(): void
    {
        DB::table('configurations')->where('key', 'registration_open')->delete();
    }
};
