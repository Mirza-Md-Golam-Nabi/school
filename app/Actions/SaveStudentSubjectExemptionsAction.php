<?php

namespace App\Actions;

use App\Enums\OptionalSubjectRole;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\StudentSubjectExemption;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Exempts students of one class's session from one subject - for the whole
 * year (every exam) or for one exam. Only a subject that counts in the
 * student's GPA can be exempted: a compulsory subject, or the student's main
 * optional one - never the additional (4th) subject, which already costs
 * nothing when it is missed.
 *
 * Marks already entered for an exempted student in that subject (both papers
 * of a subject with papers) are deleted from the exams it covers that are not
 * published yet; a published exam's result is left as it was.
 */
class SaveStudentSubjectExemptionsAction
{
    /**
     * handle() for several subjects at once, all or nothing: a subject that
     * fails validation saves none of them. The lists name the subject after
     * each student ("Rahim (Roll 5) - Agriculture") when there are several.
     *
     * @param  list<int>  $subjectIds
     * @param  list<int>  $studentIds
     * @return array{created: int, exempted_student_count: int, already_exempted: list<string>, refused: list<string>, cleared_results: int}
     *
     * @throws ValidationException
     */
    public function handleForSubjects(
        int $classId,
        int $sessionYear,
        array $subjectIds,
        array $studentIds,
        ?int $examId = null,
        ?string $reason = null,
        ?User $createdBy = null,
    ): array {
        $subjectIds = array_values(array_unique($subjectIds));

        if ($subjectIds === []) {
            throw ValidationException::withMessages(['subject_ids' => 'অন্তত একটা বিষয় বাছাই করুন।']);
        }

        $subjectNames = Subject::withTrashed()->whereIn('id', $subjectIds)->get()->mapWithKeys(fn (Subject $subject): array => [$subject->id => $subject->display_name]);
        $namesSubject = count($subjectIds) > 1;

        $totals = ['created' => 0, 'exempted_student_count' => 0, 'already_exempted' => [], 'refused' => [], 'cleared_results' => 0];
        $exemptedStudentIds = [];

        DB::transaction(function () use ($subjectIds, $classId, $sessionYear, $studentIds, $examId, $reason, $createdBy, $subjectNames, $namesSubject, &$totals, &$exemptedStudentIds): void {
            foreach ($subjectIds as $subjectId) {
                $outcome = $this->handle($classId, $sessionYear, (int) $subjectId, $studentIds, $examId, $reason, $createdBy);
                $suffix = $namesSubject ? ' - '.($subjectNames->get($subjectId) ?? "Subject #{$subjectId}") : '';

                $totals['created'] += $outcome['created'];
                $totals['cleared_results'] += $outcome['cleared_results'];
                $totals['already_exempted'] = [...$totals['already_exempted'], ...array_map(fn (string $label): string => $label.$suffix, $outcome['already_exempted'])];
                $totals['refused'] = [...$totals['refused'], ...array_map(fn (string $label): string => $label.$suffix, $outcome['refused'])];
                $exemptedStudentIds = [...$exemptedStudentIds, ...$outcome['exempted_student_ids']];
            }
        });

        $totals['exempted_student_count'] = count(array_unique($exemptedStudentIds));

        return $totals;
    }

    /**
     * @param  list<int>  $studentIds
     * @return array{created: int, exempted_student_ids: list<int>, already_exempted: list<string>, refused: list<string>, cleared_results: int}
     *
     * @throws ValidationException
     */
    public function handle(
        int $classId,
        int $sessionYear,
        int $subjectId,
        array $studentIds,
        ?int $examId = null,
        ?string $reason = null,
        ?User $createdBy = null,
    ): array {
        $classSubjects = ClassGroupSubject::query()
            ->where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->get();

        if ($classSubjects->isEmpty()) {
            throw ValidationException::withMessages(['subject_id' => 'এই বিষয়টা ক্লাসের বিষয়ের তালিকায় নেই।']);
        }

        if ($examId !== null && ! Exam::whereKey($examId)->where('class_id', $classId)->where('session_year', $sessionYear)->exists()) {
            throw ValidationException::withMessages(['exam_id' => 'পরীক্ষাটা এই ক্লাস ও সেশনের নয়।']);
        }

        $students = StudentProfile::with('user')
            ->whereIn('id', $studentIds)
            ->where('current_class_id', $classId)
            ->where('session_year', $sessionYear)
            ->get();

        if ($students->isEmpty()) {
            throw ValidationException::withMessages(['student_ids' => 'এই ক্লাস ও সেশনের কোনো ছাত্র বাছাই করা হয়নি।']);
        }

        $mainOptionalStudentIds = StudentOptionalSubject::query()
            ->where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->where('role', OptionalSubjectRole::MainOptional)
            ->whereIn('student_id', $students->modelKeys())
            ->pluck('student_id')
            ->flip();

        $existing = StudentSubjectExemption::query()
            ->applyingTo($classId, $sessionYear, $examId)
            ->where('subject_id', $subjectId)
            ->whereIn('student_id', $students->modelKeys())
            ->pluck('student_id')
            ->flip();

        $refused = [];
        $alreadyExempted = [];
        $toExempt = collect();

        foreach ($students as $student) {
            $label = $this->studentLabel($student);

            if (! $this->countsInGpa($student, $classSubjects, $mainOptionalStudentIds)) {
                $refused[] = $label;

                continue;
            }

            if ($existing->has($student->id)) {
                $alreadyExempted[] = $label;

                continue;
            }

            $toExempt->push($student);
        }

        $clearedResults = 0;

        if ($toExempt->isNotEmpty()) {
            DB::transaction(function () use ($toExempt, $classId, $sessionYear, $subjectId, $examId, $reason, $createdBy, &$clearedResults): void {
                $exemptIds = $toExempt->pluck('id')->all();

                // A whole-year exemption covers the one-exam exemptions of the same subject.
                if ($examId === null) {
                    StudentSubjectExemption::query()
                        ->where('class_id', $classId)
                        ->where('session_year', $sessionYear)
                        ->where('subject_id', $subjectId)
                        ->whereNotNull('exam_id')
                        ->whereIn('student_id', $exemptIds)
                        ->get()
                        ->each->delete();
                }

                foreach ($toExempt as $student) {
                    StudentSubjectExemption::create([
                        'student_id' => $student->id,
                        'class_id' => $classId,
                        'session_year' => $sessionYear,
                        'subject_id' => $subjectId,
                        'exam_id' => $examId,
                        'reason' => filled($reason) ? $reason : null,
                        'created_by' => $createdBy?->id,
                    ]);
                }

                $clearedResults = $this->clearUnpublishedResults($classId, $sessionYear, $subjectId, $examId, $exemptIds);
            });
        }

        return [
            'created' => $toExempt->count(),
            'exempted_student_ids' => $toExempt->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
            'already_exempted' => $alreadyExempted,
            'refused' => $refused,
            'cleared_results' => $clearedResults,
        ];
    }

    /**
     * Whether the subject is one of the student's GPA subjects: the class's
     * row for the student's group (else the all-groups row) is compulsory,
     * or the student took it as main optional.
     *
     * @param  Collection<int, ClassGroupSubject>  $classSubjects
     * @param  Collection<int, int>  $mainOptionalStudentIds  Keyed by student ID.
     */
    private function countsInGpa(StudentProfile $student, Collection $classSubjects, Collection $mainOptionalStudentIds): bool
    {
        $groupId = $student->current_group_id ? (int) $student->current_group_id : null;

        $classSubject = $classSubjects->first(fn (ClassGroupSubject $record): bool => $record->group_id !== null && (int) $record->group_id === $groupId)
            ?? $classSubjects->first(fn (ClassGroupSubject $record): bool => $record->group_id === null);

        if (! $classSubject) {
            return false;
        }

        return ! $classSubject->subject_type->isChosenByStudent()
            || $mainOptionalStudentIds->has($student->id);
    }

    /**
     * Deletes the exempted students' marks in the subject and its papers
     * from the unpublished exams the exemption covers.
     *
     * @param  list<int>  $studentIds
     */
    private function clearUnpublishedResults(int $classId, int $sessionYear, int $subjectId, ?int $examId, array $studentIds): int
    {
        $examIds = Exam::query()
            ->where('class_id', $classId)
            ->where('session_year', $sessionYear)
            ->where('is_published', false)
            ->when($examId !== null, fn ($query) => $query->whereKey($examId))
            ->pluck('id');

        if ($examIds->isEmpty()) {
            return 0;
        }

        $subjectIds = Subject::withTrashed()
            ->where('parent_subject_id', $subjectId)
            ->pluck('id')
            ->push($subjectId);

        $results = StudentResult::query()
            ->whereIn('exam_id', $examIds)
            ->whereIn('subject_id', $subjectIds)
            ->whereIn('student_id', $studentIds)
            ->get();

        $results->each->delete();

        return $results->count();
    }

    private function studentLabel(StudentProfile $student): string
    {
        return trim(($student->user?->name ?? "Student #{$student->id}").($student->roll_no !== null ? " (Roll {$student->roll_no})" : ''));
    }
}
