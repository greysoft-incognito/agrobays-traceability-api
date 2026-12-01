<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $defaults = ['type' => 'number', 'col' => 6, 'autogrow' => false, 'secret' => false, 'group' => 'limits', 'choices' => json_encode([]), 'created_at' => now(), 'updated_at' => now()];

        DB::table('configurations')->insertOrIgnore([
            [
                ...$defaults,
                'key' => 'field_download_limit',
                'title' => 'Field download limit',
                'value' => '500',
                'max' => 5000,
                'hint' => 'Most origins, and most batches, a field device downloads at a time.',
            ],
            [
                ...$defaults,
                'key' => 'query_timeout',
                'title' => 'Query timeout',
                'value' => '30',
                'max' => 300,
                'hint' => 'Seconds a database query may run for an app request before it is stopped. 0 turns the limit off.',
            ],
        ]);

        Cache::forget('laravel-dbconfig.configurations::build');
    }

    public function down(): void
    {
        DB::table('configurations')->whereIn('key', ['field_download_limit', 'query_timeout'])->delete();
    }
};
