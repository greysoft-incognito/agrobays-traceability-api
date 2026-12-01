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
        Schema::create('access_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('channel', 16);
            $table->string('action', 48);
            $table->string('subject_ref', 64)->nullable();
            $table->string('decision', 8);
            $table->jsonb('context')->default('{}');
            $table->char('ip_hash', 64)->nullable();
            $table->timestampTz('occurred_at')->useCurrent();

            $table->index(['tenant_id', 'occurred_at']);
            $table->index(['tenant_id', 'subject_ref']);
        });

        DB::statement("alter table access_logs add constraint access_logs_decision_check check (decision in ('allowed', 'denied'))");

        TenantIsolation::enable('access_logs');
        TenantIsolation::appendOnly('access_logs');

        // Maps public label codes to their tenant so an anonymous lookup knows where to look.
        // Holds no tenant data beyond the code, so it is not tenant-isolated.
        Schema::create('public_codes', function (Blueprint $table) {
            $table->string('code', 48);
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->primary(['code', 'tenant_id']);
            $table->index('batch_id');
        });

        Schema::table('actors', function (Blueprint $table) {
            $table->boolean('discloses_name_publicly')->default(false)->after('verified_at');
        });
    }

    public function down(): void
    {
        Schema::table('actors', function (Blueprint $table) {
            $table->dropColumn('discloses_name_publicly');
        });

        Schema::dropIfExists('public_codes');
        Schema::dropIfExists('access_logs');
    }
};
