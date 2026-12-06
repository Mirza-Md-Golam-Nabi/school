<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * উপস্থিতি অংশে নিজের ধাপ টেবিলের বদলে School Settings-এর সাধারণ ধাপ
     * টেবিল ও পাস নম্বর ব্যবহার করার সুযোগ - সব নিয়মে একই টেবিল একবার লেখা।
     */
    public function up(): void
    {
        Schema::table('result_rule_components', function (Blueprint $table) {
            // true = School Settings-এর সাধারণ ধাপ ও পাস নম্বর, false = এই অংশের নিজের টেবিল
            $table->boolean('use_common_attendance_steps')->default(false)->after('attendance_slabs');
        });
    }

    public function down(): void
    {
        Schema::table('result_rule_components', function (Blueprint $table) {
            $table->dropColumn('use_common_attendance_steps');
        });
    }
};
