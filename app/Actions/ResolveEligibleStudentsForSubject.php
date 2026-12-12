<?php

namespace App\Actions;

use App\Enums\SubjectType;
use App\Models\ClassGroupSubject;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\StudentSubjectExemption;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Resolves which students in a class actually take a given subject, so a
 * group-restricted subject (e.g. Physics, only offered to the Science group)
 * or an optional subject only lists the students who are actually eligible
 * for it on the marks-entry sheet, instead of every active student in the
 * class. A student exempted from the subject (StudentSubjectExemption) is
 * left out too - they do not sit it.
 */
class ResolveEligibleStudentsForSubject
{
    /**
     * Given the exam's session year, only that session's students are listed,
     * so an exam that runs into the next year (an SSC test running Dec-Mar)
     * does not list the next batch promoted into the class in January.
     * Given the session, its whole-year subject exemptions leave students
     * out; given the exam as well, so do that exam's own.
     *
     * @return Collection<int, StudentProfile>
     */
    public function execute(int $classId, int $subjectId, ?int $sessionYear = null, ?int $examId = null): Collection
    {
        return $this->executeForSubjects($classId, [$subjectId], $sessionYear, $examId)->get($subjectId);
    }

    /**
     * The same as execute() for several subjects of one class at once - the
     * syllabus, the optional choices and the students are loaded once instead
     * of once per subject (an exam's whole marks sheet, a seeder).
     *
     * @param  array<int, int>  $subjectIds
     * @return Collection<int, Collection<int, StudentProfile>> Eligible students keyed by subject ID.
     */
    public function executeForSubjects(int $classId, array $subjectIds, ?int $sessionYear = null, ?int $examId = null): Collection
    {
        // A paper (Biology 1st Paper) follows its main subject (Biology): the
        // syllabus row and the students' optional choices are the main subject's.
        $recordsBySubject = ClassGroupSubject::recordsBySubjectForClass($classId);

        $classSubjectsBySubject = collect($subjectIds)
            ->mapWithKeys(fn (int $subjectId): array => [$subjectId => $recordsBySubject->get($subjectId, collect())]);

        $offeredSubjects = $classSubjectsBySubject->filter(fn (Collection $classSubjects): bool => $classSubjects->isNotEmpty());

        if ($offeredSubjects->isEmpty()) {
            return $classSubjectsBySubject->map(fn (): Collection => collect());
        }

        $optionalStudentIdsBySubject = StudentOptionalSubject::where('class_id', $classId)
            ->whereIn('subject_id', $offeredSubjects->map(fn (Collection $classSubjects): int => (int) $classSubjects->first()->subject_id)->unique()->values())
            ->get(['student_id', 'subject_id'])
            ->groupBy('subject_id')
            ->map(fn (Collection $choices): Collection => $choices->pluck('student_id')->flip());

        // class subject_id → IDs of the students exempted from it, keyed by student ID
        $exemptStudentIdsBySubject = $sessionYear === null
            ? collect()
            : StudentSubjectExemption::query()
                ->applyingTo($classId, $sessionYear, $examId)
                ->get(['student_id', 'subject_id'])
                ->groupBy('subject_id')
                ->map(fn (Collection $exemptions): Collection => $exemptions->pluck('student_id')->flip());

        $students = StudentProfile::with('user')
            ->where('current_class_id', $classId)
            ->when($sessionYear !== null, fn ($query) => $query->where('session_year', $sessionYear))
            ->active()
            ->orderBy('roll_no')
            ->get();

        return $classSubjectsBySubject->map(fn (Collection $classSubjects): Collection => $classSubjects->isEmpty()
            ? collect()
            : $this->eligibleStudents(
                $students,
                $classSubjects,
                $optionalStudentIdsBySubject->get($classSubjects->first()->subject_id, collect()),
                $exemptStudentIdsBySubject->get($classSubjects->first()->subject_id, collect()),
            ));
    }

    /**
     * @param  EloquentCollection<int, StudentProfile>  $students
     * @param  Collection<int, ClassGroupSubject>  $classSubjects
     * @param  Collection<int, int>  $optionalSelectionStudentIds  Keyed by student ID.
     * @param  Collection<int, int>  $exemptStudentIds  Keyed by student ID.
     * @return EloquentCollection<int, StudentProfile>
     */
    private function eligibleStudents(EloquentCollection $students, Collection $classSubjects, Collection $optionalSelectionStudentIds, Collection $exemptStudentIds): EloquentCollection
    {
        return $students
            ->filter(function (StudentProfile $student) use ($classSubjects, $optionalSelectionStudentIds, $exemptStudentIds) {
                if ($exemptStudentIds->has($student->id)) {
                    return false;
                }

                $groupId = $student->current_group_id ? (int) $student->current_group_id : null;

                // A group-specific row takes precedence over a "for all groups" (group_id
                // = null) row for the same subject, mirroring ResolveIsExtraOptionalSubject.
                $classSubject = $classSubjects->first(fn (ClassGroupSubject $r) => $r->group_id !== null && $r->group_id === $groupId)
                    ?? $classSubjects->first(fn (ClassGroupSubject $r) => $r->group_id === null);

                if (! $classSubject) {
                    return false;
                }

                if ($classSubject->subject_type === SubjectType::Compulsory) {
                    return true;
                }

                return $optionalSelectionStudentIds->has($student->id);
            })
            ->values();
    }
}
