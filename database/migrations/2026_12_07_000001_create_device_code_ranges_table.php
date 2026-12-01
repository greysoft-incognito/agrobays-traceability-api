<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_code_ranges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('device_id', 128);
            $table->string('prefix', 16);
            $table->unsignedInteger('first');
            $table->unsignedInteger('last');
            $table->unsignedSmallInteger('width');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'device_id', 'prefix', 'created_at']);
        });

        TenantIsolation::enable('device_code_ranges');

        Schema::table('events', function (Blueprint $table) {
            $table->index(['actor_id', 'type', 'recorded_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['actor_id', 'type', 'recorded_at']);
        });

        Schema::dropIfExists('device_code_ranges');
    }
};
