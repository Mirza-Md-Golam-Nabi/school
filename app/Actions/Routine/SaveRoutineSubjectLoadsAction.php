<?php

namespace App\Actions\Routine;

use App\Models\Classes;
use App\Models\RoutineSubjectLoad;
use Illuminate\Support\Facades\DB;

class SaveRoutineSubjectLoadsAction
{
    /**
     * Set how many periods a week each subject needs in a class. A blank or
     * zero count removes the subject's requirement.
     *
     * @param  array<int|string, int|string|null>  $periodsBySubjectId
     */
    public function handle(Classes $class, array $periodsBySubjectId): void
    {
        DB::transaction(function () use ($class, $periodsBySubjectId): void {
            foreach ($periodsBySubjectId as $subjectId => $periods) {
                $periods = (int) $periods;

                if ($periods <= 0) {
                    RoutineSubjectLoad::query()->where('class_id', $class->id)->where('subject_id', (int) $subjectId)->delete();

                    continue;
                }

                RoutineSubjectLoad::updateOrCreate(
                    ['class_id' => $class->id, 'subject_id' => (int) $subjectId],
                    ['periods_per_week' => min($periods, 60)],
                );
            }
        });
    }
}
