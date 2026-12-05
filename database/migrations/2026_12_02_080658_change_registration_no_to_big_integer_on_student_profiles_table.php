<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * বোর্ডের registration নম্বর ১০ ডিজিটের (যেমন 2413142414) - mediumint (সর্বোচ্চ 16,777,215) এ ধরে না।
     */
    public function up(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->unsignedBigInteger('registration_no')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->unsignedMediumInteger('registration_no')->nullable()->change();
        });
    }
};
