<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submission_credentials', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('pathway', 32);
            $table->string('environment', 16);
            $table->text('secrets');
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'pathway']);
        });

        TenantIsolation::enable('submission_credentials');

        Schema::create('submissions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('document_id')->constrained('documents');
            $table->string('pathway', 32);
            $table->string('environment', 16);
            $table->jsonb('inputs')->default('{}');
            $table->string('status', 16);
            $table->string('external_id', 64)->nullable();
            $table->string('reference_number', 64)->nullable();
            $table->string('verification_number', 64)->nullable();
            $table->string('detail', 1000)->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->timestampsTz();

            $table->index(['tenant_id', 'status', 'checked_at']);
            $table->index(['tenant_id', 'document_id']);
        });

        TenantIsolation::enable('submissions');
    }

    public function down(): void
    {
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('submission_credentials');
    }
};
