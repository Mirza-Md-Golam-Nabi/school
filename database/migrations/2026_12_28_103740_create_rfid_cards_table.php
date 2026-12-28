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
        Schema::create('rfid_cards', function (Blueprint $table) {
            $table->id();
            $table->string('holder_type'); // StudentProfile / TeacherProfile / StaffProfile
            $table->unsignedBigInteger('holder_id');
            $table->string('card_number', 20)->nullable()->unique(); // সামনের শূন্য ছাড়া; null = নম্বর ইচ্ছা করে মুছে দেওয়া হয়েছে
            $table->timestamps();

            $table->unique(['holder_type', 'holder_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('rfid_cards');
    }
};
