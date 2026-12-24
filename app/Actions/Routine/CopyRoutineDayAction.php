<?php

namespace App\Actions\Routine;

use App\Enums\WeekDay;
use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CopyRoutineDayAction
{
    /**
     * Copy one day's routine onto other working days - e.g. fill Saturday,
     * then copy it to Sunday-Thursday and change only what differs.
     *
     * With $replaceExisting every target day is first cleared; without it
     * only the target cells that are still empty are filled, so a day that
     * was already worked on keeps its own subjects.
     *
     * @param  list<WeekDay|string>  $targetDays
     * @return int the number of entries copied
     *
     * @throws ValidationException
     */
    public function handle(RoutineSet $routineSet, WeekDay $sourceDay, array $targetDays, bool $replaceExisting = false): int
    {
        $workingDays = $routineSet->workingDays();
        $targetDays = collect($targetDays)
            ->map(fn (WeekDay|string $day): ?WeekDay => $day instanceof WeekDay ? $day : WeekDay::tryFrom($day))
            ->filter(fn (?WeekDay $day): bool => $day !== null && $day !== $sourceDay && in_array($day, $workingDays, true))
            ->unique(fn (WeekDay $day): string => $day->value)
            ->values();

        if ($targetDays->isEmpty()) {
            throw ValidationException::withMessages(['days' => 'কপি করার জন্য অন্তত একটি অন্য কার্যদিবস বেছে নিন।']);
        }

        $sourceEntries = $routineSet->entries()->where('day', $sourceDay->value)->get();

        return DB::transaction(function () use ($routineSet, $sourceEntries, $targetDays, $replaceExisting): int {
            $copied = 0;

            foreach ($targetDays as $targetDay) {
                $targetQuery = fn () => $routineSet->entries()->where('day', $targetDay->value);

                if ($replaceExisting) {
                    $targetQuery()->delete();
                }

                $filledCells = $targetQuery()->get()->map(fn (RoutineEntry $entry): string => self::cellKey($entry))->flip();

                foreach ($sourceEntries as $entry) {
                    if ($filledCells->has(self::cellKey($entry))) {
                        continue;
                    }

                    $entry->replicate()->fill(['day' => $targetDay, 'is_auto' => false])->save();
                    $copied++;
                }
            }

            return $copied;
        });
    }

    private static function cellKey(RoutineEntry $entry): string
    {
        return $entry->routine_period_id.'|'.$entry->class_id.'|'.($entry->section_id ?? 0);
    }
}
