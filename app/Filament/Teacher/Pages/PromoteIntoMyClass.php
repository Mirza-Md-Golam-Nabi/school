<?php

namespace App\Filament\Teacher\Pages;

use App\Enums\StudentStatus;
use App\Models\Classes;
use App\Models\StudentProfile;
use App\Support\ClassTeacherPromotion;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * A class teacher's way into promoting the class below into their own
 * class - one card per class they may promote into.
 */
class PromoteIntoMyClass extends Page
{
    protected string $view = 'filament.teacher.pages.promote-into-my-class';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowTrendingUp;

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?string $navigationLabel = 'Promote';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Promote - নিজের ক্লাসে ভর্তি';

    #[Url(as: 'year')]
    public int $year = 0;

    public static function canAccess(): bool
    {
        return ClassTeacherPromotion::targetsFor(auth()->user())->isNotEmpty();
    }

    /**
     * @return array<int, string>
     */
    public static function getNavigationItemActiveRoutePattern(): string|array
    {
        return [
            static::getRouteName(),
            TeacherPromoteStudentsForClass::getRouteName(),
            TeacherBulkPromoteStudentsForClass::getRouteName(),
        ];
    }

    public function mount(): void
    {
        if (! in_array($this->year, array_keys($this->getYearOptions()), true)) {
            $this->year = $this->defaultYear();
        }
    }

    /**
     * @return array<int, string>
     */
    public function getYearOptions(): array
    {
        $currentYear = (int) now()->year;

        return [
            $currentYear => (string) $currentYear,
            $currentYear - 1 => (string) ($currentYear - 1),
        ];
    }

    /**
     * The targets with how many students of the class below are still to
     * promote in the chosen session.
     *
     * @return Collection<int, array{target: Classes, source: Classes, section_ids: list<int>|null, pending_count: int}>
     */
    public function getTargets(): Collection
    {
        return ClassTeacherPromotion::targetsFor(auth()->user())
            ->map(fn (array $target): array => [
                ...$target,
                'pending_count' => $this->pendingCount($target['source']->id, $this->year),
            ]);
    }

    /**
     * This year when the class below still has students of this year's
     * session to promote (December), otherwise last year (January).
     */
    private function defaultYear(): int
    {
        $currentYear = (int) now()->year;
        $sourceIds = ClassTeacherPromotion::targetsFor(auth()->user())->map(fn (array $target): int => $target['source']->id);

        foreach ($sourceIds as $sourceId) {
            if ($this->pendingCount($sourceId, $currentYear) > 0) {
                return $currentYear;
            }
        }

        return $currentYear - 1;
    }

    private function pendingCount(int $classId, int $year): int
    {
        return StudentProfile::query()
            ->where('current_class_id', $classId)
            ->where('session_year', $year)
            ->where('status', StudentStatus::Active)
            ->count();
    }
}
