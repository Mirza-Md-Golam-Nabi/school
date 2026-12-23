<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * প্যাকেজের প্রতিটা ফি - sort_order হলো আংশিক টাকা দিলে কোন ফি আগে পরিশোধ হবে তার ক্রম।
     */
    public function up(): void
    {
        Schema::create('fee_package_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fee_package_id')->constrained('fee_packages')->cascadeOnDelete();
            $table->foreignId('fee_type_id')->constrained('fee_types')->cascadeOnDelete();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['fee_package_id', 'fee_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fee_package_items');
    }
};
