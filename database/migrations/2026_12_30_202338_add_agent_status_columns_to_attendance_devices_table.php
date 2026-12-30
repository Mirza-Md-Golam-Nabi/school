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
        Schema::table('attendance_devices', function (Blueprint $table) {
            // ল্যাপটপের sync program সর্বশেষ কখন heartbeat পাঠিয়েছে (program চালু আছে কিনা)
            $table->timestamp('agent_seen_at')->nullable()->after('log_cleared_at');
            // sync program-এর ভার্সন, যেমন 1.1.0
            $table->string('agent_version', 20)->nullable()->after('agent_seen_at');
            // শেষ heartbeat-এ program ডিভাইসে সংযোগ পেয়েছিল কিনা; null = এখনো জানা নেই
            $table->boolean('device_reachable')->nullable()->after('agent_version');
            // ডিভাইসে সংযোগ না পেলে program যে কারণ জানিয়েছে
            $table->string('device_error')->nullable()->after('device_reachable');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendance_devices', function (Blueprint $table) {
            $table->dropColumn(['agent_seen_at', 'agent_version', 'device_reachable', 'device_error']);
        });
    }
};
