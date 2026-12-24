<?php

namespace App\Actions\Routine;

use App\Enums\WeekDay;
use App\Models\Classes;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\Section;
use App\Support\Routine\TeacherRoutineSchedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SwapRoutineCellsAction
{
    public function __construct(private SaveRoutineCellAction $saveRoutineCell) {}

    /**
     * Swap what one class (or section) studies in two periods of the same
     * day - dragging a cell onto another in the grid. An empty cell simply
     * takes the other one's subjects.
     *
     * @return Collection<int, Collection<int, RoutineEntry>> the moved entries' clashes, keyed by entry id
     *
     * @throws ValidationException
     */
    public function handle(RoutineSet $routineSet, WeekDay $day, Classes $class, ?Section $section, RoutinePeriod $first, RoutinePeriod $second): Collection
    {
        if ($first->is($second)) {
            return collect();
        }

        if ($first->is_break || $second->is_break) {
            throw ValidationException::withMessages(['cell' => 'বিরতির পিরিয়ডের সাথে অদলবদল করা যায় না।']);
        }

        if ((int) $first->routine_set_id !== (int) $routineSet->id || (int) $second->routine_set_id !== (int) $routineSet->id) {
            throw ValidationException::withMessages(['cell' => 'এই পিরিয়ড এই রুটিনের নয়।']);
        }

        $firstIds = $this->saveRoutineCell->cellQuery($routineSet, $first, $day, $class, $section)->pluck('id');
        $secondIds = $this->saveRoutineCell->cellQuery($routineSet, $second, $day, $class, $section)->pluck('id');

        DB::transaction(function () use ($firstIds, $secondIds, $first, $second): void {
            RoutineEntry::query()->whereIn('id', $firstIds)->update(['routine_period_id' => $second->id, 'is_auto' => false]);
            RoutineEntry::query()->whereIn('id', $secondIds)->update(['routine_period_id' => $first->id, 'is_auto' => false]);
        });

        return TeacherRoutineSchedule::for($routineSet)
            ->allClashes()
            ->only($firstIds->merge($secondIds)->map(fn (mixed $id): int => (int) $id)->all());
    }
}
