<?php

namespace App\Actions;

use App\Filament\Resources\AdmitCards\AdmitCardResource;
use App\Filament\Resources\Marksheets\MarksheetResource;
use App\Filament\Teacher\Resources\Exams\ExamResource as TeacherExamResource;
use App\Models\AdmitCard;
use App\Models\AdmitCardBundle;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Collection;

class NotifyPdfGenerationFinishedAction
{
    /**
     * Called after each marksheet / admit card PDF job: once nothing the user
     * asked for is still being built, tell them - one notification, even when
     * they generated every class at once.
     *
     * @param  class-string<MarksheetBundle|AdmitCardBundle>  $bundleClass
     */
    public function handle(string $bundleClass, int $examId): void
    {
        $userId = $bundleClass::query()
            ->where('exam_id', $examId)
            ->whereNotNull('notify_user_id')
            ->value('notify_user_id');

        if ($userId === null) {
            return;
        }

        $documentClass = $bundleClass === MarksheetBundle::class ? Marksheet::class : AdmitCard::class;

        $bundles = $bundleClass::query()->where('notify_user_id', $userId)->get(['id', 'exam_id']);
        $examIds = $bundles->pluck('exam_id')->unique()->values();

        if ($bundleClass::query()->whereIn('exam_id', $examIds)->generating()->exists()
            || $documentClass::query()->whereIn('exam_id', $examIds)->generating()->exists()) {
            return;
        }

        // দুই worker একসাথে শেষ করলেও notification যেন একটাই যায়
        $claimed = $bundleClass::query()
            ->whereKey($bundles->modelKeys())
            ->where('notify_user_id', $userId)
            ->update(['notify_user_id' => null]);

        $user = User::find($userId);

        if ($claimed === 0 || ! $user) {
            return;
        }

        $generatedCount = $documentClass::query()->whereIn('exam_id', $examIds)->where('is_generated', true)->count();
        $failedCount = $documentClass::query()->whereIn('exam_id', $examIds)->generationFailed()->count();

        if ($generatedCount + $failedCount === 0) {
            return;
        }

        $this->send($user, $documentClass, $examIds, $generatedCount, $failedCount);
    }

    /**
     * @param  class-string<Marksheet|AdmitCard>  $documentClass
     * @param  Collection<int, int>  $examIds
     */
    private function send(User $user, string $documentClass, Collection $examIds, int $generatedCount, int $failedCount): void
    {
        $documentName = $documentClass === Marksheet::class ? 'মার্কশিট' : 'Admit Card';
        $exam = $examIds->count() === 1 ? Exam::with(['examType', 'class'])->find($examIds->first()) : null;
        $subject = $exam ? $exam->displayLabel() : "{$examIds->count()}টি ক্লাসের পরীক্ষা";

        $notification = Notification::make()
            ->title($failedCount > 0 ? "কিছু {$documentName} তৈরি করা যায়নি" : "{$documentName} তৈরি হয়েছে")
            ->body($failedCount > 0
                ? "{$subject}: {$generatedCount}টি তৈরি আছে, {$failedCount}টি তৈরি করা যায়নি। আবার চেষ্টা করুন।"
                : "{$subject}: {$generatedCount}টি {$documentName} তৈরি - এখন ডাউনলোড করা যাবে।")
            ->actions([
                Action::make('open')
                    ->label("{$documentName} দেখুন")
                    ->url($this->url($user, $documentClass, $exam)),
            ]);

        ($failedCount > 0 ? $notification->danger() : $notification->success())->sendToDatabase($user);
    }

    /**
     * @param  class-string<Marksheet|AdmitCard>  $documentClass
     */
    private function url(User $user, string $documentClass, ?Exam $exam): string
    {
        if (! $user->canAccessPanel(Filament::getPanel('admin'))) {
            return $exam
                ? TeacherExamResource::getUrl('view', ['record' => $exam], panel: 'teacher')
                : TeacherExamResource::getUrl('index', panel: 'teacher');
        }

        [$resource, $classPage] = $documentClass === Marksheet::class
            ? [MarksheetResource::class, 'class-marksheets']
            : [AdmitCardResource::class, 'class-admit-cards'];

        return $exam
            ? $resource::getUrl($classPage, ['class' => $exam->class_id], panel: 'admin')
            : $resource::getUrl('index', panel: 'admin');
    }
}
