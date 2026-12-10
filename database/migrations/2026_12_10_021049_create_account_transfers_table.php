<?php

use App\Models\AccountTransaction;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * এক account থেকে অন্য account-এ টাকা সরানো (যেমন Cash থেকে Bank-এ জমা)।
     * Ledger-এ দুটো এন্ট্রি হয় - from account-এ expense, to account-এ income -
     * দুটোরই source_type = transfer; আয়-ব্যয়ের হিসাবে গোনা হয় না।
     */
    public function up(): void
    {
        Schema::create('account_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('from_account_id')->constrained('school_accounts'); // যে account থেকে টাকা যাবে
            $table->foreignId('to_account_id')->constrained('school_accounts'); // যে account-এ টাকা আসবে
            $table->decimal('amount', 15, 2);
            $table->date('transfer_date');
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('account_transactions', function (Blueprint $table) {
            // fee_payment = fee আদায়, salary = বেতন, other = fund transaction, opening_balance = account খোলার সময়ের balance, transfer = account থেকে account-এ
            $table->enum('source_type', ['fee_payment', 'salary', 'other', 'opening_balance', 'transfer'])->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        AccountTransaction::query()->where('source_type', 'transfer')->delete();

        Schema::table('account_transactions', function (Blueprint $table) {
            $table->enum('source_type', ['fee_payment', 'salary', 'other', 'opening_balance'])->change();
        });

        Schema::dropIfExists('account_transfers');
    }
};
