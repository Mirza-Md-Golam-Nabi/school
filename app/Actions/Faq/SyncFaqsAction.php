<?php

namespace App\Actions\Faq;

use App\Models\Faq;
use Illuminate\Support\Facades\DB;

class SyncFaqsAction
{
    /**
     * Makes this school's FAQ an exact copy of the central app's (NextFusion)
     * list: listed FAQs are added or updated, any other FAQ is removed. No
     * one inside the school's panels writes FAQs.
     *
     * @param  list<array{id: int, category: string, question: string, answer: string, audience: string, sort_order: int}>  $faqs
     * @return int how many FAQs the school now has
     */
    public function handle(array $faqs): int
    {
        return DB::transaction(function () use ($faqs): int {
            $keptIds = [];

            foreach ($faqs as $faq) {
                $keptIds[] = Faq::updateOrCreate(
                    ['central_id' => $faq['id']],
                    [
                        'category' => $faq['category'],
                        'question' => $faq['question'],
                        'answer' => $faq['answer'],
                        'audience' => $faq['audience'],
                        'sort_order' => $faq['sort_order'],
                    ],
                )->id;
            }

            Faq::query()->whereNotIn('id', $keptIds)->delete();

            return count($keptIds);
        });
    }
}
