<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DOCUMENT_TABLES = ['marksheets', 'admit_cards'];

    private const BUNDLE_TABLES = ['marksheet_bundles', 'admit_card_bundles'];

    /**
     * Run the migrations.
     *
     * Lets the pages tell a PDF that is being built right now from one that
     * failed or is merely outdated (is_generated is false for all three).
     */
    public function up(): void
    {
        foreach ([...self::DOCUMENT_TABLES, ...self::BUNDLE_TABLES] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                // queue-তে দেওয়ার সময় - তৈরি শেষ হলে null
                $table->timestamp('queued_at')->nullable();
                // job ব্যর্থ হলে সময় - পেজে "ব্যর্থ হয়েছে" দেখায়
                $table->timestamp('failed_at')->nullable();
            });
        }

        foreach (self::BUNDLE_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                // সব তৈরি শেষ হলে যাকে notification দিতে হবে - দেওয়ার পর null
                $table->foreignId('notify_user_id')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::BUNDLE_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('notify_user_id');
            });
        }

        foreach ([...self::DOCUMENT_TABLES, ...self::BUNDLE_TABLES] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn(['queued_at', 'failed_at']);
            });
        }
    }
};
