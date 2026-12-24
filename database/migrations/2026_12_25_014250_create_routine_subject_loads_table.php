<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * প্রতি ক্লাসে কোন বিষয়ের সপ্তাহে কয়টা পিরিয়ড লাগবে (যেমন গণিত ৬, বাংলা ৫) - রুটিনে
     * "গণিত: ৪/৬" দেখাতে। ক্লাসভিত্তিক, তাই প্রতি সেকশন ও প্রতি সেশনের রুটিনে একই সংখ্যা।
     */
    public function up(): void
    {
        Schema::create('routine_subject_loads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            $table->unsignedTinyInteger('periods_per_week');
            $table->timestamps();

            $table->unique(['class_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_subject_loads');
    }
};
