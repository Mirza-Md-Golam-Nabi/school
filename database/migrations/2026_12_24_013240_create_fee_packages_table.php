<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * একসাথে কয়েকটা ফি নেওয়ার প্যাকেজ (যেমন ভর্তি প্যাকেজ) - শুধু নাম; কোন কোন
     * fee type আছে তা fee_package_items-এ, টাকার অঙ্ক আসে ক্লাসের fee structure থেকে।
     */
    public function up(): void
    {
        Schema::create('fee_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_packages');
    }
};
