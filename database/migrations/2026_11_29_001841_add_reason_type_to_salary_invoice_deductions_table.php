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
        Schema::table('salary_invoice_deductions', function (Blueprint $table) {
            // কর্তনের কারণ: advance_recovery (অগ্রিম ফেরত), unpaid_leave (বিনা বেতনে ছুটি), unauthorized_absence (অননুমোদিত অনুপস্থিতি), fine (জরিমানা), damage (ক্ষতিপূরণ), other (অন্যান্য)
            $table->string('reason_type')->nullable()->after('amount');
            // কে কর্তন দিয়েছেন
            $table->foreignId('created_by')->nullable()->after('reason')->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('salary_invoice_deductions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('created_by');
            $table->dropColumn('reason_type');
        });
    }
};
