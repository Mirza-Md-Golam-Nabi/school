<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রেজাল্ট কত নম্বরের মধ্যে হবে - সব বিষয় একই পূর্ণমানে, নাকি প্রতিটা বিষয় তার নিজের পূর্ণমানে।
     */
    public function up(): void
    {
        Schema::table('result_rules', function (Blueprint $table) {
            // fixed = সব বিষয় নিয়মের full_marks-এ রূপান্তর, subject = প্রতিটা বিষয় পরীক্ষায় তার নিজের Total Marks-এ
            $table->string('full_marks_mode')->default('fixed')->after('full_marks');
        });
    }

    public function down(): void
    {
        Schema::table('result_rules', function (Blueprint $table) {
            $table->dropColumn('full_marks_mode');
        });
    }
};
