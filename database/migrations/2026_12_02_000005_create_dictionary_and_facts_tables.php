<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dictionary_keys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('key', 64);
            $table->string('label');
            $table->string('group', 32)->default('general');
            $table->string('value_type', 16);
            $table->string('unit', 16)->nullable();
            $table->jsonb('options')->default('[]');
            $table->jsonb('subjects')->default('[]');
            $table->string('owner', 64)->default('core');
            $table->text('help')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'key']);
            $table->index(['tenant_id', 'group']);
        });

        Schema::create('facts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('subject_type', 16);
            $table->uuid('subject_id');
            $table->string('key', 64);
            $table->jsonb('value');
            $table->string('unit', 16)->nullable();
            $table->foreignId('evidence_file_id')->nullable()->constrained('files')->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users');
            $table->uuid('event_id')->nullable();
            $table->timestampTz('recorded_at')->useCurrent();

            $table->foreign('event_id')->references('id')->on('events');
            $table->index(['tenant_id', 'subject_type', 'subject_id', 'key', 'recorded_at']);
        });

        TenantIsolation::enable('dictionary_keys');
        TenantIsolation::enable('facts');
        TenantIsolation::appendOnly('facts');
    }

    public function down(): void
    {
        Schema::dropIfExists('facts');
        Schema::dropIfExists('dictionary_keys');
    }
};
