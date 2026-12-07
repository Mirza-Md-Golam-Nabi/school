<?php

namespace App\Actions\Attendance;

use App\Models\Exam;
use App\Models\StudentAttendanceMark;
use Illuminate\Support\Facades\Validator;

/**
 * Saves hand-written attendance marks of one exam - for every subject
 * ($subjectId null) or one subject - from a box per student keyed by student
 * id. A blank box removes the student's number (it then counts as not given).
 * The caller decides who may write for which students.
 */
class SaveStudentAttendanceMarksAction
{
    /**
     * @param  array<int|string, int|float|string|null>  $marks  keyed by student id
     * @return int how many students now have a number
     */
    public function handle(Exam $exam, ?int $subjectId, array $marks, float $maxMarks, ?int $enteredBy): int
    {
        $marks = collect($marks)
            ->mapWithKeys(fn (int|float|string|null $value, int|string $studentId): array => [(int) $studentId => blank($value) ? null : $value])
            ->all();

        Validator::make(
            ['attendanceMarks' => $marks],
            ['attendanceMarks.*' => ['nullable', 'numeric', 'min:0', "max:{$maxMarks}"]],
            [],
            ['attendanceMarks.*' => __('Attendance marks')],
        )->validate();

        $existing = StudentAttendanceMark::where('exam_id', $exam->id)
            ->where(fn ($query) => $subjectId === null ? $query->whereNull('subject_id') : $query->where('subject_id', $subjectId))
            ->whereIn('student_id', array_keys($marks))
            ->get()
            ->keyBy('student_id');

        $saved = 0;

        foreach ($marks as $studentId => $value) {
            $mark = $existing->get($studentId);

            if ($value === null) {
                $mark?->delete();

                continue;
            }

            ($mark ?? new StudentAttendanceMark([
                'exam_id' => $exam->id,
                'student_id' => $studentId,
                'subject_id' => $subjectId,
            ]))->fill([
                'marks' => round((float) $value, 2),
                'entered_by' => $enteredBy,
            ])->save();

            $saved++;
        }

        return $saved;
    }
}
