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
        Schema::create('batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 48);
            $table->string('kind', 16);
            $table->string('stage', 16);
            $table->foreignUuid('commodity_type_id')->nullable()->constrained('commodity_types');
            $table->foreignUuid('origin_id')->nullable()->constrained('origins');
            $table->string('grade', 32)->nullable();
            $table->string('custody_model', 24)->nullable();
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 16);
            $table->timestampTz('produced_at');
            $table->uuid('created_by_event_id');
            $table->string('dispatch_code', 48)->nullable();
            $table->timestampTz('dispatched_at')->nullable();
            $table->string('holder_ref', 64)->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampsTz();

            $table->foreign('created_by_event_id')->references('id')->on('events');
            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'kind', 'produced_at']);
            $table->index('origin_id');
            $table->index('created_by_event_id');
        });

        Schema::create('batch_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('parent_id')->constrained('batches');
            $table->foreignUuid('child_id')->constrained('batches');
            $table->string('kind', 16);
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 16);
            $table->uuid('event_id');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('event_id')->references('id')->on('events');
            $table->unique(['parent_id', 'child_id', 'event_id']);
            $table->index('child_id');
            $table->index('event_id');
        });

        Schema::create('batch_events', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('batch_id')->constrained('batches')->cascadeOnDelete();
            $table->uuid('event_id');
            $table->timestampTz('occurred_at');

            $table->foreign('event_id')->references('id')->on('events');
            $table->primary(['batch_id', 'event_id']);
            $table->index('event_id');
            $table->index(['batch_id', 'occurred_at']);
        });

        DB::statement("alter table batches add constraint batches_kind_check check (kind in ('harvest', 'lot', 'graded', 'crate'))");
        DB::statement('alter table batches add constraint batches_quantity_check check (quantity >= 0)');
        DB::statement("alter table batch_links add constraint batch_links_kind_check check (kind in ('merge', 'split', 'transform'))");
        DB::statement('alter table batch_links add constraint batch_links_quantity_check check (quantity >= 0)');
        DB::statement('alter table batch_links add constraint batch_links_not_self check (parent_id <> child_id)');

        TenantIsolation::enable('batches');
        TenantIsolation::enable('batch_links');
        TenantIsolation::enable('batch_events');
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_events');
        Schema::dropIfExists('batch_links');
        Schema::dropIfExists('batches');
    }
};
