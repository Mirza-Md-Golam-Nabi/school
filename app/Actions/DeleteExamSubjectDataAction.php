<?php

namespace App\Actions;

use App\Models\ExamSchedule;
use App\Models\ExamSubjectConfig;
use App\Models\StudentAttendanceMark;
use App\Models\StudentResult;
use App\Models\Subject;

/**
 * What a subject leaves behind in an exam once it is removed for good
 * (force deleted from the exam's subject config): every student's marks in
 * it, its day on the exam routine, and the attendance marks written by hand
 * for it - unless another paper of the same main subject is still in the
 * exam (or only trashed), since a paper's number is shared on its main
 * subject. A soft delete keeps all of it, so a restored subject has its
 * marks back.
 */
class DeleteExamSubjectDataAction
{
    /**
     * @return array{results: int, schedules: int, attendance_marks: int}
     */
    public function handle(ExamSubjectConfig $config): array
    {
        $examId = (int) $config->exam_id;
        $subjectId = (int) $config->subject_id;

        $deleted = [
            'results' => StudentResult::where('exam_id', $examId)->where('subject_id', $subjectId)->delete(),
            'schedules' => ExamSchedule::where('exam_id', $examId)->where('subject_id', $subjectId)->delete(),
            'attendance_marks' => $this->deleteAttendanceMarks($examId, $subjectId),
        ];

        if (array_sum($deleted) > 0 && $config->exam) {
            activity('exam_subject_config')
                ->performedOn($config->exam)
                ->event('deleted')
                ->withProperties(['attributes' => [
                    'subject_id' => $subjectId,
                    'subject_id_label' => Subject::withTrashed()->whereKey($subjectId)->value('name'),
                    'deleted_result_count' => $deleted['results'],
                    'deleted_schedule_count' => $deleted['schedules'],
                    'deleted_attendance_mark_count' => $deleted['attendance_marks'],
                ]])
                ->log("Removed a subject from {$config->exam->displayLabel()} for good, with {$deleted['results']} students' marks.");
        }

        return $deleted;
    }

    /**
     * Hand-written attendance marks are stored on the main subject; they go
     * only when no paper of it is left in the exam, trashed ones included.
     */
    private function deleteAttendanceMarks(int $examId, int $subjectId): int
    {
        $storageSubjectId = (int) (Subject::withTrashed()->whereKey($subjectId)->value('parent_subject_id') ?? $subjectId);

        $isStillShared = ExamSubjectConfig::withTrashed()
            ->where('exam_id', $examId)
            ->where('subject_id', '!=', $subjectId)
            ->whereIn('subject_id', Subject::withTrashed()
                ->where(fn ($query) => $query->whereKey($storageSubjectId)->orWhere('parent_subject_id', $storageSubjectId))
                ->select('id'))
            ->exists();

        if ($isStillShared) {
            return 0;
        }

        return StudentAttendanceMark::where('exam_id', $examId)->where('subject_id', $storageSubjectId)->delete();
    }
}
