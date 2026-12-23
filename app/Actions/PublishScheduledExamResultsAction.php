<?php

namespace App\Actions;

use App\Filament\Resources\Exams\ExamResource;
use App\Models\Exam;
use App\Models\ResultPublishSchedule;
use App\Models\User;
use App\Notifications\Concerns\NotifiesExamResultPublished;
use App\Support\BengaliNumber;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Throwable;

/**
 * Publishes every unpublished exam whose scheduled time has come - its own
 * time (`exams.scheduled_publish_at`) or its exam type's and session's common
 * one (`result_publish_schedules`). Each class's exam is checked on its own:
 * one with marks still missing (its own or a Tutorial's entered together with
 * it) is held back and the admins are told, the rest publish. A held-back exam
 * stays so until the admin publishes it by hand or gives it a new time.
 *
 * Publishing works as the Published toggle does - the Tutorials entered
 * together with it go too, and students are notified - with the merit
 * rankings calculated first.
 */
class PublishScheduledExamResultsAction
{
    use NotifiesExamResultPublished;

    public function __construct(
        private readonly CalculateMarksEntryProgressAction $marksEntryProgress,
        private readonly CalculateExamRankings $calculateRankings,
        private readonly ResolveCombinedMarksEntryExams $resolveCombinedMarksEntryExams,
        private readonly PublishCombinedMarksEntryExamsAction $publishCombinedMarksEntryExams,
    ) {}

    /**
     * @return array{published: list<int>, blocked: list<int>} exam IDs
     */
    public function handle(?CarbonInterface $now = null): array
    {
        $now ??= now();

        $dueSchedules = ResultPublishSchedule::query()
            ->where('publish_at', '<=', $now)
            ->get()
            ->keyBy(fn (ResultPublishSchedule $schedule): string => $schedule->exam_type_id.'|'.$schedule->session_year);

        $published = [];
        $blocked = [];

        foreach ($this->dueExams($dueSchedules, $now) as $exam) {
            $publishAt = $exam->effectiveScheduledPublishAt(
                $exam->scheduled_publish_at === null ? $dueSchedules->get($exam->exam_type_id.'|'.$exam->session_year) : null,
            );

            if ($publishAt === null || $publishAt->gt($now)) {
                continue;
            }

            if ($exam->scheduled_publish_handled_for?->eq($publishAt)) {
                continue;
            }

            $pendingSubjects = $this->pendingSubjects($exam);

            if ($pendingSubjects !== null) {
                $this->block($exam, $publishAt, $pendingSubjects);
                $blocked[] = $exam->id;

                continue;
            }

            try {
                $this->publish($exam, $publishAt);
                $published[] = $exam->id;
            } catch (Throwable $exception) {
                report($exception);

                $this->block($exam, $publishAt, 'রেজাল্ট তৈরিতে সমস্যা হয়েছে');
                $blocked[] = $exam->id;
            }
        }

        return ['published' => $published, 'blocked' => $blocked];
    }

    /**
     * The unpublished exams whose own time, or whose common time, has come.
     *
     * @param  SupportCollection<string, ResultPublishSchedule>  $dueSchedules
     * @return Collection<int, Exam>
     */
    private function dueExams(SupportCollection $dueSchedules, CarbonInterface $now): Collection
    {
        return Exam::query()
            ->where('is_published', false)
            ->where(function (Builder $query) use ($dueSchedules, $now): void {
                $query->where(fn (Builder $query) => $query
                    ->whereNotNull('scheduled_publish_at')
                    ->where('scheduled_publish_at', '<=', $now));

                foreach ($dueSchedules as $schedule) {
                    $query->orWhere(fn (Builder $query) => $query
                        ->whereNull('scheduled_publish_at')
                        ->where('exam_type_id', $schedule->exam_type_id)
                        ->where('session_year', $schedule->session_year));
                }
            })
            ->with(['examType', 'class'])
            ->orderBy('id')
            ->get();
    }

    /**
     * "Bangla (3), Math (2)" - the subjects still missing marks in the exam
     * and in the unpublished Tutorials entered together with it - or "no
     * subjects" when it has none to publish; null when it is ready.
     */
    private function pendingSubjects(Exam $exam): ?string
    {
        $subjects = $this->marksEntryProgress->handle($exam)
            ->filter(fn (array $progress): bool => $progress['eligible'] > 0);

        if ($subjects->isEmpty()) {
            return 'কোনো বিষয়ের মার্কস দেওয়ার মতো শিক্ষার্থী নেই';
        }

        $pending = $subjects
            ->filter(fn (array $progress): bool => $progress['pending'] > 0)
            ->map(fn (array $progress): string => $progress['config']->subjectDisplayName().' ('.BengaliNumber::localize((string) $progress['pending']).')')
            ->values();

        $sourceExams = $this->resolveCombinedMarksEntryExams->sourceExams($exam);
        $labels = $this->resolveCombinedMarksEntryExams->labels($sourceExams);

        foreach ($sourceExams->reject(fn (Exam $sourceExam): bool => $sourceExam->is_published) as $combinedExam) {
            $combinedPending = $this->marksEntryProgress->handle($combinedExam)
                ->filter(fn (array $progress): bool => $progress['pending'] > 0)
                ->map(fn (array $progress): string => ($labels[$combinedExam->id] ?? '').' '.$progress['config']->subjectDisplayName().' ('.BengaliNumber::localize((string) $progress['pending']).')');

            $pending = $pending->merge($combinedPending->values());
        }

        if ($pending->isEmpty()) {
            return null;
        }

        return BengaliNumber::localize((string) $pending->count()).'টি বিষয়ের মার্কস বাকি: '.$pending->implode(', ');
    }

    /**
     * @return Collection<int, Exam>
     */
    private function unpublishedCombinedExams(Exam $exam): Collection
    {
        return $this->resolveCombinedMarksEntryExams->sourceExams($exam)
            ->reject(fn (Exam $sourceExam): bool => $sourceExam->is_published)
            ->values();
    }

    private function publish(Exam $exam, CarbonInterface $publishAt): void
    {
        foreach ($this->unpublishedCombinedExams($exam) as $combinedExam) {
            $this->calculateRankings->execute($combinedExam);
        }

        $this->calculateRankings->execute($exam);

        $exam->update([
            'is_published' => true,
            'result_published_on' => $exam->result_published_on ?? $publishAt->toDateString(),
            'scheduled_publish_handled_for' => $publishAt,
            'scheduled_publish_blocked_for' => null,
        ]);

        $this->publishCombinedMarksEntryExams->handle($exam);

        $this->notifyExamResultPublished($exam);
    }

    private function block(Exam $exam, CarbonInterface $publishAt, string $reason): void
    {
        $exam->update([
            'scheduled_publish_handled_for' => $publishAt,
            'scheduled_publish_blocked_for' => $publishAt,
        ]);

        $admins = User::query()
            ->whereHas('roles', fn (Builder $query) => $query->whereIn('name', ['admin', 'super-admin']))
            ->get();

        if ($admins->isEmpty()) {
            return;
        }

        Notification::make()
            ->danger()
            ->title("রেজাল্ট পাবলিশ আটকে আছে - {$exam->displayLabel()}")
            ->body("শিডিউলের সময় রেজাল্ট পাবলিশ হয়নি। {$reason}। মার্কস এন্ট্রি শেষ করে পরীক্ষার পেজে Published চালু করুন, অথবা নতুন পাবলিশের সময় দিন।")
            ->actions([
                Action::make('openExam')
                    ->label('পরীক্ষা খুলুন')
                    ->url(ExamResource::getUrl('edit', ['record' => $exam], panel: 'admin')),
            ])
            ->sendToDatabase($admins);
    }
}
