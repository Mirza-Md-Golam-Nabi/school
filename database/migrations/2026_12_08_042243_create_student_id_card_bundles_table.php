<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * A single row: the ready-made PDF holding every active student's ID card
     * across all classes, built by a queue job when the admin asks for it so
     * a large school's cards never time out a web request.
     */
    public function up(): void
    {
        Schema::create('student_id_card_bundles', function (Blueprint $table) {
            $table->id();
            $table->string('file_path')->nullable();
            // ফাইল তৈরির সময় কয়টা কার্ড ছিল - পরে active student কম/বেশি হলে ফাইলটা পুরনো ধরা হবে
            $table->unsignedInteger('card_count')->default(0);
            // false = তৈরি হচ্ছে, true = তৈরি শেষ (ফাইল থাকুক বা না থাকুক)
            $table->boolean('is_generated')->default(false);
            // প্রতিবার নতুন generate-এ নতুন token - পুরনো job যেন নতুন ফাইল overwrite না করে
            $table->uuid('generation_token')->nullable();
            // কে তৈরি করতে বলেছেন - শেষ হলে তাকেই notification যায়
            $table->foreignId('requested_by_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('file_generated_at')->nullable();
            // job ব্যর্থ হলে সময় - পেজে "ব্যর্থ হয়েছে" দেখায়
            $table->timestamp('failed_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_id_card_bundles');
    }
};
