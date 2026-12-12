<?php

namespace App\Actions;

use App\Models\StudentProfile;
use App\Models\StudentSubjectExemption;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets the subjects one student is exempted from for a whole session in a
 * class: subjects no longer listed lose their whole-session exemption, new
 * ones are exempted through SaveStudentSubjectExemptionsAction (same rules,
 * results cleared the same way), and the reason is written to every
 * whole-session exemption the student keeps. One-exam exemptions are left
 * alone, except that a new whole-session exemption of the same subject
 * replaces them.
 */
class UpdateStudentSubjectExemptionsAction
{
    public function __construct(private SaveStudentSubjectExemptionsAction $save) {}

    /**
     * @param  list<int>  $subjectIds
     * @return array{added: int, removed: int, refused: list<string>, cleared_results: int}
     */
    public function handle(StudentProfile $student, int $classId, int $sessionYear, array $subjectIds, ?string $reason, ?User $updatedBy = null): array
    {
        $subjectIds = array_values(array_unique(array_map('intval', $subjectIds)));
        $reason = filled($reason) ? $reason : null;

        return DB::transaction(function () use ($student, $classId, $sessionYear, $subjectIds, $reason, $updatedBy): array {
            $wholeSession = StudentSubjectExemption::query()
                ->where('student_id', $student->id)
                ->where('class_id', $classId)
                ->where('session_year', $sessionYear)
                ->whereNull('exam_id')
                ->get();

            $removed = $wholeSession->reject(fn (StudentSubjectExemption $exemption): bool => in_array((int) $exemption->subject_id, $subjectIds, true));
            $removed->each->delete();

            $wholeSession
                ->diff($removed)
                ->each(fn (StudentSubjectExemption $exemption) => $exemption->update(['reason' => $reason]));

            $newSubjectIds = array_values(array_diff($subjectIds, $wholeSession->pluck('subject_id')->map(fn ($id): int => (int) $id)->all()));

            $outcome = ['created' => 0, 'refused' => [], 'cleared_results' => 0];

            if ($newSubjectIds !== []) {
                $outcome = $this->save->handleForSubjects($classId, $sessionYear, $newSubjectIds, [(int) $student->id], null, $reason, $updatedBy);
            }

            return [
                'added' => $outcome['created'],
                'removed' => $removed->count(),
                'refused' => $outcome['refused'],
                'cleared_results' => $outcome['cleared_results'],
            ];
        });
    }
}
