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
        // Published profile contracts are shared by every tenant and never change once written.
        Schema::create('profile_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('slug', 64);
            $table->string('version', 16);
            $table->string('name', 120);
            $table->jsonb('contract');
            $table->char('fingerprint', 64);
            $table->timestampTz('published_at')->useCurrent();

            $table->unique(['slug', 'version']);
        });

        // Snapshots and document content are `json`, not `jsonb`, so the stored text keeps the key
        // order its hash was computed over.
        Schema::create('validation_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('batches');
            $table->foreignUuid('profile_version_id')->constrained('profile_versions');
            $table->string('status', 8);
            $table->unsignedSmallInteger('met');
            $table->unsignedSmallInteger('total');
            $table->string('headline', 160);
            $table->text('summary');
            $table->jsonb('requirements');
            $table->jsonb('blocking_subject')->nullable();
            $table->json('snapshot');
            $table->char('snapshot_hash', 64);
            $table->foreignId('run_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('checked_at')->useCurrent();

            $table->index(['tenant_id', 'batch_id', 'profile_version_id', 'checked_at']);
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('number', 32);
            $table->string('type', 32);
            $table->foreignUuid('batch_id')->constrained('batches');
            $table->foreignUuid('validation_run_id')->constrained('validation_runs');
            $table->json('content');
            $table->char('content_hash', 64);
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('issued_at')->useCurrent();

            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'issued_at']);
            $table->index('batch_id');
            $table->index('validation_run_id');
        });

        // Document numbers use a yearly prefix such as DMC-2026.
        Schema::table('code_sequences', function (Blueprint $table) {
            $table->string('prefix', 16)->change();
        });

        DB::statement("alter table validation_runs add constraint validation_runs_status_check check (status in ('met', 'gaps'))");

        TenantIsolation::appendOnly('profile_versions');
        TenantIsolation::enable('validation_runs');
        TenantIsolation::appendOnly('validation_runs');
        TenantIsolation::enable('documents');
        TenantIsolation::appendOnly('documents');
    }

    public function down(): void
    {
        Schema::table('code_sequences', function (Blueprint $table) {
            $table->string('prefix', 4)->change();
        });

        Schema::dropIfExists('documents');
        Schema::dropIfExists('validation_runs');
        Schema::dropIfExists('profile_versions');
    }
};
