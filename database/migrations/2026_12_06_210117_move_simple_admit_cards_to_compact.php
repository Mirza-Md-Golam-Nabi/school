<?php

use App\Jobs\GenerateAdmitCardPdfJob;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * পুরনো "Simple" admit card ডিজাইন তুলে দেওয়া হয়েছে - এখন শুধু compact (প্রতি পেজে ৩টা, রুটিন ছাড়া)
     * আর with_routine (নিচে পরীক্ষার রুটিনসহ)। Simple কার্ডগুলো compact-এ সরিয়ে আবার তৈরি করা হয়,
     * আর সেই exam-গুলোর combined PDF (bundle) পুরনো ধরা হয়, যাতে download-এর সময় নতুন করে তৈরি হয়।
     */
    public function up(): void
    {
        $connection = Schema::getConnection();

        $simpleCards = $connection->table('admit_cards')->where('design', 'simple');

        $simpleCardIds = (clone $simpleCards)->pluck('id');
        $affectedExamIds = (clone $simpleCards)->distinct()->pluck('exam_id');

        $simpleCards->update(['design' => 'compact', 'is_generated' => false]);

        $connection->table('admit_card_bundles')
            ->whereIn('exam_id', $affectedExamIds)
            ->update(['is_generated' => false]);

        Schema::table('admit_cards', function (Blueprint $table) {
            // ধরন: compact = প্রতি পেজে ৩টা, রুটিন ছাড়া; with_routine = নিচে পরীক্ষার রুটিনসহ
            $table->string('design')->default('compact')->change();
        });

        foreach ($simpleCardIds as $admitCardId) {
            GenerateAdmitCardPdfJob::dispatch($admitCardId);
        }
    }

    /**
     * Simple ডিজাইন আর নেই, তাই কার্ডগুলো compact-ই থাকে - শুধু কলামের default ফেরানো হয়।
     */
    public function down(): void
    {
        Schema::table('admit_cards', function (Blueprint $table) {
            $table->string('design')->default('simple')->change();
        });
    }
};
