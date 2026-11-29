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
        Schema::create('transfer_certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('student_profiles')->cascadeOnDelete();
            $table->string('tc_no')->unique(); // TC নম্বর, যেমন TC-2026-0001
            $table->string('verification_code', 16)->unique(); // QR ও হাতে টাইপ করে যাচাইয়ের কোড

            $table->date('issue_date'); // TC দেওয়ার তারিখ
            $table->date('leaving_date'); // স্কুল ছাড়ার তারিখ
            // কারণ: guardian_transfer (অভিভাবকের বদলি), admission_elsewhere (অন্য প্রতিষ্ঠানে ভর্তি), address_change (ঠিকানা পরিবর্তন), other (অন্যান্য)
            $table->string('reason');
            $table->string('reason_note')->nullable();
            // আচরণ: excellent (অত্যন্ত ভালো), good (ভালো), satisfactory (সন্তোষজনক)
            $table->string('conduct');

            // দেওয়ার সময়ের তথ্য - পরে প্রোফাইল বদলালেও TC-তে যা ছাপা হয়েছিল তা-ই থাকে
            $table->foreignId('class_id')->nullable()->constrained('classes')->nullOnDelete();
            $table->foreignId('section_id')->nullable()->constrained('sections')->nullOnDelete();
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->unsignedInteger('roll_no')->nullable();
            $table->unsignedSmallInteger('session_year')->nullable();
            $table->string('last_exam')->nullable(); // শেষ প্রকাশিত পরীক্ষা
            $table->decimal('last_gpa', 4, 2)->nullable();
            $table->decimal('dues_amount', 10, 2)->default(0); // দেওয়ার সময় বকেয়া ফি; শূন্য হলে "সকল পাওনা পরিশোধিত"

            // status: issued (দেওয়া হয়েছে), cancelled (বাতিল)
            $table->string('status')->default('issued');
            $table->string('previous_student_status'); // বাতিল করলে শিক্ষার্থীকে এই অবস্থায় ফেরানো হয়
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transfer_certificates');
    }
};
