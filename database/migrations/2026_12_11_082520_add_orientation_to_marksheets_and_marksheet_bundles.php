<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('marksheets', function (Blueprint $table) {
            // যে দিকে PDF তৈরি হয়েছে - P = পোর্ট্রেট (খাড়া), L = ল্যান্ডস্কেপ (আড়াআড়ি); Regenerate একই দিক রাখে, খালি = সেটিং অনুযায়ী
            $table->char('orientation', 1)->nullable()->after('file_path');
        });

        Schema::table('marksheet_bundles', function (Blueprint $table) {
            // যে দিকে combined PDF তৈরি হয়েছে - P = পোর্ট্রেট (খাড়া), L = ল্যান্ডস্কেপ (আড়াআড়ি)
            $table->char('orientation', 1)->default('P')->after('subject_language');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('marksheets', function (Blueprint $table) {
            $table->dropColumn('orientation');
        });

        Schema::table('marksheet_bundles', function (Blueprint $table) {
            $table->dropColumn('orientation');
        });
    }
};
