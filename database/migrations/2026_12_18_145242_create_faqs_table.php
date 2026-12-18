<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * সাধারণ প্রশ্ন-উত্তর (FAQ) - সেন্ট্রাল অ্যাপ (NextFusion) থেকে আসে, স্কুলে শুধু দেখা যায়।
     */
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('central_id')->unique(); // সেন্ট্রাল অ্যাপে এই FAQ-র id
            $table->string('category'); // বিষয়, যেমন: মার্কস এন্ট্রি, উপস্থিতি
            $table->string('question');
            $table->text('answer'); // Markdown
            $table->string('audience'); // FaqAudience - admin: শুধু admin প্যানেলে, teacher: teacher প্যানেলেও
            $table->unsignedInteger('sort_order')->default(0); // ছোট সংখ্যা আগে
            $table->timestamps();

            $table->index(['audience', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
