<?php

use App\Models\SmsVendorResponseCode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Codes that mean the provider account itself is unusable (wrong API key,
     * IP not whitelisted, no balance...). The central app sends this flag with
     * the code list; the already-copied BulkSMSBD codes get it here so alerts
     * work before the next sync.
     */
    public function up(): void
    {
        Schema::table('sms_vendor_response_codes', function (Blueprint $table) {
            $table->boolean('is_account_error')->default(false)->after('is_success'); // true = অ্যাকাউন্ট/সেটআপের সমস্যা, সব নাম্বারেই SMS আটকাবে - admin ও সেন্ট্রালকে জানানো হয়
        });

        SmsVendorResponseCode::query()
            ->where('driver', 'bulksmsbd')
            ->whereIn('code', ['1002', '1003', '1005', '1006', '1007', '1011', '1012', '1013', '1014', '1015', '1016', '1017', '1018', '1019', '1020', '1021', '1031', '1032'])
            ->update(['is_account_error' => true]);
    }

    public function down(): void
    {
        Schema::table('sms_vendor_response_codes', function (Blueprint $table) {
            $table->dropColumn('is_account_error');
        });
    }
};
