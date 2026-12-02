<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_invites', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8);
            $table->string('email')->nullable();
            $table->string('code', 64)->unique();
            $table->uuid('batch')->nullable()->index();
            $table->unsignedInteger('max_uses')->default(1);
            $table->unsignedInteger('uses')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->foreignUuid('workspace_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('access_level', 32)->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->index(['kind', 'created_at']);
        });

        DB::statement('CREATE INDEX signup_invites_email_index ON signup_invites (lower(email)) WHERE email IS NOT NULL');

        Schema::create('signup_invite_redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('signup_invite_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();

            $table->unique(['signup_invite_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_invite_redemptions');
        Schema::dropIfExists('signup_invites');
    }
};
