<?php

namespace App\Filament\Concerns;

use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\Attendance\SaveStudentAttendanceMarksAction;
use App\Enums\AttendanceMarksInput;
use App\Models\Exam;
use App\Models\StudentAttendanceMark;
use App\Models\Subject;

/**
 * The "Attendance" column of the Enter Marks page, shown where the exam's
 * result rule wants attendance marks written by hand for each subject. A
 * paper's column holds its main subject's number (shared with the other
 * paper), so either paper's page edits the same number.
 *
 * Expects the page's $examId, $subjectId and getStudents().
 */
trait EntersAttendanceMarks
{
    /** @var array<int|string, int|float|string|null> keyed by student id */
    public array $attendanceMarks = [];

    /**
     * What the column needs, or null when the exam has no such column.
     *
     * @return array{storage_subject_id: int, subject_name: ?string, is_shared_by_papers: bool, max: float}|null
     */
    public function getAttendanceMarksEntry(): ?array
    {
        return once(function (): ?array {
            $exam = Exam::find($this->examId);
            $resolver = app(ResolveManualAttendanceMarks::class);
            $settings = $exam ? $resolver->settingsFor($exam) : null;

            if (! $settings || $settings['input'] !== AttendanceMarksInput::ManualPerSubject) {
                return null;
            }

            $storageSubjectId = $resolver->storageSubjectId($this->subjectId);

            return [
                'storage_subject_id' => $storageSubjectId,
                'subject_name' => Subject::withTrashed()->whereKey($storageSubjectId)->value('name'),
                'is_shared_by_papers' => $storageSubjectId !== $this->subjectId,
                'max' => $resolver->maxMarks($exam, $settings, $storageSubjectId) + 0,
            ];
        });
    }

    protected function loadAttendanceMarks(): void
    {
        $this->attendanceMarks = [];
        $entry = $this->getAttendanceMarksEntry();

        if (! $entry) {
            return;
        }

        $saved = StudentAttendanceMark::where('exam_id', $this->examId)
            ->where('subject_id', $entry['storage_subject_id'])
            ->pluck('marks', 'student_id');

        foreach ($this->getStudents() as $student) {
            $marks = $saved->get($student->id);
            $this->attendanceMarks[$student->id] = $marks === null ? null : (float) $marks + 0;
        }
    }

    /**
     * Validates and saves the column (before the exam marks, so a wrong
     * number stops the whole save). Only the listed students' boxes count.
     */
    protected function saveAttendanceMarks(): void
    {
        $entry = $this->getAttendanceMarksEntry();

        if (! $entry) {
            return;
        }

        app(SaveStudentAttendanceMarksAction::class)->handle(
            Exam::findOrFail($this->examId),
            $entry['storage_subject_id'],
            collect($this->attendanceMarks)->only($this->getStudents()->pluck('id')->all())->all(),
            $entry['max'],
            auth()->id(),
        );
    }

    /**
     * Students on the page whose attendance box is still empty.
     */
    public function getMissingAttendanceMarksCount(): int
    {
        if (! $this->getAttendanceMarksEntry()) {
            return 0;
        }

        return $this->getStudents()
            ->filter(fn ($student): bool => blank($this->attendanceMarks[$student->id] ?? null))
            ->count();
    }
}
