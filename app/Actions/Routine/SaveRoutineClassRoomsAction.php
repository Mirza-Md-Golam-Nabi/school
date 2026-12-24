<?php

namespace App\Actions\Routine;

use App\Models\RoutineSet;
use App\Support\Routine\RoutineRows;

class SaveRoutineClassRoomsAction
{
    /**
     * Set the room each class (or section) of the routine sits in, keyed by
     * row key. A period with its own room (e.g. a lab) keeps it; every other
     * period of the row is held in this room. Blank removes the room.
     *
     * @param  array<string, string|null>  $roomsByRowKey
     */
    public function handle(RoutineSet $routineSet, array $roomsByRowKey): RoutineSet
    {
        $rowKeys = collect(RoutineRows::for($routineSet))->pluck('key')->all();

        $rooms = collect($roomsByRowKey)
            ->only($rowKeys)
            ->map(fn (?string $room): string => mb_substr(trim((string) $room), 0, 50))
            ->filter(fn (string $room): bool => $room !== '')
            ->all();

        $routineSet->update(['class_rooms' => $rooms !== [] ? $rooms : null]);

        return $routineSet;
    }
}
