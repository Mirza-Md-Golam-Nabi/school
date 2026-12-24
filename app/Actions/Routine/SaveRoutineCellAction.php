<?php

namespace App\Actions\Routine;

use App\Enums\WeekDay;
use App\Models\Classes;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\Section;
use App\Support\Routine\TeacherRoutineSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaveRoutineCellAction
{
    /**
     * Replace what one class (or section) studies in one period of one day.
     *
     * Each row is a subject with its teacher (and a room when the period is
     * not in the class's own room, e.g. a lab); a row with a group is for that
     * group only, so Class 9's Science and Business groups can study
     * different subjects in the same period. Either one row is for the whole
     * class, or every row names a different group. Empty rows are dropped;
     * no rows at all clears the cell.
     *
     * A teacher who is busy elsewhere at that time is still saved - the cell
     * turns red and the routine cannot be published until it is fixed - and
     * the clashes of the saved entries are returned so the caller can warn.
     *
     * @param  list<array{group_id?: int|string|null, subject_id?: int|string|null, teacher_id?: int|string|null, room?: string|null}>  $rows
     * @return Collection<int, Collection<int, RoutineEntry>> the saved entries' clashes, keyed by entry id
     *
     * @throws ValidationException
     */
    public function handle(RoutineSet $routineSet, RoutinePeriod $period, WeekDay $day, Classes $class, ?Section $section, array $rows): Collection
    {
        $this->ensureCellBelongsToSet($routineSet, $period, $day, $class, $section);

        $rows = collect($rows)
            ->map(fn (array $row): array => [
                'group_id' => filled($row['group_id'] ?? null) ? (int) $row['group_id'] : null,
                'subject_id' => filled($row['subject_id'] ?? null) ? (int) $row['subject_id'] : null,
                'teacher_id' => filled($row['teacher_id'] ?? null) ? (int) $row['teacher_id'] : null,
                'room' => filled($row['room'] ?? null) ? mb_substr(trim((string) $row['room']), 0, 50) : null,
            ])
            ->filter(fn (array $row): bool => $row['subject_id'] !== null || $row['teacher_id'] !== null)
            ->values();

        if ($rows->isNotEmpty() && $period->is_break) {
            throw ValidationException::withMessages(['rows' => 'বিরতির পিরিয়ডে কোনো বিষয় বসানো যায় না।']);
        }

        $this->ensureGroupsAreValid($class, $rows);

        $savedEntryIds = DB::transaction(function () use ($routineSet, $period, $day, $class, $section, $rows): array {
            $this->cellQuery($routineSet, $period, $day, $class, $section)->delete();

            return $rows
                ->map(fn (array $row): int => RoutineEntry::create([
                    'routine_set_id' => $routineSet->id,
                    'routine_period_id' => $period->id,
                    'day' => $day,
                    'class_id' => $class->id,
                    'section_id' => $section?->id,
                    'group_id' => $row['group_id'],
                    'subject_id' => $row['subject_id'],
                    'teacher_id' => $row['teacher_id'],
                    'room' => $row['room'],
                ])->id)
                ->all();
        });

        return TeacherRoutineSchedule::for($routineSet)
            ->allClashes()
            ->only($savedEntryIds);
    }

    /**
     * The entries of one cell.
     *
     * @return Builder<RoutineEntry>
     */
    public function cellQuery(RoutineSet $routineSet, RoutinePeriod $period, WeekDay $day, Classes $class, ?Section $section): Builder
    {
        return RoutineEntry::query()
            ->where('routine_set_id', $routineSet->id)
            ->where('routine_period_id', $period->id)
            ->where('day', $day->value)
            ->where('class_id', $class->id)
            ->when(
                $section,
                fn (Builder $query) => $query->where('section_id', $section->id),
                fn (Builder $query) => $query->whereNull('section_id'),
            );
    }

    private function ensureCellBelongsToSet(RoutineSet $routineSet, RoutinePeriod $period, WeekDay $day, Classes $class, ?Section $section): void
    {
        $isValid = (int) $period->routine_set_id === (int) $routineSet->id
            && in_array($day, $routineSet->workingDays(), true)
            && $routineSet->classes()->whereKey($class->id)->exists()
            && ($section === null || (int) $section->class_id === (int) $class->id);

        if (! $isValid) {
            throw ValidationException::withMessages(['rows' => 'এই ঘরটি এই রুটিনের অংশ নয়।']);
        }
    }

    /**
     * @param  Collection<int, array{group_id: int|null, subject_id: int|null, teacher_id: int|null}>  $rows
     */
    private function ensureGroupsAreValid(Classes $class, Collection $rows): void
    {
        if ($rows->count() <= 1 && $rows->every(fn (array $row): bool => $row['group_id'] === null)) {
            return;
        }

        $groupIds = $rows->pluck('group_id');

        if ($groupIds->contains(null) || $groupIds->unique()->count() !== $groupIds->count()) {
            throw ValidationException::withMessages([
                'rows' => 'একাধিক বিষয় রাখলে প্রতিটির জন্য আলাদা গ্রুপ বেছে নিন - পুরো ক্লাসের জন্য একটিই বিষয় রাখা যায়।',
            ]);
        }

        $classGroupIds = $class->groups()->pluck('groups.id')->map(fn (mixed $id): int => (int) $id);

        if ($groupIds->diff($classGroupIds)->isNotEmpty()) {
            throw ValidationException::withMessages(['rows' => 'বেছে নেওয়া গ্রুপ এই ক্লাসের নয়।']);
        }
    }
}
