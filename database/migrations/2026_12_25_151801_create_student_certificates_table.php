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
        Schema::create('student_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('student_profiles')->cascadeOnDelete();
            // type: studentship (প্রত্যয়নপত্র - এই প্রতিষ্ঠানে পড়ে বা পড়ত)
            $table->string('type', 32);
            $table->string('certificate_no')->unique(); // যেমন SC-2026-0001
            $table->string('verification_code', 16)->unique(); // QR ও হাতে টাইপ করে যাচাইয়ের কোড

            $table->date('issue_date'); // দেওয়ার তারিখ
            // কী কাজে লাগবে: scholarship (বৃত্তি), bank_account (ব্যাংক), passport (পাসপোর্ট), birth_registration (জন্ম নিবন্ধন), admission (ভর্তি), other (অন্যান্য - purpose_note-এ লেখা)
            $table->string('purpose', 32)->nullable();
            $table->string('purpose_note')->nullable();
            $table->boolean('is_current_student')->default(true); // দেওয়ার সময় শিক্ষার্থী এখানে পড়ত কি না

            // দেওয়ার সময়ের তথ্য - পরে প্রোফাইল বদলালেও যা ছাপা হয়েছিল তা-ই থাকে
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->unsignedInteger('roll_no')->nullable();
            $table->unsignedSmallInteger('session_year')->nullable();
            $table->unsignedSmallInteger('batch_session_year')->nullable();
            $table->string('student_name');
            $table->string('father_name')->nullable();
            $table->json('content'); // ছাপানো শিরোনাম ও লেখা, বাংলা (bn) ও ইংরেজি (en)

            // status: issued (দেওয়া হয়েছে), cancelled (বাতিল)
            $table->string('status')->default('issued');
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'type', 'status']);
            $table->index(['type', 'class_id', 'session_year']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_certificates');
    }
};
