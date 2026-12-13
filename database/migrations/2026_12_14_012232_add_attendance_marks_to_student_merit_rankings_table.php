<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Result rule-এর উপস্থিতি অংশ "শুধু সর্বমোট নম্বরে" হলে শিক্ষার্থীর পাওয়া
     * উপস্থিতি নম্বর ও তার সর্বোচ্চ নম্বর - total_marks-এ এটা আগেই যোগ করা থাকে।
     */
    public function up(): void
    {
        Schema::table('student_merit_rankings', function (Blueprint $table) {
            $table->decimal('attendance_marks', 8, 2)->nullable()->after('total_marks');
            $table->decimal('attendance_full_marks', 8, 2)->nullable()->after('attendance_marks');
        });
    }

    public function down(): void
    {
        Schema::table('student_merit_rankings', function (Blueprint $table) {
            $table->dropColumn(['attendance_marks', 'attendance_full_marks']);
        });
    }
};
