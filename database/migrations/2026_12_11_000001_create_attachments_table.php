<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attachments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->uuid('event_id')->nullable();
            $table->string('path');
            $table->string('original_name')->nullable();
            $table->string('mime', 128);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'event_id']);
        });

        TenantIsolation::enable('attachments');

        Schema::table('facts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evidence_file_id');
            $table->foreignUuid('evidence_id')->nullable()->after('unit')->constrained('attachments');
        });
    }

    public function down(): void
    {
        Schema::table('facts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('evidence_id');
            $table->foreignId('evidence_file_id')->nullable()->constrained('files')->nullOnDelete();
        });

        Schema::dropIfExists('attachments');
    }
};
