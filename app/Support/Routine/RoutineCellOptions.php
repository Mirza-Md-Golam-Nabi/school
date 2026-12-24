<?php

namespace App\Support\Routine;

use App\Enums\EmploymentStatus;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\RoutineSet;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use Illuminate\Support\Collection;

/**
 * The choices offered when filling one routine cell: the class's groups and
 * subjects, and the teachers - those who teach the subject in that class
 * first, each busy teacher marked with where they are at that time.
 */
class RoutineCellOptions
{
    /**
     * @return array<int, string>
     */
    public static function groups(Classes $class): array
    {
        return $class->groups()
            ->orderBy('groups.id')
            ->get()
            ->mapWithKeys(fn ($group): array => [$group->id => $group->display_name])
            ->all();
    }

    /**
     * The class's subjects for a group (with the subjects common to every
     * group), or for the whole class.
     *
     * @return array<int, string>
     */
    public static function subjects(Classes $class, ?int $groupId): array
    {
        return $class->subjectsForGroup($groupId)
            ->filter(fn (ClassGroupSubject $row): bool => $row->subject !== null)
            ->sortBy(fn (ClassGroupSubject $row): array => [$row->subject->sort_order ?? 0, $row->subject->name])
            ->mapWithKeys(fn (ClassGroupSubject $row): array => [$row->subject->id => $row->subject->display_name])
            ->all();
    }

    /**
     * Every subject of the class, of every group.
     *
     * @return array<int, string>
     */
    public static function allSubjects(Classes $class): array
    {
        return $class->classGroupSubjects()
            ->with('subject')
            ->get()
            ->filter(fn (ClassGroupSubject $row): bool => $row->subject !== null)
            ->unique('subject_id')
            ->sortBy(fn (ClassGroupSubject $row): array => [$row->subject->sort_order ?? 0, $row->subject->name])
            ->mapWithKeys(fn (ClassGroupSubject $row): array => [$row->subject->id => $row->subject->display_name])
            ->all();
    }

    /**
     * The teachers assigned to a subject in this class (and section) for the
     * routine's session, in Teacher Subjects.
     *
     * @return list<int>
     */
    public static function assignedTeacherIds(RoutineSet $routineSet, Classes $class, ?int $sectionId, ?int $subjectId): array
    {
        if (! $subjectId) {
            return [];
        }

        return TeacherSubject::query()
            ->where('class_id', $class->id)
            ->where('subject_id', $subjectId)
            ->where('session_year', $routineSet->session_year)
            ->where(fn ($query) => $query->whereNull('section_id')->when($sectionId, fn ($query) => $query->orWhere('section_id', $sectionId)))
            // A teacher of this very section comes before one assigned to the whole class.
            ->orderByRaw('section_id is null')
            ->pluck('teacher_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The teacher to fill in when a subject is chosen.
     */
    public static function suggestedTeacherId(RoutineSet $routineSet, Classes $class, ?int $sectionId, ?int $subjectId): ?int
    {
        return self::assignedTeacherIds($routineSet, $class, $sectionId, $subjectId)[0] ?? null;
    }

    /**
     * Active teachers for the teacher dropdown, grouped: the subject's
     * teachers first. A busy teacher's label says where they are.
     *
     * @param  array<int, string>  $busyTeachers  where each busy teacher is, keyed by teacher id
     * @return array<string, array<int, string>>
     */
    public static function teachers(RoutineSet $routineSet, Classes $class, ?int $sectionId, ?int $subjectId, array $busyTeachers): array
    {
        $labels = self::activeTeacherLabels(
            fn (TeacherProfile $teacher): string => isset($busyTeachers[$teacher->id]) ? ' - ব্যস্ত: '.$busyTeachers[$teacher->id] : '',
            alsoIds: array_keys($busyTeachers),
        );

        return self::subjectTeachersFirst($labels, self::assignedTeacherIds($routineSet, $class, $sectionId, $subjectId), 'অন্যান্য শিক্ষক');
    }

    /**
     * Active teachers' names keyed by teacher id, in name order (or by
     * $sortKey first), each with an optional suffix ("- ব্যস্ত: ...").
     *
     * @param  (\Closure(TeacherProfile): string)|null  $suffix
     * @param  (\Closure(TeacherProfile): int)|null  $sortKey
     * @param  list<int>  $alsoIds  teachers to list even if no longer active
     * @return Collection<int, string>
     */
    public static function activeTeacherLabels(?\Closure $suffix = null, ?\Closure $sortKey = null, array $alsoIds = []): Collection
    {
        return TeacherProfile::query()
            ->where(fn ($query) => $query->where('status', EmploymentStatus::Active)->orWhereIn('id', $alsoIds))
            ->with('user')
            ->get()
            ->sortBy(fn (TeacherProfile $teacher): array => [$sortKey ? $sortKey($teacher) : 0, (string) $teacher->user?->name])
            ->mapWithKeys(fn (TeacherProfile $teacher): array => [
                $teacher->id => ($teacher->user?->name ?? "Teacher #{$teacher->id}").($suffix ? $suffix($teacher) : ''),
            ]);
    }

    /**
     * Teacher options grouped for a dropdown: the subject's teachers first.
     *
     * @param  Collection<int, string>  $labels
     * @param  list<int>  $subjectTeacherIds
     * @return array<string, array<int, string>>
     */
    public static function subjectTeachersFirst(Collection $labels, array $subjectTeacherIds, string $othersHeading): array
    {
        $options = [];

        $subjectTeachers = $labels->only($subjectTeacherIds)->all();
        if ($subjectTeachers !== []) {
            $options['এই বিষয়ের শিক্ষক'] = $subjectTeachers;
        }

        $options[$othersHeading] = $labels->except($subjectTeacherIds)->all();

        return $options;
    }
}
