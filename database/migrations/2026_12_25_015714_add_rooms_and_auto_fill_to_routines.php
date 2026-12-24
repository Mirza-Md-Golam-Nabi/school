<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রুম ও Auto Fill:
     * - routine_sets.class_rooms: প্রতি ক্লাস / সেকশনের নিজের রুম, row key ("ক্লাস id-সেকশন id") অনুযায়ী -
     *   ঘরে আলাদা রুম (যেমন ল্যাব) না দিলে এটাই ধরা হয়, এবং এ দিয়েই রুমের সংঘর্ষ খোঁজা হয়।
     * - routine_entries.is_auto: Auto Fill-এ বসানো ঘর - "Clear Auto Fill" শুধু এগুলো মোছে; হাতে বদলালে চিহ্ন উঠে যায়।
     */
    public function up(): void
    {
        Schema::table('routine_sets', function (Blueprint $table) {
            $table->json('class_rooms')->nullable()->after('working_days');
        });

        Schema::table('routine_entries', function (Blueprint $table) {
            $table->boolean('is_auto')->default(false)->after('room');
        });
    }

    public function down(): void
    {
        Schema::table('routine_entries', function (Blueprint $table) {
            $table->dropColumn('is_auto');
        });

        Schema::table('routine_sets', function (Blueprint $table) {
            $table->dropColumn('class_rooms');
        });
    }
};
