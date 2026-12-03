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
        Schema::table('fee_payments', function (Blueprint $table) {
            // এই পেমেন্ট (batch) নেওয়ার ঠিক আগে শিক্ষার্থীর মোট বকেয়া - রসিদে Total Due হিসেবে ছাপা হয়
            $table->decimal('total_due_before', 10, 2)->nullable()->after('amount_paid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fee_payments', function (Blueprint $table) {
            $table->dropColumn('total_due_before');
        });
    }
};
