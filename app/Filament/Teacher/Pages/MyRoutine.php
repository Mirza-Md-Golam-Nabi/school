<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\WeekDay;
use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use App\Support\Routine\OwnRoutine;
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

    public function today(): string
    {
        return strtolower(now()->englishDayOfWeek);
    }

    public function dayLabel(string $day): string
    {
        return __(WeekDay::from($day)->getLabel());
    }
}
