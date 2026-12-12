<?php

namespace App\Actions;

use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\TeacherSubject;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * How far marks entry has got in an exam: for each subject, how many of the
 * students who take it - the same students the Enter Marks sheet lists - have
 * a mark or an absence entered, and which of them are still left.
 *
 * @phpstan-type SubjectProgress array{config: ExamSubjectConfig, subject_id: int, students: Collection<int, StudentProfile>, pending_students: Collection<int, StudentProfile>, eligible: int, entered: int, pending: int}
 * @phpstan-type TeacherProgress array{teacher_id: int, user: User|null, teacher_name: string, section_names: list<string>, eligible: int, entered: int, pending: int}
 */
class CalculateMarksEntryProgressAction
{
    public function __construct(private ResolveEligibleStudentsForSubject $eligibleStudents) {}

    /**
     * @param  list<int>|null  $subjectIds  Only these subjects of the exam; null for all of them.
     * @return Collection<int, SubjectProgress> Keyed by subject ID, in the exam's subject order.
     */
    public function handle(Exam $exam, ?array $subjectIds = null): Collection
    {
        $configs = ExamSubjectConfig::query()
            ->where('exam_id', $exam->id)
            ->when($subjectIds !== null, fn ($query) => $query->whereIn('subject_id', $subjectIds))
            ->with('subject')
            ->orderedBySubject()
            ->get();

        if ($configs->isEmpty()) {
            return collect();
        }

        $configuredSubjectIds = $configs->map(fn (ExamSubjectConfig $config): int => (int) $config->subject_id)->all();

        $studentsBySubject = $this->eligibleStudents->executeForSubjects((int) $exam->class_id, $configuredSubjectIds, (int) $exam->session_year, (int) $exam->id);

        $enteredStudentIdsBySubject = StudentResult::query()
            ->where('exam_id', $exam->id)
            ->whereIn('subject_id', $configuredSubjectIds)
            ->withEnteredMarks()
            ->get(['subject_id', 'student_id'])
            ->groupBy('subject_id')
            ->map(fn (Collection $results): Collection => $results->pluck('student_id')->map(fn (mixed $id): int => (int) $id)->flip());

        return $configs->mapWithKeys(function (ExamSubjectConfig $config) use ($studentsBySubject, $enteredStudentIdsBySubject): array {
            $subjectId = (int) $config->subject_id;
            $students = $studentsBySubject->get($subjectId, collect());
            $enteredStudentIds = $enteredStudentIdsBySubject->get($subjectId, collect());

            $pendingStudents = $students
                ->reject(fn (StudentProfile $student): bool => $enteredStudentIds->has($student->id))
                ->values();

            return [$subjectId => [
                'config' => $config,
                'subject_id' => $subjectId,
                'students' => $students,
                'pending_students' => $pendingStudents,
                'eligible' => $students->count(),
                'entered' => $students->count() - $pendingStudents->count(),
                'pending' => $pendingStudents->count(),
            ]];
        });
    }

    /**
     * The teachers assigned to the exam's subjects in its class and session.
     *
     * @return Collection<int, Collection<int, TeacherSubject>> Keyed by subject ID.
     */
    public function teacherAssignments(Exam $exam): Collection
    {
        return TeacherSubject::query()
            ->where('class_id', $exam->class_id)
            ->where('session_year', $exam->session_year)
            ->with(['teacher.user', 'section'])
            ->get()
            ->groupBy(fn (TeacherSubject $assignment): int => (int) $assignment->subject_id);
    }

    /**
     * One subject's progress split by its teachers: each teacher counts only
     * the students of the sections they teach, or every student when they
     * teach the subject to the whole class.
     *
     * @param  SubjectProgress  $subjectProgress
     * @param  Collection<int, TeacherSubject>  $assignments  The subject's assignments.
     * @return Collection<int, TeacherProgress> Keyed by teacher ID.
     */
    public function byTeacher(array $subjectProgress, Collection $assignments): Collection
    {
        return $assignments
            ->filter(fn (TeacherSubject $assignment): bool => $assignment->teacher !== null)
            ->groupBy(fn (TeacherSubject $assignment): int => (int) $assignment->teacher_id)
            ->map(function (Collection $teacherAssignments) use ($subjectProgress): array {
                $teachesWholeClass = $teacherAssignments->contains(fn (TeacherSubject $assignment): bool => $assignment->section_id === null);

                $sectionIds = $teacherAssignments
                    ->pluck('section_id')
                    ->filter()
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                $isTaught = fn (StudentProfile $student): bool => $teachesWholeClass
                    || in_array((int) $student->current_section_id, $sectionIds, true);

                $eligible = $subjectProgress['students']->filter($isTaught)->count();
                $pending = $subjectProgress['pending_students']->filter($isTaught)->count();

                /** @var TeacherSubject $firstAssignment */
                $firstAssignment = $teacherAssignments->first();

                return [
                    'teacher_id' => (int) $firstAssignment->teacher_id,
                    'user' => $firstAssignment->teacher->user,
                    'teacher_name' => (string) ($firstAssignment->teacher->user?->name ?? ''),
                    'section_names' => $teachesWholeClass
                        ? []
                        : $teacherAssignments->map(fn (TeacherSubject $assignment): ?string => $assignment->section?->name)->filter()->values()->all(),
                    'eligible' => $eligible,
                    'entered' => $eligible - $pending,
                    'pending' => $pending,
                ];
            });
    }
}
