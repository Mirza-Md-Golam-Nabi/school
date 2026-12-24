<?php

namespace App\Filament\Student\Pages;

use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use App\Models\StudentProfile;
use App\Support\Routine\OwnRoutine;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * The published routine of the student's class: their section's and
 * group's subjects only, a row per day.
 */
class ClassRoutine extends Page
{
    protected string $view = 'filament.student.pages.class-routine';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $navigationLabel = 'Class Routine';

    protected static ?string $title = 'Class Routine';

    protected static ?int $navigationSort = 2;

    public static function canAccess(): bool
    {
        return Auth::user()?->studentProfile !== null;
    }

    public function student(): ?StudentProfile
    {
        return Auth::user()?->studentProfile;
    }

    #[Computed]
    public function routineSet(): ?RoutineSet
    {
        $student = $this->student();

        return $student ? OwnRoutine::studentRoutineSet($student) : null;
    }

    /**
     * @return Collection<string, Collection<int, RoutineEntry>>
     */
    #[Computed]
    public function cells(): Collection
    {
        $student = $this->student();

        return $student && $this->routineSet ? OwnRoutine::studentCells($this->routineSet, $student) : collect();
    }

    public function today(): string
    {
        return strtolower(now()->englishDayOfWeek);
    }
}
