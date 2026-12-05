<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ক্লাসের ডিফল্ট Subject Config - প্রতিটা পরীক্ষার ধরনে (Class Test, Half Yearly, Yearly)
     * কোন বিষয়ে কত নম্বর, কত পাশ। পরীক্ষা তৈরির সময় এখান থেকে exam_subject_configs-এ কপি হয়;
     * পরে এখানে বদলালে আগের পরীক্ষা বদলায় না ("Apply Class Default" চাপলে বদলায়)।
     */
    public function up(): void
    {
        Schema::create('exam_subject_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->foreignId('exam_type_id')->constrained('exam_types')->cascadeOnDelete();
            $table->foreignId('subject_id')->constrained('subjects')->cascadeOnDelete();
            // পরীক্ষার কাগজে বিষয়ের নাম (ফাঁকা = বিষয়ের আসল নাম)
            $table->string('subject_name')->nullable();
            $table->string('subject_name_bn')->nullable();
            // ফাঁকা = ওই অংশের পরীক্ষা হয় না
            $table->unsignedSmallInteger('mcq_total')->nullable();
            $table->unsignedSmallInteger('mcq_pass_mark')->nullable();
            $table->unsignedSmallInteger('written_total')->nullable();
            $table->unsignedSmallInteger('written_pass_mark')->nullable();
            $table->unsignedSmallInteger('practical_total')->nullable();
            $table->unsignedSmallInteger('practical_pass_mark')->nullable();
            $table->unsignedSmallInteger('total_marks');
            $table->unsignedSmallInteger('pass_mark');
            // true = ওই অংশে আলাদা পাশ করতে হবে
            $table->boolean('check_mcq_pass')->default(false);
            $table->boolean('check_written_pass')->default(false);
            $table->boolean('check_practical_pass')->default(false);
            // true = এই পরীক্ষার নম্বর Result Rule-এর মূল পরীক্ষার রেজাল্টে যোগ হবে
            $table->boolean('contributes_to_target')->default(true);
            $table->timestamps();

            // একটা ক্লাসের একটা পরীক্ষার ধরনে একটা বিষয় একবারই
            $table->unique(['class_id', 'exam_type_id', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('exam_subject_templates');
    }
};
