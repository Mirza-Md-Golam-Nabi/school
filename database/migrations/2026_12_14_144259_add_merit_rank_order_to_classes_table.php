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
        Schema::table('classes', function (Blueprint $table) {
            // মেরিট পজিশন সাজানোর ক্রম: gpa_first = আগে GPA, সমান হলে মোট নম্বর; total_marks_first = আগে মোট নম্বর, সমান হলে GPA; খালি = Institute Settings অনুযায়ী
            $table->string('merit_rank_order', 30)->nullable()->after('marksheet_settings');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('merit_rank_order');
        });
    }
};
