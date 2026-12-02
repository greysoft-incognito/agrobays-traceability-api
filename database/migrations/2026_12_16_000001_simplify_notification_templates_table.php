<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('notification_templates')->delete();

        Schema::table('notification_templates', function (Blueprint $table) {
            $table->dropIndex(['key']);
            $table->dropColumn(['label', 'description', 'plain', 'html', 'footnote', 'copyright', 'args', 'lines', 'allowed', 'active']);
        });

        Schema::table('notification_templates', function (Blueprint $table) {
            $table->unique('key');
            $table->text('body')->nullable()->after('subject');
            $table->foreignId('updated_by')->nullable()->after('sms')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notification_templates', function (Blueprint $table) {
            $table->dropConstrainedForeignId('updated_by');
            $table->dropUnique(['key']);
            $table->dropColumn('body');
        });

        Schema::table('notification_templates', function (Blueprint $table) {
            $table->index('key');
            $table->string('label')->nullable();
            $table->string('description')->nullable();
            $table->text('plain')->nullable();
            $table->text('html')->nullable();
            $table->text('footnote')->nullable();
            $table->text('copyright')->nullable();
            $table->json('args')->nullable();
            $table->json('lines')->nullable();
            $table->json('allowed')->nullable();
            $table->boolean('active')->default(true);
        });
    }
};
