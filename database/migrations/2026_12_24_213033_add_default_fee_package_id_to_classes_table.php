<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * নতুন ভর্তির সময় ফি ধাপে এই প্যাকেজ নিজে থেকে বাছাই হয় (যেমন "ভর্তি প্যাকেজ") -
     * খালি থাকলে কোনো প্যাকেজ বসে না।
     */
    public function up(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->foreignId('default_fee_package_id')->nullable()->after('class_teacher_can_edit_students')
                ->constrained('fee_packages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('classes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_fee_package_id');
        });
    }
};
