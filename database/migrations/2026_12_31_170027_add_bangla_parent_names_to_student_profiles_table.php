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
        Schema::table('student_profiles', function (Blueprint $table) {
            // বাবা-মায়ের বাংলা নাম - আগের father_name / mother_name এখন ইংরেজি নাম
            $table->string('father_name_bn')->nullable()->after('nationality');
            $table->string('mother_name_bn')->nullable()->after('father_photo');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('student_profiles', function (Blueprint $table) {
            $table->dropColumn(['father_name_bn', 'mother_name_bn']);
        });
    }
};
