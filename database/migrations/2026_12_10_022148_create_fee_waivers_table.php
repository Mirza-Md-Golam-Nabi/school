<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * প্রতিটা মওকুফ আলাদা সারি - কে, কবে, কত, কেন। একটা invoice-এর সব সারির যোগফল
     * = সেই invoice-এর waiver_amount। Invoice edit করে মওকুফ কমালে ঋণাত্মক সারি হয়;
     * fee payment মুছলে তার মওকুফের সারিও মুছে যায়।
     */
    public function up(): void
    {
        Schema::create('fee_waivers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained('student_fee_invoices')->cascadeOnDelete();
            $table->foreignId('fee_payment_id')->nullable()->constrained('fee_payments')->cascadeOnDelete(); // counter-এ দেওয়া হলে সেই payment
            $table->decimal('amount', 15, 2); // কমালে ঋণাত্মক
            $table->enum('source', ['counter', 'invoice', 'old_discount']); // counter = fee নেওয়ার সময়, invoice = invoice edit, old_discount = পুরনো discount থেকে সরানো
            $table->text('reason')->nullable();
            $table->foreignId('given_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('given_at');
            $table->boolean('is_estimated')->default(false); // পুরনো ডেটা থেকে আনা - তারিখ/কে দিয়েছেন আনুমানিক
            $table->timestamps();

            $table->index(['given_at', 'given_by']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('fee_waivers');
    }
};
