<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * প্রশংসাপত্রের (type = testimonial) নিজের তথ্য; অন্য ধরনে ফাঁকা থাকে।
     */
    public function up(): void
    {
        Schema::table('student_certificates', function (Blueprint $table) {
            $table->unsignedSmallInteger('passing_year')->nullable()->after('batch_session_year'); // পাসের সাল
            $table->string('exam_name')->nullable()->after('passing_year'); // স্কুলের মূল পরীক্ষার নাম
            $table->decimal('gpa', 4, 2)->nullable()->after('exam_name');
            // আচরণ: excellent (অত্যন্ত ভালো), good (ভালো), satisfactory (সন্তোষজনক)
            $table->string('conduct', 32)->nullable()->after('gpa');

            // বোর্ড পরীক্ষা: ssc (এসএসসি), ssc_vocational, dakhil (দাখিল), hsc (এইচএসসি), hsc_vocational, alim (আলিম)
            $table->string('board_exam', 32)->nullable()->after('conduct');
            $table->string('board', 32)->nullable()->after('board_exam'); // শিক্ষা বোর্ড, যেমন dhaka (ঢাকা)
            $table->string('board_roll', 32)->nullable()->after('board');
            $table->string('board_registration_no', 32)->nullable()->after('board_roll');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_certificates', function (Blueprint $table) {
            $table->dropColumn(['passing_year', 'exam_name', 'gpa', 'conduct', 'board_exam', 'board', 'board_roll', 'board_registration_no']);
        });
    }
};
