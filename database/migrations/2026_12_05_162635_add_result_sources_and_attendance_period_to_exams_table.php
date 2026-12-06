<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রেজাল্টের নিয়মে তৈরি পরীক্ষার (যেমন Half Yearly) নিজের পছন্দ: কোন কোন
     * পরীক্ষা (যেমন কোন Tutorial) এর রেজাল্টে গুনবে, আর কোন তারিখ থেকে কোন
     * তারিখ পর্যন্ত উপস্থিতি গোনা হবে।
     */
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // ফাঁকা = নিজে থেকে: এই পরীক্ষার শুরুর দিন বা তার আগের পরীক্ষাগুলো
            $table->json('result_source_exam_ids')->nullable()->after('result_rule_snapshot');
            // ফাঁকা = সেশনের শুরু থেকে
            $table->date('attendance_from')->nullable()->after('result_source_exam_ids');
            // ফাঁকা = পরীক্ষা শুরুর আগের দিন পর্যন্ত
            $table->date('attendance_to')->nullable()->after('attendance_from');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn(['result_source_exam_ids', 'attendance_from', 'attendance_to']);
        });
    }
};
