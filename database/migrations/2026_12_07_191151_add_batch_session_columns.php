<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SSC / HSC-এর ব্যাচ সেশন (ভর্তি সেশন) - promotion-এ কখনো বদলায় না।
     * session_year আগের মতোই শিক্ষাবর্ষ (কোন বছরের ক্লাস চলছে) থাকে।
     *
     * classes.batch_year: null = ব্যাচ সেশন নেই (Class 1-8, শুধু বছর দেখায়),
     * first = ১ম বছর (Class 9, Class 11), second = ২য় বছর (Class 10, Class 12)।
     *
     * পুরনো ডেটা ভরতে: php artisan students:fill-batch-session
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('batch_year', 10)->nullable()->after('promotion_roll_policy');
        });

        Schema::table('student_profiles', function (Blueprint $table) {
            $table->unsignedSmallInteger('batch_session_year')->nullable()->after('session_year');
        });

        Schema::table('transfer_certificates', function (Blueprint $table) {
            $table->unsignedSmallInteger('batch_session_year')->nullable()->after('session_year');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('transfer_certificates', function (Blueprint $table) {
            $table->dropColumn('batch_session_year');
        });

        Schema::table('student_profiles', function (Blueprint $table) {
            $table->dropColumn('batch_session_year');
        });

        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('batch_year');
        });
    }
};
