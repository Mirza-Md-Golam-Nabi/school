<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // ফল প্রকাশের তারিখ - শিডিউলে পাবলিশ হলে শিডিউলের তারিখ, হাতে পাবলিশ হলে সেই দিন; admin বদলাতে পারেন। মার্কশিট, টেবুলেশন, রিপোর্টে ছাপা হয়
            $table->date('result_published_on')->nullable()->after('scheduled_publish_blocked_for');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn('result_published_on');
        });
    }
};
