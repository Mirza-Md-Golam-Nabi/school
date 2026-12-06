<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * প্রতিটা class + group-এ একজন student group-এর optional pool থেকে কয়টা
     * main optional subject নেবে (যেমন HSC Science ১টা, Business Studies ০টা,
     * Humanities ৩টা)। ডিফল্ট ১ - আগের আচরণ (একটা main optional) অপরিবর্তিত।
     */
    public function up(): void
    {
        Schema::table('class_groups', function (Blueprint $table) {
            $table->unsignedTinyInteger('main_optional_count')->default(1)->after('group_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('class_groups', function (Blueprint $table) {
            $table->dropColumn('main_optional_count');
        });
    }
};
