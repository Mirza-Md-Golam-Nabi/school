<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * অ্যাডমিন প্যানেলের মেনু খোঁজায় (Ctrl + K) যে লেখায় কিছু পাওয়া যায়নি - একই লেখা
     * একবারই থাকে, কতবার খোঁজা হয়েছে (times) ও শেষ কে কখন খুঁজেছেন। এগুলো দেখে
     * নতুন keyword / সমার্থক শব্দ যোগ করা হয়।
     */
    public function up(): void
    {
        Schema::create('feature_search_misses', function (Blueprint $table) {
            $table->id();
            $table->string('query', 100)->unique();
            $table->unsignedInteger('times')->default(1);
            $table->foreignId('last_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_searched_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_search_misses');
    }
};
