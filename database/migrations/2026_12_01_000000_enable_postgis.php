<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The app role is not a superuser, so PostGIS is expected to be installed by the
     * database provisioning step; this only creates it where the role is allowed to.
     */
    public function up(): void
    {
        $installed = DB::selectOne("select 1 as ok from pg_extension where extname = 'postgis'");

        if (! $installed) {
            DB::statement('create extension postgis');
        }
    }

    public function down(): void
    {
        //
    }
};
