<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * বদলি শিক্ষক: কোনো তারিখে রুটিনের একটি ঘরের শিক্ষক না থাকলে (ছুটি / অনুপস্থিত)
     * সেই পিরিয়ড কে নেবেন। এক তারিখে এক ঘরের একজনই বদলি।
     */
    public function up(): void
    {
        Schema::create('routine_substitutions', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->foreignId('routine_entry_id')->constrained('routine_entries')->cascadeOnDelete();
            // যিনি অনুপস্থিত - বদলি দেওয়ার সময় ঘরের শিক্ষক
            $table->foreignId('absent_teacher_id')->nullable()->constrained('teacher_profiles')->nullOnDelete();
            $table->foreignId('substitute_teacher_id')->constrained('teacher_profiles')->cascadeOnDelete();
            $table->string('note')->nullable();
            $table->foreignId('assigned_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['date', 'routine_entry_id']);
            $table->index(['date', 'substitute_teacher_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_substitutions');
    }
};
