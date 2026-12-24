<?php

namespace App\Actions\Routine;

use App\Models\RoutineSet;
use App\Support\Routine\TeacherRoutineSchedule;
use Illuminate\Validation\ValidationException;

class PublishRoutineSetAction
{
    /**
     * Publish the routine so teachers and students can see it. A routine in
     * which a teacher is in two places at once cannot be published.
     *
     * @throws ValidationException
     */
    public function handle(RoutineSet $routineSet): RoutineSet
    {
        $schedule = TeacherRoutineSchedule::for($routineSet);
        $clashCount = $schedule->clashes()->count();
        $roomClashCount = $schedule->roomClashes()->count();

        if ($clashCount > 0) {
            throw ValidationException::withMessages([
                'routine' => "এই রুটিনে {$clashCount}টি ঘরে শিক্ষকের সময়-সংঘর্ষ আছে। আগে সেগুলো ঠিক করুন, তারপর প্রকাশ করুন।",
            ]);
        }

        if ($roomClashCount > 0) {
            throw ValidationException::withMessages([
                'routine' => "এই রুটিনে {$roomClashCount}টি ঘরে একই রুমে একসাথে দুই ক্লাস পড়েছে। আগে সেগুলো ঠিক করুন, তারপর প্রকাশ করুন।",
            ]);
        }

        if (! $routineSet->entries()->exists()) {
            throw ValidationException::withMessages(['routine' => 'রুটিনে এখনো কোনো বিষয় বসানো হয়নি।']);
        }

        $routineSet->update(['published_at' => now()]);

        return $routineSet;
    }

    /**
     * Take the routine back to draft.
     */
    public function unpublish(RoutineSet $routineSet): RoutineSet
    {
        $routineSet->update(['published_at' => null]);

        return $routineSet;
    }
}
