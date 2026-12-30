<?php

namespace App\Actions;

use App\Enums\BatchYear;
use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Models\Classes;
use App\Models\StudentClassHistory;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\DB;

class PromoteStudentsAction
{
    /**
     * @param  array<int, array<string, mixed>>  $promotions  keyed by student_id => ['status', 'class_id', 'section_id', 'group_id', 'roll_no', 'remarks', 'main_optional_subject_ids', 'extra_optional_subject_id']
     */
    public function handle(array $promotions, ?int $promotedBy): int
    {
        $students = StudentProfile::whereIn('id', array_map('intval', array_keys($promotions)))
            // user: the activity log names each student it updates
            ->with(['class', 'user:id,name'])
            ->get()
            ->keyBy('id');

        $targetClasses = Classes::whereIn('id', collect($promotions)->pluck('class_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        DB::transaction(function () use ($promotions, $students, $targetClasses, $promotedBy): void {
            foreach ($promotions as $studentId => $data) {
                $student = $students->get((int) $studentId);

                if (! $student) {
                    continue;
                }

                $status = $data['status'] instanceof PromotionStatus
                    ? $data['status']
                    : PromotionStatus::from($data['status']);

                $this->removeStaleLeavingHistory($student);

                StudentClassHistory::create([
                    'student_id' => $student->id,
                    'class_id' => $student->current_class_id,
                    'section_id' => $student->current_section_id,
                    'group_id' => $student->current_group_id,
                    'roll_no' => $student->roll_no,
                    'session_year' => $student->session_year,
                    'batch_session_year' => $student->batch_session_year,
                    'status' => $status,
                    'promoted_by' => $promotedBy,
                    'remarks' => $data['remarks'] ?: null,
                ]);

                if (in_array($status, [PromotionStatus::Promoted, PromotionStatus::Repeated], true)) {
                    $student->update([
                        'current_class_id' => $data['class_id'],
                        'current_section_id' => $data['section_id'] ?: null,
                        'current_group_id' => $data['group_id'] ?: null,
                        'roll_no' => $data['roll_no'],
                        'session_year' => $student->session_year + 1,
                        'batch_session_year' => $this->batchSessionAfterPromotion($student, $targetClasses->get((int) $data['class_id']), $student->session_year + 1),
                    ]);

                    // আগের ক্লাসের selection ইতিহাস হিসেবে অক্ষত থাকে; group ছাড়া
                    // promotion হলে (non-group ক্লাসে) কিছু সেভ হয় না।
                    if ($data['class_id'] && $data['group_id']) {
                        app(SaveStudentOptionalSubjectsAction::class)->handle(
                            $student,
                            (int) $data['class_id'],
                            (int) $data['group_id'],
                            $data['main_optional_subject_ids'] ?? null,
                            $data['extra_optional_subject_id'] ?? null,
                        );
                    }
                } else {
                    $student->update([
                        'status' => match ($status) {
                            PromotionStatus::Transferred => StudentStatus::Transferred,
                            PromotionStatus::Graduated => StudentStatus::Graduated,
                            default => StudentStatus::Dropped,
                        },
                    ]);
                }
            }
        });

        return count($promotions);
    }

    /**
     * A student marked graduated, transferred or dropped and then set back to
     * Active from the profile keeps that history row. It no longer holds true,
     * and a session can have only one row, so it makes way for the new one.
     */
    private function removeStaleLeavingHistory(StudentProfile $student): void
    {
        if ($student->status !== StudentStatus::Active) {
            return;
        }

        StudentClassHistory::query()
            ->where('student_id', $student->id)
            ->where('session_year', $student->session_year)
            ->whereIn('status', PromotionStatus::LEAVING_VALUES)
            ->delete();
    }

    /**
     * The batch session after moving into a class: a new batch when the
     * student enters a stage's first year from another class (Class 8 → 9,
     * 10 → 11), otherwise - moving up to the second year or repeating - the
     * batch stays as it was. Classes without a batch session carry none.
     */
    private function batchSessionAfterPromotion(StudentProfile $student, ?Classes $targetClass, int $newSessionYear): ?int
    {
        if (! $targetClass?->hasBatchSession()) {
            return null;
        }

        $entersNewStage = $targetClass->batch_year === BatchYear::First
            && $targetClass->id !== $student->current_class_id;

        if ($entersNewStage) {
            return $newSessionYear;
        }

        if ($student->batch_session_year !== null) {
            return $student->batch_session_year;
        }

        // Not backfilled yet: the regular batch of the class just finished.
        return $student->class?->hasBatchSession()
            ? $student->class->batchSessionForAcademicYear($student->session_year)
            : $targetClass->batchSessionForAcademicYear($newSessionYear);
    }
}
