<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\WeekDay;
use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use App\Models\RoutineSubstitution;
use App\Support\Routine\OwnRoutine;
use App\Support\Routine\RoutineSubstitutes;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use UnitEnum;

/**
 * The signed-in teacher's periods in every published routine, day by day,
 * with today's first.
 */
class MyRoutine extends Page
{
    protected string $view = 'filament.teacher.pages.my-routine';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?string $navigationLabel = 'My Routine';

    protected static ?string $title = 'My Routine';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return Auth::user()?->teacherProfile !== null;
    }

    /**
     * @return Collection<string, Collection<int, RoutineEntry>>
     */
    #[Computed]
    public function week(): Collection
    {
        $teacher = Auth::user()?->teacherProfile;

        return $teacher ? OwnRoutine::teacherWeek($teacher) : collect();
    }

    /**
     * @return Collection<int, RoutineSet>
     */
    #[Computed]
    public function routineSets(): Collection
    {
        $teacher = Auth::user()?->teacherProfile;

        return $teacher ? OwnRoutine::teacherRoutineSets($teacher) : collect();
    }

    /**
     * The other teachers' periods this teacher takes today as a substitute.
     *
     * @return Collection<int, RoutineSubstitution>
     */
    #[Computed]
    public function substituteToday(): Collection
    {
        $teacher = Auth::user()?->teacherProfile;

        return $teacher ? RoutineSubstitutes::takenBy($teacher, now()) : collect();
    }

    /**
     * This teacher's own periods someone else takes today, keyed by routine entry id.
     *
     * @return Collection<int, RoutineSubstitution>
     */
    #[Computed]
    public function coveredToday(): Collection
    {
        $teacher = Auth::user()?->teacherProfile;

        return $teacher
            ? RoutineSubstitutes::on(now())->filter(fn (RoutineSubstitution $substitution): bool => (int) $substitution->absent_teacher_id === (int) $teacher->id)
            : collect();
    }

    public function today(): string
    {
        return strtolower(now()->englishDayOfWeek);
    }

    public function dayLabel(string $day): string
    {
        return __(WeekDay::from($day)->getLabel());
    }
}
