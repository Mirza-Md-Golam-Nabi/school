<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * মেনু খোঁজা এখন শিক্ষক প্যানেলেও আছে - কোন প্যানেলে খোঁজা হয়েছিল (admin = অ্যাডমিন,
     * teacher = শিক্ষক)। একই লেখা প্রতিটা প্যানেলে আলাদা সারি।
     */
    public function up(): void
    {
        Schema::table('feature_search_misses', function (Blueprint $table) {
            $table->string('panel', 20)->default('admin')->after('id');
            $table->dropUnique(['query']);
            $table->unique(['panel', 'query']);
        });
    }

    public function down(): void
    {
        Schema::table('feature_search_misses', function (Blueprint $table) {
            $table->dropUnique(['panel', 'query']);
            $table->unique(['query']);
            $table->dropColumn('panel');
        });
    }
};
