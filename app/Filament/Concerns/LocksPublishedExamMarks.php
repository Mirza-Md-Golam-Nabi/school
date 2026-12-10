<?php

namespace App\Filament\Concerns;

use App\Models\Exam;
use Filament\Notifications\Notification;

/**
 * Once an exam's result is published its marks are locked: the Enter Marks
 * page only shows them, and saving or uploading is refused on the server
 * too. To correct a mark the admin unpublishes the exam first.
 *
 * Expects the page's $examId.
 */
trait LocksPublishedExamMarks
{
    public function isMarksEntryLocked(): bool
    {
        return (bool) Exam::whereKey($this->examId)->value('is_published');
    }

    /**
     * Tells the user and gives true when the marks are locked, so the
     * caller stops before saving anything.
     */
    protected function refuseLockedMarksEntry(): bool
    {
        if (! $this->isMarksEntryLocked()) {
            return false;
        }

        Notification::make()
            ->danger()
            ->title('রেজাল্ট প্রকাশিত - মার্কস লক করা আছে')
            ->body('প্রকাশিত পরীক্ষার মার্কস বদলানো যায় না। কোনো মার্ক ঠিক করতে হলে এডমিন আগে পরীক্ষাটা অপ্রকাশিত (Published বন্ধ) করবেন।')
            ->send();

        return true;
    }
}
