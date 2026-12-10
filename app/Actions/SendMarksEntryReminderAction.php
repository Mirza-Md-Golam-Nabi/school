<?php

namespace App\Actions;

use App\Models\Exam;
use App\Notifications\MarksEntryReminderNotification;
use App\Support\BengaliNumber;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Reminds the teachers of an exam's subjects whose marks are still not
 * entered for every student: each teacher gets one notification per subject,
 * counting only the students of the sections they teach.
 */
class SendMarksEntryReminderAction
{
    public function __construct(private CalculateMarksEntryProgressAction $progress) {}

    /**
     * @param  list<int>|null  $subjectIds  Only these subjects; null for every subject of the exam.
     * @return array{reminders: int, teachers: int, subjects_without_teacher: list<string>}
     */
    public function handle(Exam $exam, ?array $subjectIds = null): array
    {
        $exam->loadMissing(['examType', 'class']);

        $assignmentsBySubject = $this->progress->teacherAssignments($exam);

        $reminders = 0;
        $teacherIds = [];
        $subjectsWithoutTeacher = [];

        foreach ($this->progress->handle($exam, $subjectIds) as $subjectId => $subjectProgress) {
            if ($subjectProgress['pending'] === 0) {
                continue;
            }

            $subjectName = $subjectProgress['config']->subjectDisplayName();
            $teachers = $this->progress->byTeacher($subjectProgress, $assignmentsBySubject->get($subjectId, collect()));

            if ($teachers->isEmpty()) {
                $subjectsWithoutTeacher[] = $subjectName;

                continue;
            }

            foreach ($teachers as $teacherProgress) {
                $user = $teacherProgress['user'];

                if ($teacherProgress['pending'] === 0 || $user === null) {
                    continue;
                }

                $user->notify(new MarksEntryReminderNotification(
                    $exam,
                    $subjectId,
                    self::reminderBody($exam, $subjectName, $teacherProgress['eligible'], $teacherProgress['pending']),
                ));

                $reminders++;
                $teacherIds[$teacherProgress['teacher_id']] = true;
            }
        }

        return [
            'reminders' => $reminders,
            'teachers' => count($teacherIds),
            'subjects_without_teacher' => $subjectsWithoutTeacher,
        ];
    }

    /**
     * When each subject of the exam was last reminded about.
     *
     * @return Collection<int, Carbon> Keyed by subject ID.
     */
    public function lastRemindedAt(Exam $exam): Collection
    {
        return DatabaseNotification::query()
            ->where('type', MarksEntryReminderNotification::class)
            ->where('data->exam_id', $exam->id)
            ->latest()
            ->get(['data', 'created_at'])
            ->groupBy(fn (DatabaseNotification $notification): int => (int) ($notification->data['subject_id'] ?? 0))
            ->map(fn (Collection $notifications): Carbon => $notifications->first()->created_at);
    }

    public static function reminderBody(Exam $exam, string $subjectName, int $eligible, int $pending): string
    {
        $examName = collect([$exam->examType?->name, $exam->class?->name])->filter()->implode(' - ');

        return sprintf(
            '%s: %s বিষয়ে %s জনের মধ্যে এখনো %s জনের মার্কস দেওয়া বাকি।',
            $examName,
            $subjectName,
            BengaliNumber::convert((string) $eligible),
            BengaliNumber::convert((string) $pending),
        );
    }
}
