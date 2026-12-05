<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * একজন student এখন একাধিক main_optional subject নিতে পারে (যেমন HSC
     * Humanities-এ ৩টা), তাই "প্রতি class-এ প্রতি role একটাই" index-এর বদলে
     * "প্রতি class-এ একই subject একবারই" index রাখা হচ্ছে। extra_optional একটাই
     * থাকার নিয়মটা এখন Action-এ রক্ষা করা হয়। নতুন index আগে তৈরি করা হয়, যাতে
     * student_id foreign key-এর index কখনো না হারায়।
     */
    public function up(): void
    {
        Schema::table('student_optional_subjects', function (Blueprint $table) {
            $table->unique(['student_id', 'class_id', 'subject_id'], 'unique_student_class_subject');
        });

        Schema::table('student_optional_subjects', function (Blueprint $table) {
            $table->dropUnique('unique_student_class_role');
        });
    }

    /**
     * Rollback-এ প্রতি role-এ একটার বেশি row থাকলে পুরনো index তৈরি হবে না,
     * তাই প্রথম main_optional ছাড়া বাকিগুলো মুছে ফেলা হয়।
     */
    public function down(): void
    {
        $keepIds = DB::table('student_optional_subjects')
            ->selectRaw('min(id) as id')
            ->groupBy('student_id', 'class_id', 'role')
            ->pluck('id');

        DB::table('student_optional_subjects')->whereNotIn('id', $keepIds)->delete();

        Schema::table('student_optional_subjects', function (Blueprint $table) {
            $table->unique(['student_id', 'class_id', 'role'], 'unique_student_class_role');
        });

        Schema::table('student_optional_subjects', function (Blueprint $table) {
            $table->dropUnique('unique_student_class_subject');
        });
    }
};
