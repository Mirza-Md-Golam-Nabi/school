<?php

namespace App\Actions;

use App\Models\Classes;
use App\Models\StudentSubjectExemption;
use App\Support\AcademicSession;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * A PDF of the students of a class's session who are exempted from a subject
 * (see StudentSubjectExemption) - one row per student, by roll, with every
 * subject they are exempted from in one cell.
 *
 * @phpstan-type StudentRow array{roll: string, name: string, section: string, group: string, subjects: list<string>}
 */
class BuildSubjectExemptionListPdfAction
{
    use BuildsMpdfDocuments;

    public function handle(Classes $class, int $sessionYear): string
    {
        $students = $this->students($class, $sessionYear);

        $mpdf = $this->makeMpdf('A4', 'P');

        $mpdf->WriteHTML(view('documents.subject-exemption-list', [
            'class' => $class,
            'sessionLabel' => AcademicSession::label($sessionYear, $class),
            'students' => $students,
        ])->render());

        return $this->outputMpdfString($mpdf);
    }

    /**
     * The exempted students, by roll, each with their exempted subjects in
     * subject order - a subject exempted for the whole session and for one
     * exam is named once.
     *
     * @return Collection<int, StudentRow>
     */
    public function students(Classes $class, int $sessionYear): Collection
    {
        return StudentSubjectExemption::query()
            ->where('class_id', $class->id)
            ->where('session_year', $sessionYear)
            ->with(['student.user', 'student.section', 'student.group', 'subject'])
            ->get()
            ->filter(fn (StudentSubjectExemption $exemption): bool => $exemption->student !== null)
            ->groupBy('student_id')
            ->map(function (Collection $exemptions): array {
                $student = $exemptions->first()->student;

                return [
                    'roll' => $student->roll_no !== null ? sprintf('%02d', $student->roll_no) : '-',
                    'roll_sort' => (int) $student->roll_no,
                    'name' => $student->user?->name ?? "Student #{$student->id}",
                    'section' => $student->section?->name ?? '-',
                    'group' => $student->group?->name ?? '-',
                    'subjects' => $exemptions
                        ->unique('subject_id')
                        ->sortBy(fn (StudentSubjectExemption $exemption): array => [(int) $exemption->subject?->sort_order, (int) $exemption->subject_id])
                        ->map(fn (StudentSubjectExemption $exemption): string => $exemption->subject?->display_name ?? '-')
                        ->values()
                        ->all(),
                ];
            })
            ->sortBy([['roll_sort', 'asc'], ['name', 'asc']])
            ->map(fn (array $student): array => collect($student)->except('roll_sort')->all())
            ->values();
    }

    public function fileName(Classes $class, int $sessionYear): string
    {
        return 'subject-exemptions-'.Str::slug($class->name).'-'.$sessionYear.'.pdf';
    }
}
