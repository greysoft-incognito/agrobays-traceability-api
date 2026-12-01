<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('origins', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('actor_id')->constrained('actors');
            $table->foreignUuid('site_id')->nullable()->constrained('sites')->nullOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('kind', 16);
            $table->decimal('accuracy_m', 8, 2)->nullable();
            $table->string('capture_method', 16);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'actor_id']);
        });

        DB::statement('alter table origins add column geometry geometry(Geometry, 4326) not null');
        DB::statement('create index origins_geometry_index on origins using gist (geometry)');
        DB::statement("alter table origins add constraint origins_geometry_kind_check check (
            (kind = 'polygon' and geometrytype(geometry) in ('POLYGON', 'MULTIPOLYGON'))
            or (kind in ('point', 'facility') and geometrytype(geometry) = 'POINT')
        )");

        TenantIsolation::enable('origins');
    }

    public function down(): void
    {
        Schema::dropIfExists('origins');
    }
};
