<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * উপস্থিতি অংশের নম্বর কোথায় যোগ হবে - প্রতিটা বিষয়ের ভাগ হিসেবে, নাকি
     * শুধু শিক্ষার্থীর সর্বমোট নম্বরে একবার (তখন share নয়, সর্বোচ্চ নম্বর)।
     */
    public function up(): void
    {
        Schema::table('result_rule_components', function (Blueprint $table) {
            // each_subject = প্রতিটা বিষয়ের নম্বরের ভাগ (share %), grand_total = শুধু সর্বমোট নম্বরে
            $table->string('attendance_placement')->default('each_subject')->after('attendance_input');
            // grand_total হলে উপস্থিতির সর্বোচ্চ নম্বর (যেমন 15)
            $table->decimal('max_marks', 8, 2)->nullable()->after('attendance_placement');
        });
    }

    public function down(): void
    {
        Schema::table('result_rule_components', function (Blueprint $table) {
            $table->dropColumn(['attendance_placement', 'max_marks']);
        });
    }
};
