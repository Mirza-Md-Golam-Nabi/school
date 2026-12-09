<?php

use App\Models\AccountTransaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Account-এর opening balance এখন ledger-এ নিজস্ব এন্ট্রি হিসেবে থাকে,
     * যাতে ledger-এর যোগফল সবসময় account-এর balance-এর সমান হয়।
     */
    public function up(): void
    {
        Schema::table('account_transactions', function (Blueprint $table) {
            // fee_payment = fee আদায়, salary = বেতন, other = fund transaction, opening_balance = account খোলার সময়ের balance
            $table->enum('source_type', ['fee_payment', 'salary', 'other', 'opening_balance'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        AccountTransaction::query()->where('source_type', 'opening_balance')->delete();

        Schema::table('account_transactions', function (Blueprint $table) {
            $table->enum('source_type', ['fee_payment', 'salary', 'other'])->change();
        });
    }
};
