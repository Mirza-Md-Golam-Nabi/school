<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * বিষয় থেকে অব্যাহতি - একাডেমিক নিয়মে কোনো ছাত্র যে বিষয়ে পরীক্ষা দেবে না।
     * ওই বিষয় তার GPA, মোট নম্বর ও ফেলের হিসাব থেকে বাদ যায়।
     */
    public function up(): void
    {
        Schema::create('student_subject_exemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            // যে সেশনের জন্য অব্যাহতি
            $table->unsignedSmallInteger('session_year');
            // ক্লাসের বিষয় (পত্র থাকলে মূল বিষয় - দুই পত্রই বাদ যায়)
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            // null = পুরো বছরের সব পরীক্ষা; থাকলে শুধু এই পরীক্ষা
            $table->foreignId('exam_id')->nullable()->constrained('exams')->cascadeOnDelete();
            // কারণ / মন্তব্য
            $table->string('reason')->nullable();
            // কে সেট করেছেন (admin / class teacher)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['class_id', 'session_year', 'student_id'], 'sse_class_session_student_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_subject_exemptions');
    }
};
