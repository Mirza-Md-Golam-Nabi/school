<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exam_notification_batches', function (Blueprint $table) {
            // all = সবাইকে, selected = নির্দিষ্ট ছাত্র, sms_not_received = যারা আগে SMS পায়নি
            $table->string('audience')->default('all')->after('kind');
        });

        // প্রতিবার পাঠানোর সময় কোন ছাত্র কোন বিষয়ের মার্ক / রেজাল্ট পেল - এই ফিচারের পর থেকে রাখা হয়
        Schema::create('exam_notification_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_notification_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('exam_id')->constrained()->cascadeOnDelete();
            // subject_marks = বিষয়ভিত্তিক মার্ক, result = সম্পূর্ণ রেজাল্ট
            $table->string('kind');
            $table->foreignId('student_id')->constrained('student_profiles')->cascadeOnDelete();
            // বিষয়ের মার্ক হলে কোন subject (রেজাল্ট হলে null)
            $table->foreignId('subject_id')->nullable()->constrained()->cascadeOnDelete();
            // যে SMS-এ এটা গেছে; SMS না গেলে (শুধু push, নম্বর নেই, ব্যালেন্স কম) null
            $table->foreignId('sms_log_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['exam_id', 'kind', 'student_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_notification_recipients');

        Schema::table('exam_notification_batches', function (Blueprint $table) {
            $table->dropColumn('audience');
        });
    }
};
