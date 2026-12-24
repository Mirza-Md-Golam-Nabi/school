<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Promote-এর আগে ছাত্রের ব্যাচ সেশন কী ছিল - ভুল promotion ফেরালে (Undo) এটাই
     * আবার বসে। পুরনো রো-তে খালি থাকে।
     */
    public function up(): void
    {
        Schema::table('student_class_history', function (Blueprint $table) {
            $table->unsignedSmallInteger('batch_session_year')->nullable()->after('session_year');
        });
    }

    public function down(): void
    {
        Schema::table('student_class_history', function (Blueprint $table) {
            $table->dropColumn('batch_session_year');
        });
    }
};
