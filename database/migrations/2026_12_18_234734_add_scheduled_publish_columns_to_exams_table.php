<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            // এই ক্লাসের পরীক্ষার নিজস্ব পাবলিশ সময় - থাকলে সাধারণ শিডিউলের বদলে এটা চলে
            $table->dateTime('scheduled_publish_at')->nullable()->after('is_published');
            // যে শিডিউল-সময়ের কাজ শেষ (পাবলিশ হয়েছে, আটকেছে বা পরে হাতে unpublish করা হয়েছে) - একই সময়ে আবার চলবে না
            $table->dateTime('scheduled_publish_handled_for')->nullable()->after('scheduled_publish_at');
            // যে শিডিউল-সময়ে মার্কস বাকি থাকায় রেজাল্ট আটকে গেছে
            $table->dateTime('scheduled_publish_blocked_for')->nullable()->after('scheduled_publish_handled_for');
        });
    }

    public function down(): void
    {
        Schema::table('exams', function (Blueprint $table) {
            $table->dropColumn(['scheduled_publish_at', 'scheduled_publish_handled_for', 'scheduled_publish_blocked_for']);
        });
    }
};
