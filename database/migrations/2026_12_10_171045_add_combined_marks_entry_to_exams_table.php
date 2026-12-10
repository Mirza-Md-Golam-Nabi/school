<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রেজাল্টের নিয়মে তৈরি পরীক্ষার (যেমন Half Yearly) সেটিং: এর রেজাল্টে যে
     * পরীক্ষাগুলো (যেমন Tutorial-1, Tutorial-2) যোগ হয়, তাদের মার্কসও এই
     * পরীক্ষার মার্কস এন্ট্রি পেজে ও Excel-এ পাশাপাশি দেওয়া যাবে কি না।
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // false = টিউটোরিয়ালের মার্কস নিজের পরীক্ষার পেজেই দিতে হয় (আগের মতো)
            // true = মূল পরীক্ষার পেজেই টিউটোরিয়ালের কলাম পাশাপাশি থাকে
            $table->boolean('combined_marks_entry')->default(false)->after('result_source_exam_ids');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('combined_marks_entry');
        });
    }
};
