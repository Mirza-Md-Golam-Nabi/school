<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * "পাস করলে Merit, ফেল করলে ক্রমানুসারে পরের রোল" নিয়মের সেটিং - শুধু সেই নিয়মে কাজে লাগে:
     * promotion_roll_scope: class = পুরো ক্লাস, section = section অনুযায়ী, group = group অনুযায়ী;
     * promotion_passed_roll_editable: পাস করা ছাত্রের রোল বদলানো যাবে কি না;
     * promotion_booked_roll_action: block = বুক রোল আবার দিলে আটকাবে, warn = শুধু সতর্ক;
     * promotion_repeat_next_roll: Repeat করা ছাত্রও পরের ফাঁকা রোল পাবে কি না।
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->string('promotion_roll_scope', 10)->default('class')->after('promotion_roll_policy');
            $table->boolean('promotion_passed_roll_editable')->default(false)->after('promotion_roll_scope');
            $table->string('promotion_booked_roll_action', 10)->default('block')->after('promotion_passed_roll_editable');
            $table->boolean('promotion_repeat_next_roll')->default(true)->after('promotion_booked_roll_action');
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropColumn([
                'promotion_roll_scope',
                'promotion_passed_roll_editable',
                'promotion_booked_roll_action',
                'promotion_repeat_next_roll',
            ]);
        });
    }
};
