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
        Schema::table('classes', function (Blueprint $table) {
            // ক্লাস টিচার Teacher প্যানেল থেকে এই ক্লাসে নতুন student তৈরি করতে পারবেন কি না - ডিফল্ট চালু
            $table->boolean('class_teacher_can_create_students')->default(true)->after('class_teacher_id');
            // ক্লাস টিচার এই ক্লাসের student-এর তথ্য (status সহ) এডিট করতে পারবেন কি না - ডিফল্ট চালু
            $table->boolean('class_teacher_can_edit_students')->default(true)->after('class_teacher_can_create_students');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn(['class_teacher_can_create_students', 'class_teacher_can_edit_students']);
        });
    }
};
