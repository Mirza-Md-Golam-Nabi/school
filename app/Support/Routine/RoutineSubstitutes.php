<?php

namespace App\Support\Routine;

use App\Enums\LeaveApplicationStatus;
use App\Models\LeaveApplication;
use App\Models\RoutineEntry;
use App\Models\RoutineSubstitution;
use App\Models\TeacherProfile;
use App\Models\TeacherSubject;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Who can take an absent teacher's periods on a date: their periods that
 * weekday in the published routines, and the teachers free at each time.
 */
class RoutineSubstitutes
{
    /**
     * The teacher's periods on the date's weekday, in clock order.
     *
     * @return Collection<int, RoutineEntry>
     */
    public static function periodsOf(TeacherProfile $teacher, CarbonInterface $date): Collection
    {
        return OwnRoutine::teacherWeek($teacher)->get(strtolower($date->englishDayOfWeek), collect())->values();
    }

    /**
     * The substitutions on a date, keyed by routine entry id.
     *
     * @return Collection<int, RoutineSubstitution>
     */
    public static function on(CarbonInterface $date): Collection
    {
        return RoutineSubstitution::query()
            ->whereDate('date', $date->toDateString())
            ->with(['substituteTeacher.user', 'absentTeacher.user', 'entry.period', 'entry.class', 'entry.section', 'entry.group', 'entry.subject', 'entry.routineSet'])
            ->get()
            ->keyBy('routine_entry_id');
    }

    /**
     * Teachers with an approved leave that covers the date.
     *
     * @return list<int> teacher profile ids
     */
    public static function onLeave(CarbonInterface $date): array
    {
        return LeaveApplication::query()
            ->where('applicant_type', (new TeacherProfile)->getMorphClass())
            ->where('status', LeaveApplicationStatus::Approved)
            ->whereDate('from_date', '<=', $date->toDateString())
            ->whereDate('to_date', '>=', $date->toDateString())
            ->pluck('applicant_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Active teachers who can take the period on the date: not teaching at
     * that time in any active routine of the session, not already
     * substituting at that time that day, not on leave, and not its own
     * teacher. Teachers of the subject in that class come first; each label
     * says how many periods they already have that day.
     *
     * @return array<string, array<int, string>>
     */
    public static function freeTeachersFor(RoutineEntry $entry, CarbonInterface $date): array
    {
        $schedule = TeacherRoutineSchedule::for($entry->routineSet);
        $busyIds = array_keys($schedule->busyTeachersAt($entry->period, $entry->day));

        $substitutingIds = self::on($date)
            ->filter(fn (RoutineSubstitution $substitution): bool => (int) $substitution->routine_entry_id !== (int) $entry->id
                && $substitution->entry?->period?->overlaps($entry->period))
            ->pluck('substitute_teacher_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $excludedIds = array_unique([...$busyIds, ...$substitutingIds, ...self::onLeave($date), (int) $entry->teacher_id]);

        $dayLoads = $schedule->entries()
            ->filter(fn (RoutineEntry $other): bool => $other->day === $entry->day)
            ->countBy('teacher_id');

        $subjectTeacherIds = TeacherSubject::query()
            ->where('class_id', $entry->class_id)
            ->where('subject_id', $entry->subject_id)
            ->where('session_year', $entry->routineSet->session_year)
            ->pluck('teacher_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();

        $labels = RoutineCellOptions::activeTeacherLabels(
            fn (TeacherProfile $teacher): string => ' - এই দিনে '.((int) ($dayLoads[$teacher->id] ?? 0)).'টি পিরিয়ড',
            fn (TeacherProfile $teacher): int => (int) ($dayLoads[$teacher->id] ?? 0),
        )->except($excludedIds);

        return RoutineCellOptions::subjectTeachersFirst($labels, $subjectTeacherIds, 'অন্যান্য ফাঁকা শিক্ষক');
    }

    /**
     * The periods a teacher takes as a substitute on a date.
     *
     * @return Collection<int, RoutineSubstitution>
     */
    public static function takenBy(TeacherProfile $teacher, CarbonInterface $date): Collection
    {
        return self::on($date)
            ->filter(fn (RoutineSubstitution $substitution): bool => (int) $substitution->substitute_teacher_id === (int) $teacher->id && $substitution->entry?->period !== null)
            ->sortBy(fn (RoutineSubstitution $substitution): int => $substitution->entry->period->startMinute())
            ->values();
    }
}
