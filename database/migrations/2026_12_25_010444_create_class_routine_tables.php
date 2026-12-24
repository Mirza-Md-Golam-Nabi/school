<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * ক্লাস রুটিন: রুটিন সেট (যেমন "প্রাইমারি রুটিন ২০২৭"), তার ক্লাস, পিরিয়ডের সময় ও
     * প্রতিটি ঘরের বিষয়-শিক্ষক।
     */
    public function up(): void
    {
        Schema::create('routine_sets', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->smallInteger('session_year')->unsigned();
            // কার্যদিবস - WeekDay enum-এর মান (saturday, sunday ...) এর তালিকা
            $table->json('working_days');
            // একজন শিক্ষক দিনে (সব চালু রুটিন মিলিয়ে) এর বেশি পিরিয়ড পেলে হলুদ সতর্কতা; null = সীমা নেই
            $table->unsignedTinyInteger('max_teacher_periods_per_day')->nullable()->default(6);
            // চালু রুটিন - শুধু চালু রুটিনগুলোর মধ্যে শিক্ষকের সময়-সংঘর্ষ খোঁজা হয়
            $table->boolean('is_active')->default(true);
            // প্রকাশিত হলে শিক্ষক/ছাত্র রুটিন দেখতে পায়; সংঘর্ষ থাকলে প্রকাশ করা যায় না
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });

        Schema::create('routine_set_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_set_id')->constrained('routine_sets')->cascadeOnDelete();
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['routine_set_id', 'class_id']);
        });

        Schema::create('routine_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_set_id')->constrained('routine_sets')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('name');
            $table->time('start_time');
            $table->time('end_time');
            // টিফিন / বিরতি - এই ঘরে কোনো বিষয় বসে না
            $table->boolean('is_break')->default(false);
            $table->timestamps();
        });

        Schema::create('routine_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('routine_set_id')->constrained('routine_sets')->cascadeOnDelete();
            $table->foreignId('routine_period_id')->constrained('routine_periods')->cascadeOnDelete();
            // WeekDay enum-এর মান: saturday, sunday, monday ...
            $table->string('day', 10);
            $table->foreignId('class_id')->constrained('classes')->cascadeOnDelete();
            // null = যে ক্লাসে সেকশন নেই
            $table->foreignId('section_id')->nullable()->constrained('sections')->cascadeOnDelete();
            // null = পুরো ক্লাস; মান থাকলে শুধু সেই গ্রুপের (বিজ্ঞান/ব্যবসায়) জন্য - একই ঘরে একাধিক গ্রুপ থাকতে পারে
            $table->foreignId('group_id')->nullable()->constrained('groups')->nullOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('teacher_profiles')->nullOnDelete();
            $table->string('room', 50)->nullable();
            $table->timestamps();

            $table->index(['routine_set_id', 'day']);
            $table->index(['teacher_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routine_entries');
        Schema::dropIfExists('routine_periods');
        Schema::dropIfExists('routine_set_classes');
        Schema::dropIfExists('routine_sets');
    }
};
