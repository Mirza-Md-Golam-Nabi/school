<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * উপস্থিতি অংশের মার্কস কোথা থেকে আসবে - উপস্থিতির দিন থেকে হিসাব, নাকি হাতে লেখা।
     */
    public function up(): void
    {
        Schema::table('result_rule_components', function (Blueprint $table) {
            // calculated = উপস্থিতির দিন থেকে হিসাব, manual_all = হাতে লেখা (সব বিষয়ে একই),
            // manual_per_subject = হাতে লেখা (প্রতিটা বিষয়ে আলাদা)
            $table->string('attendance_input')->default('calculated')->after('attendance_method');
        });
    }

    public function down(): void
    {
        Schema::table('result_rule_components', function (Blueprint $table) {
            $table->dropColumn('attendance_input');
        });
    }
};
