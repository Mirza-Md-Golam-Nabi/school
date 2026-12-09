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
            // টাকা নেওয়ার সময় এই রসিদে এই invoice-এ যতটুকু মওকুফ (Discount) দেওয়া হয়েছে -
            // invoice-এর waiver_amount-এ যোগ হয়, payment মুছলে ফেরত যায়
            $table->decimal('waiver_amount', 10, 2)->default(0)->after('amount_paid');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('fee_payments', function (Blueprint $table) {
            $table->dropColumn('waiver_amount');
        });
    }
};
