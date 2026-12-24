<?php

namespace App\Actions\Routine;

use App\Models\RoutineEntry;
use App\Models\RoutineSubstitution;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\Routine\RoutineSubstitutes;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

class AssignRoutineSubstituteAction
{
    /**
     * Give one period on one date to a substitute teacher, in place of its
     * own teacher, and tell the substitute in their panel. Choosing another
     * substitute for the same period replaces the first.
     *
     * @throws ValidationException
     */
    public function handle(CarbonInterface $date, RoutineEntry $entry, TeacherProfile $substitute, ?string $note = null, ?User $assignedBy = null): RoutineSubstitution
    {
        $entry->loadMissing(['period', 'routineSet', 'class', 'section', 'subject']);

        $isRoutinePeriodOfDate = $entry->routineSet?->is_active
            && $entry->routineSet->isPublished()
            && $entry->day->value === strtolower($date->englishDayOfWeek);

        if (! $isRoutinePeriodOfDate) {
            throw ValidationException::withMessages(['substitute' => 'এই পিরিয়ড এই তারিখের প্রকাশিত রুটিনে নেই।']);
        }

        $freeTeacherIds = collect(RoutineSubstitutes::freeTeachersFor($entry, $date))->flatMap(fn (array $teachers): array => array_keys($teachers));

        if (! $freeTeacherIds->contains($substitute->id)) {
            throw ValidationException::withMessages(['substitute' => 'এই শিক্ষক ওই সময় ফাঁকা নেই, ছুটিতে আছেন বা নিজেই এই ক্লাসের শিক্ষক।']);
        }

        $substitution = RoutineSubstitution::updateOrCreate(
            ['date' => $date->toDateString(), 'routine_entry_id' => $entry->id],
            [
                'absent_teacher_id' => $entry->teacher_id,
                'substitute_teacher_id' => $substitute->id,
                'note' => filled($note) ? mb_substr($note, 0, 255) : null,
                'assigned_by' => $assignedBy?->id,
            ],
        );

        if ($substitute->user) {
            Notification::make()
                ->title('বদলি ক্লাস: '.$date->format('d M Y'))
                ->body($entry->classSectionLabel().' - '.($entry->subject?->display_name ?? '').', '.$entry->period->name.' ('.$entry->period->timeRange(true).')')
                ->icon('heroicon-o-arrows-right-left')
                ->info()
                ->sendToDatabase($substitute->user);
        }

        return $substitution;
    }

    /**
     * Take a substitution back - the period's own teacher takes it again.
     */
    public function remove(CarbonInterface $date, RoutineEntry $entry): void
    {
        RoutineSubstitution::query()
            ->whereDate('date', $date->toDateString())
            ->where('routine_entry_id', $entry->id)
            ->delete();
    }
}
