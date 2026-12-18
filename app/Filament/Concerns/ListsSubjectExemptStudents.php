<?php

namespace App\Filament\Concerns;

use App\Models\Exam;
use App\Models\StudentSubjectExemption;
use App\Models\Subject;
use Illuminate\Support\Collection;

/**
 * The Enter Marks page's note of the students left off its sheet because
 * they are exempted from the subject in this exam (a paper by its main
 * subject). Only Active students are listed, as on the sheet itself -
 * an inactive, transferred or dropped-out student is left out.
 *
 * Expects the page's $examId and $subjectId.
 */
trait ListsSubjectExemptStudents
{
    /**
     * "Roll - Name" of each exempted student, by roll.
     *
     * @return Collection<int, string>
     */
    public function getExemptStudentLabels(): Collection
    {
        $exam = Exam::find($this->examId);
        $subject = Subject::withTrashed()->find($this->subjectId);

        if (! $exam || ! $subject) {
            return collect();
        }

        return StudentSubjectExemption::query()
            ->applyingToExam($exam)
            ->whereIn('subject_id', array_filter([$subject->id, $subject->parent_subject_id]))
            ->whereHas('student', fn ($query) => $query->active())
            ->with('student.user')
            ->get()
            ->pluck('student')
            ->filter()
            ->unique('id')
            ->sortBy('roll_no')
            ->map(fn ($student): string => trim(($student->roll_no !== null ? "{$student->roll_no} - " : '').($student->user?->name ?? '')))
            ->values();
    }
}
