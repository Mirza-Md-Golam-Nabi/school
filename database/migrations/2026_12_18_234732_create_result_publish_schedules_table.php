<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * রেজাল্ট পাবলিশের সাধারণ শিডিউল - একটা পরীক্ষার ধরন ও সেশনের সব ক্লাসের পরীক্ষা এই সময়ে নিজে থেকে পাবলিশ হয়।
     */
    public function up(): void
    {
        Schema::create('result_publish_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exam_type_id')->constrained('exam_types')->cascadeOnDelete();
            $table->unsignedSmallInteger('session_year'); // সেশনের শুরুর বছর, যেমন: 2026
            $table->dateTime('publish_at'); // এই সময়ে সব ক্লাসের রেজাল্ট পাবলিশ হবে
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['exam_type_id', 'session_year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('result_publish_schedules');
    }
};
