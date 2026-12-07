<?php

namespace App\Actions\ExamNotifications;

use App\Enums\ExamNotificationAudience;
use App\Enums\ExamNotificationKind;
use App\Models\Exam;
use App\Models\ExamNotificationRecipient;
use App\Models\StudentProfile;
use App\Support\ExamNotifications\ExamNotificationMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class ComposeExamNotificationMessagesAction
{
    public function __construct(
        private readonly ComposeExamSubjectMarksMessagesAction $composeSubjectMarks,
        private readonly ComposeExamResultMessagesAction $composeResult,
    ) {}

    /**
     * The messages a send would deliver to its audience: everyone with marks
     * (or a ranking), only the chosen students, or only what each guardian
     * hasn't had by SMS yet - for subject marks that is per subject, so a
     * student's message carries just the subjects still missing.
     *
     * @param  list<int>  $subjectIds  Only for subject marks.
     * @param  list<int>  $studentIds  Only for the "selected" audience.
     * @return array{messages: Collection<int, ExamNotificationMessage>, students_without_marks: int}
     */
    public function handle(Exam $exam, ExamNotificationKind $kind, array $subjectIds, ExamNotificationAudience $audience = ExamNotificationAudience::All, array $studentIds = []): array
    {
        if ($audience === ExamNotificationAudience::Selected && $studentIds === []) {
            return ['messages' => collect(), 'students_without_marks' => 0];
        }

        $onlyStudentIds = $audience === ExamNotificationAudience::Selected ? array_values(array_map('intval', $studentIds)) : null;
        $received = $audience === ExamNotificationAudience::SmsNotReceived ? $this->receivedSms($exam, $kind, $subjectIds) : collect();

        if ($kind === ExamNotificationKind::SubjectMarks) {
            return $this->composeSubjectMarks->handle(
                $exam,
                $subjectIds,
                $onlyStudentIds,
                $received->groupBy('student_id')->map(fn (Collection $rows): array => $rows->pluck('subject_id')->map(fn (mixed $id): int => (int) $id)->all())->all(),
            );
        }

        return [
            'messages' => $this->composeResult->handle($exam, $onlyStudentIds, $received->pluck('student_id')->map(fn (mixed $id): int => (int) $id)->unique()->values()->all()),
            'students_without_marks' => 0,
        ];
    }

    /**
     * The students the admin can pick: those with marks in the chosen
     * subjects, or with a ranking for the result - "Roll - Name" by id.
     *
     * @param  list<int>  $subjectIds
     * @return array<int, string>
     */
    public function studentOptions(Exam $exam, ExamNotificationKind $kind, array $subjectIds): array
    {
        $students = $kind === ExamNotificationKind::SubjectMarks
            ? $this->composeSubjectMarks->studentsWithMarks($exam, $subjectIds)
            : $this->composeResult->studentsWithRanking($exam);

        return $students
            ->mapWithKeys(fn (StudentProfile $student): array => [$student->id => "{$student->roll_no} - {$student->user?->name}"])
            ->all();
    }

    /**
     * Who already has this exam's marks / result by SMS (sent or still
     * waiting to go) - subject marks only for the chosen subjects.
     *
     * @param  list<int>  $subjectIds
     * @return Collection<int, ExamNotificationRecipient>
     */
    private function receivedSms(Exam $exam, ExamNotificationKind $kind, array $subjectIds): Collection
    {
        return ExamNotificationRecipient::query()
            ->where('exam_id', $exam->id)
            ->where('kind', $kind)
            ->when($kind === ExamNotificationKind::SubjectMarks, fn (Builder $query) => $query->whereIn('subject_id', $subjectIds))
            ->receivedSms()
            ->get(['student_id', 'subject_id']);
    }
}
