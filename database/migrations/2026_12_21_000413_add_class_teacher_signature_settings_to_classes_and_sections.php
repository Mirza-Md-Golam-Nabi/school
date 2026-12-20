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
        Schema::table('sections', function (Blueprint $table) {
            // এই সেকশনের ক্লাস টিচার; খালি থাকলে ক্লাসের ক্লাস টিচার
            $table->foreignId('class_teacher_id')
                ->nullable()
                ->after('name')
                ->constrained('teacher_profiles')
                ->nullOnDelete();
            // সেকশন অনুযায়ী সিগনেচার হলে এই সেকশনের টিচারেরটা বসবে কিনা: মার্কশিটে / Tabulation Sheet ও Exam Report-এ
            $table->boolean('signs_marksheets')->default(true)->after('class_teacher_id');
            $table->boolean('signs_exam_sheets')->default(true)->after('signs_marksheets');
        });

        Schema::table('classes', function (Blueprint $table) {
            // class_teacher = একজন ক্লাস টিচার, by_section = সেকশন অনুযায়ী
            $table->string('marksheet_teacher_signature')->default('class_teacher')->after('class_teacher_id');
            $table->string('exam_sheet_teacher_signature')->default('class_teacher')->after('marksheet_teacher_signature');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn(['marksheet_teacher_signature', 'exam_sheet_teacher_signature']);
        });

        Schema::table('sections', function (Blueprint $table) {
            $table->dropConstrainedForeignId('class_teacher_id');
            $table->dropColumn(['signs_marksheets', 'signs_exam_sheets']);
        });
    }
};
