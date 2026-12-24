<?php

namespace App\Support\Routine;

use App\Enums\WeekDay;
use App\Models\Classes;
use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use App\Models\Section;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The routine a teacher or a student sees in their own panel: only
 * published, active routines.
 */
class OwnRoutine
{
    /**
     * A teacher's periods across every published routine, by day (week
     * order) and then by start time - routines of different shifts mix in
     * clock order.
     *
     * @return Collection<string, Collection<int, RoutineEntry>> keyed by day value
     */
    public static function teacherWeek(TeacherProfile $teacher): Collection
    {
        $entries = RoutineEntry::query()
            ->where('teacher_id', $teacher->id)
            ->whereHas('routineSet', fn (Builder $query) => $query->where('is_active', true)->whereNotNull('published_at'))
            ->with(['period', 'class', 'section', 'group', 'subject', 'routineSet'])
            ->get()
            ->filter(fn (RoutineEntry $entry): bool => $entry->period !== null);

        return collect(RoutineDays::WEEK_ORDER)
            ->mapWithKeys(fn (WeekDay $day): array => [$day->value => $entries
                ->filter(fn (RoutineEntry $entry): bool => $entry->day === $day)
                ->sortBy(fn (RoutineEntry $entry): int => $entry->period->startMinute())
                ->values()])
            ->filter(fn (Collection $dayEntries): bool => $dayEntries->isNotEmpty());
    }

    /**
     * The published routines the teacher has periods in.
     *
     * @return Collection<int, RoutineSet>
     */
    public static function teacherRoutineSets(TeacherProfile $teacher): Collection
    {
        return RoutineSet::query()
            ->where('is_active', true)
            ->whereNotNull('published_at')
            ->whereHas('entries', fn (Builder $query) => $query->where('teacher_id', $teacher->id))
            ->orderBy('name')
            ->get();
    }

    /**
     * The published routine of the student's current class - the newest
     * session's when more than one is active.
     */
    public static function studentRoutineSet(StudentProfile $student): ?RoutineSet
    {
        if (! $student->current_class_id) {
            return null;
        }

        return RoutineSet::query()
            ->where('is_active', true)
            ->whereNotNull('published_at')
            ->whereHas('classes', fn (Builder $query) => $query->where('classes.id', $student->current_class_id))
            ->orderByDesc('session_year')
            ->orderByDesc('published_at')
            ->first();
    }

    /**
     * Whether an entry is part of the student's own routine: their class,
     * their section (or the whole class), and their group (or the whole class).
     */
    public static function isForStudent(RoutineEntry $entry, StudentProfile $student): bool
    {
        return (int) $entry->class_id === (int) $student->current_class_id
            && ($entry->section_id === null || (int) $entry->section_id === (int) $student->current_section_id)
            && ($entry->group_id === null || (int) $entry->group_id === (int) $student->current_group_id);
    }

    /**
     * Whether a routine row (see RoutineRows) is the student's: their class,
     * and their section when both have one.
     *
     * @param  array{class: Classes, section: Section|null}  $row
     */
    public static function isStudentRow(array $row, StudentProfile $student): bool
    {
        return (int) $row['class']->id === (int) $student->current_class_id
            && ($row['section'] === null || ! $student->current_section_id || (int) $row['section']->id === (int) $student->current_section_id);
    }

    /**
     * The student's entries of their routine, keyed "day|period id".
     *
     * @return Collection<string, Collection<int, RoutineEntry>>
     */
    public static function studentCells(RoutineSet $routineSet, StudentProfile $student): Collection
    {
        return $routineSet->entries()
            ->where('class_id', $student->current_class_id)
            ->with(['subject', 'teacher.user', 'group'])
            ->get()
            ->filter(fn (RoutineEntry $entry): bool => self::isForStudent($entry, $student))
            ->groupBy(fn (RoutineEntry $entry): string => $entry->day->value.'|'.$entry->routine_period_id);
    }
}
