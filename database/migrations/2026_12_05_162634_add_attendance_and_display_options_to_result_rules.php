<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রেজাল্টের নিয়মে উপস্থিতি অংশ, অংশভিত্তিক গড়/সেরা পদ্ধতি, প্রতিটা অংশে
     * রাউন্ডিং, কোন কাগজে অংশের কলাম দেখাবে - আর একই ক্লাসে আলাদা আলাদা
     * পরীক্ষার (Half Yearly, Yearly, Test...) জন্য আলাদা নিয়ম।
     */
    public function up(): void
    {
        Schema::table('result_rules', function (Blueprint $table) {
            // true = প্রতিটা অংশের নম্বরেও রাউন্ড হবে, false = শুধু শেষের মোট নম্বরে
            $table->boolean('round_each_component')->default(false)->after('rounding');
            // মার্কশিটে প্রতিটা অংশের নম্বর আলাদা কলামে
            $table->boolean('show_on_marksheet')->default(true)->after('round_each_component');
            // Tabulation Sheet-এ প্রতিটা বিষয়ের নিচে অংশের নম্বর
            $table->boolean('show_on_tabulation_sheet')->default(false)->after('show_on_marksheet');
            // Result Report-এ অংশভিত্তিক ফেলের হিসাব
            $table->boolean('show_on_result_report')->default(false)->after('show_on_tabulation_sheet');
        });

        Schema::table('result_rule_components', function (Blueprint $table) {
            // exam = পরীক্ষা থেকে নম্বর, attendance = উপস্থিতি থেকে নম্বর
            $table->string('source')->default('exam')->after('result_rule_id');
            // উপস্থিতি অংশে পরীক্ষার ধরন থাকে না
            $table->unsignedBigInteger('exam_type_id')->nullable()->change();
            // all = সবগুলোর গড়, best_n = সেরা কয়েকটার গড়; ফাঁকা = Exam Type-এর নিয়ম
            $table->string('count_method')->nullable()->after('must_pass');
            $table->unsignedTinyInteger('best_n_count')->nullable()->after('count_method');
            // proportional = উপস্থিতির হার অনুপাতে, slab = ধাপ টেবিল অনুযায়ী
            $table->string('attendance_method')->nullable()->after('best_n_count');
            // ধাপ টেবিল: [{min_percent, marks}]
            $table->json('attendance_slabs')->nullable()->after('attendance_method');
            // দেরিতে উপস্থিত (Late) কে উপস্থিত ধরা হবে কি না
            $table->boolean('count_late_as_present')->default(true)->after('attendance_slabs');
            // ছুটি (Leave) কে উপস্থিত ধরা হবে কি না
            $table->boolean('count_leave_as_present')->default(false)->after('count_late_as_present');
            // উপস্থিতি অংশের পাস নম্বর (এই অংশের নম্বরের মধ্যে)
            $table->decimal('pass_marks', 8, 2)->nullable()->after('count_leave_as_present');
        });

        Schema::table('result_rule_classes', function (Blueprint $table) {
            // একটা ক্লাস এখন একাধিক নিয়মে থাকতে পারে (প্রতিটা পরীক্ষার জন্য একটা)
            $table->index('class_id');
            $table->dropUnique(['class_id']);
            $table->unique(['result_rule_id', 'class_id']);
        });
    }

    public function down(): void
    {
        Schema::table('result_rule_classes', function (Blueprint $table) {
            $table->dropUnique(['result_rule_id', 'class_id']);
            $table->unique('class_id');
            $table->dropIndex(['class_id']);
        });

        Schema::table('result_rule_components', function (Blueprint $table) {
            $table->dropColumn([
                'source',
                'count_method',
                'best_n_count',
                'attendance_method',
                'attendance_slabs',
                'count_late_as_present',
                'count_leave_as_present',
                'pass_marks',
            ]);
        });

        Schema::table('result_rules', function (Blueprint $table) {
            $table->dropColumn(['round_each_component', 'show_on_marksheet', 'show_on_tabulation_sheet', 'show_on_result_report']);
        });
    }
};
