<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = ['type' => 'string', 'value' => null, 'max' => null, 'col' => 12, 'autogrow' => false, 'secret' => false, 'group' => 'operations', 'choices' => json_encode([]), 'created_at' => now(), 'updated_at' => now()];

        DB::table('configurations')->insertOrIgnore([
            [
                ...$defaults,
                'key' => 'ops_alert_emails',
                'title' => 'Alert emails',
                'hint' => 'Comma-separated addresses that get an email when the hourly operations check finds a problem.',
            ],
            [
                ...$defaults,
                'key' => 'ops_alert_phones',
                'title' => 'Alert phone numbers',
                'hint' => 'Comma-separated numbers, with country code, that get an SMS for the same problems.',
            ],
        ]);

        Cache::forget('laravel-dbconfig.configurations::build');
    }

    public function down(): void
    {
        DB::table('configurations')->whereIn('key', ['ops_alert_emails', 'ops_alert_phones'])->delete();
    }
};
