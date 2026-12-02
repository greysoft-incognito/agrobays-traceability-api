<?php

use App\Core\Tenancy\Database\TenantIsolation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('device_months', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('device_id', 128);
            $table->date('month');
            $table->timestampTz('first_seen_at');
            $table->timestampTz('last_seen_at');

            $table->unique(['tenant_id', 'month', 'device_id']);
        });

        TenantIsolation::enable('device_months');

        Schema::create('usage_statements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->date('month');
            $table->unsignedInteger('active_devices');
            $table->decimal('rate', 12, 2)->nullable();
            $table->string('currency', 3)->nullable();
            $table->decimal('amount', 14, 2)->nullable();
            $table->timestampTz('closed_at');

            $table->unique(['tenant_id', 'month']);
        });

        TenantIsolation::enable('usage_statements');

        $defaults = ['max' => null, 'col' => 6, 'autogrow' => false, 'secret' => false, 'group' => 'billing', 'choices' => json_encode([]), 'created_at' => now(), 'updated_at' => now()];

        DB::table('configurations')->insertOrIgnore([
            [
                ...$defaults,
                'key' => 'billing_device_rate',
                'title' => 'Price per active device',
                'type' => 'number',
                'value' => null,
                'hint' => 'Charged for each field device that synced at least once in a month. Leave empty to only count devices.',
            ],
            [
                ...$defaults,
                'key' => 'billing_currency',
                'title' => 'Billing currency',
                'type' => 'string',
                'value' => 'NGN',
                'hint' => 'Three-letter currency code for monthly statements.',
            ],
        ]);

        Cache::forget('laravel-dbconfig.configurations::build');
    }

    public function down(): void
    {
        DB::table('configurations')->whereIn('key', ['billing_device_rate', 'billing_currency'])->delete();
        Schema::dropIfExists('usage_statements');
        Schema::dropIfExists('device_months');
    }
};
