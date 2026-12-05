<?php

use App\Actions\MoveOptionalPapersToMainSubjectAction;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    /**
     * সিলেবাসে Main/4th subject হিসেবে থাকা পত্র (Biology 1st Paper) মূল বিষয়ে
     * (Biology) বদলায়, student-দের পত্রের পছন্দও। এখন থেকে পত্রকে Main/4th
     * হিসেবে যোগ করা যায় না, শুধু মূল বিষয়।
     */
    public function up(): void
    {
        app(MoveOptionalPapersToMainSubjectAction::class)->handle();
    }

    /**
     * মূল বিষয়ে নেওয়া সারিগুলো আবার কোন পত্র ছিল তা জানা যায় না, তাই ফেরানো হয় না।
     */
    public function down(): void
    {
        //
    }
};
