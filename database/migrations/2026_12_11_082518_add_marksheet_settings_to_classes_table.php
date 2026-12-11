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
            // এই ক্লাসের মার্কশিটের নিজস্ব সেটিং - কলামের নাম (English / বাংলা), কলাম লুকানো (show / hide) ও পৃষ্ঠার দিক (P = পোর্ট্রেট, L = ল্যান্ডস্কেপ); খালি = Institute Settings অনুযায়ী
            $table->json('marksheet_settings')->nullable()->after('batch_year');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn('marksheet_settings');
        });
    }
};
