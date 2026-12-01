<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('actors', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('code', 40);
            $table->string('type', 24);
            $table->jsonb('roles')->default('[]');
            $table->string('pseudonym', 64);
            $table->string('verification_status', 16)->default('unverified');
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
            $table->unique(['tenant_id', 'pseudonym']);
            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'type']);
        });

        Schema::create('actor_identities', function (Blueprint $table) {
            $table->uuid('actor_id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->text('legal_name');
            $table->text('phone')->nullable();
            $table->char('phone_hash', 64)->nullable();
            $table->text('documents')->nullable();
            $table->timestamps();

            $table->foreign('actor_id')->references('id')->on('actors')->cascadeOnDelete();
            $table->index(['tenant_id', 'phone_hash']);
        });

        Schema::create('sites', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('kind', 24);
            $table->timestamps();

            $table->unique(['tenant_id', 'code']);
        });

        Schema::table('actors', function (Blueprint $table) {
            $table->foreignUuid('site_id')->nullable()->constrained('sites')->nullOnDelete();
        });

        TenantIsolation::enable('actors');
        TenantIsolation::enable('actor_identities');
        TenantIsolation::enable('sites');
    }

    public function down(): void
    {
        Schema::dropIfExists('actor_identities');
        Schema::table('actors', fn (Blueprint $table) => $table->dropConstrainedForeignId('site_id'));
        Schema::dropIfExists('sites');
        Schema::dropIfExists('actors');
    }
};
