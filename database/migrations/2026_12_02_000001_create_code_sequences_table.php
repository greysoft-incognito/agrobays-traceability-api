<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('code_sequences', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('prefix', 4);
            $table->unsignedBigInteger('last_value')->default(0);
            $table->timestamps();

            $table->primary(['tenant_id', 'prefix']);
        });

        TenantIsolation::enable('code_sequences');
    }

    public function down(): void
    {
        Schema::dropIfExists('code_sequences');
    }
};
