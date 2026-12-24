<?php

namespace App\Actions\Routine;

use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use Illuminate\Support\Facades\DB;

class ReplicateRoutineSetAction
{
    /**
     * Start a new session's routine from an old one: the same classes,
     * working days, periods and every filled cell, as an unpublished draft.
     * The old routine can be switched off at the same time so its teachers
     * no longer clash with the new one.
     */
    public function handle(RoutineSet $source, string $name, int $sessionYear, bool $deactivateSource = true): RoutineSet
    {
        return DB::transaction(function () use ($source, $name, $sessionYear, $deactivateSource): RoutineSet {
            $copy = RoutineSet::create([
                'name' => $name,
                'session_year' => $sessionYear,
                'working_days' => $source->working_days,
                'class_rooms' => $source->class_rooms,
                'max_teacher_periods_per_day' => $source->max_teacher_periods_per_day,
                'is_active' => true,
                'published_at' => null,
            ]);

            $copy->classes()->attach($source->classes()->pluck('classes.id'));

            $periodIds = $source->periods()->get()
                ->mapWithKeys(function (RoutinePeriod $period) use ($copy): array {
                    $newPeriod = $period->replicate()->fill(['routine_set_id' => $copy->id]);
                    $newPeriod->save();

                    return [$period->id => $newPeriod->id];
                });

            $source->entries()->get()->each(fn (RoutineEntry $entry) => $entry->replicate()->fill([
                'routine_set_id' => $copy->id,
                'routine_period_id' => $periodIds[$entry->routine_period_id],
                'is_auto' => false,
            ])->save());

            if ($deactivateSource) {
                $source->update(['is_active' => false]);
            }

            return $copy;
        });
    }
}
