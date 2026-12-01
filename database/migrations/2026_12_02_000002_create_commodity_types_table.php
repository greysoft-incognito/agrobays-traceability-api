<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commodity_types', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('key', 32);
            $table->string('name');
            $table->string('unit', 16);
            $table->unsignedInteger('pieces_per_unit')->nullable();
            $table->string('piece_name', 16)->nullable();
            $table->jsonb('grades')->default('[]');
            $table->jsonb('stages')->default('[]');
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
        });

        TenantIsolation::enable('commodity_types');
    }

    public function down(): void
    {
        Schema::dropIfExists('commodity_types');
    }
};
