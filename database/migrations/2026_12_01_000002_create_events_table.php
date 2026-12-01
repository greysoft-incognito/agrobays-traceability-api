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
        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants');
            $table->string('type', 64);
            $table->string('stage', 32);
            $table->unsignedSmallInteger('schema_version');
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->string('device_id', 128)->nullable();
            $table->string('site_id', 64)->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('recorded_at')->useCurrent();
            $table->jsonb('payload');
            $table->char('payload_hash', 64);
            $table->uuid('supersedes')->nullable();
            $table->string('status', 16)->default('accepted');
            $table->jsonb('flags')->default('[]');

            $table->index(['tenant_id', 'type', 'occurred_at']);
            $table->index(['tenant_id', 'recorded_at']);
            $table->index('supersedes');
        });

        Schema::table('events', function (Blueprint $table) {
            $table->foreign('supersedes')->references('id')->on('events');
        });

        DB::statement("alter table events add constraint events_status_check check (status in ('accepted', 'flagged', 'rejected'))");

        TenantIsolation::enable('events');
        TenantIsolation::appendOnly('events');
    }

    public function down(): void
    {
        Schema::dropIfExists('events');
    }
};
