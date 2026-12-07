<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রেজাল্টের উপস্থিতি অংশের হাতে লেখা মার্কস - একটা পরীক্ষায় একজন ছাত্রের।
     */
    public function up(): void
    {
        Schema::create('student_attendance_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_id')->constrained('exams')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('student_profiles')->cascadeOnDelete();
            // null = সব বিষয়ে একই মার্কস; থাকলে শুধু এই বিষয়ের (পেপার হলে মূল বিষয়ের, দুই পেপারে ভাগ হয়)
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->cascadeOnDelete();
            // হাতে লেখা মার্কস
            $table->decimal('marks', 6, 2);
            // কে লিখেছেন (শিক্ষক / admin)
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['exam_id', 'student_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_attendance_marks');
    }
};
