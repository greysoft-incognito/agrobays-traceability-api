<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('field_devices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('device_id', 128);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('queued')->default(0);
            $table->timestampTz('last_seen_at');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'device_id']);
            $table->index(['tenant_id', 'queued']);
        });

        TenantIsolation::enable('field_devices');
    }

    public function down(): void
    {
        Schema::dropIfExists('field_devices');
    }
};
