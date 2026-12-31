<?php

namespace App\Filament\Concerns;

use App\Enums\AttendanceStatus;
use App\Filament\Pages\LateArrivalsReport;
use App\Filament\Pages\LateStudentsSummary;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Classes;
use App\Models\StudentProfile;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Page;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Shared by the two Late Arrivals views (day by day, and totals per student)
 * of the admin panel and of the teacher panel, which only narrows the classes.
 */
trait ListsLateArrivals
{
    /**
     * The classes this page is limited to; null means the whole school,
     * teachers and staff included.
     *
     * @return list<int>|null
     */
    protected static function lateClassIds(): ?array
    {
        return null;
    }

    /**
     * The two views of this panel, tab label => page.
     *
     * @return array<string, class-string<Page>>
     */
    public static function lateViewPages(): array
    {
        return [
            __('By Date') => LateArrivalsReport::class,
            __('By Student') => LateStudentsSummary::class,
        ];
    }

    /**
     * @return Builder<Attendance>
     */
    protected function lateRows(): Builder
    {
        $classIds = static::lateClassIds();

        return Attendance::query()
            ->where('status', AttendanceStatus::Late)
            ->when($classIds !== null, fn (Builder $query) => $query
                ->where('attendable_type', StudentProfile::class)
                ->whereIn('class_id', $classIds));
    }

    protected function lateDateRangeFilter(): Filter
    {
        return Filter::make('date_range')
            ->schema([
                DatePicker::make('from')
                    ->label('From')
                    ->default(now()->startOfMonth()),
                DatePicker::make('until')
                    ->label('Until')
                    ->default(now()),
            ])
            ->columns(['default' => 1, 'sm' => 2])
            ->columnSpan(['default' => 1, 'sm' => 2])
            ->query(fn (Builder $query, array $data): Builder => $this->applyLateDateRange($query, $data));
    }

    protected function lateClassFilter(): SelectFilter
    {
        $classIds = static::lateClassIds();

        return SelectFilter::make('class_id')
            ->label('Class')
            ->options(fn (): array => Classes::dropdownOptions()
                ->when($classIds !== null, fn ($options) => $options->only($classIds))
                ->all())
            ->visible($classIds === null || count($classIds) > 1);
    }

    /**
     * @param  Builder<Attendance>  $query
     * @param  array{from?: ?string, until?: ?string}  $data
     * @return Builder<Attendance>
     */
    protected function applyLateDateRange(Builder $query, array $data): Builder
    {
        return $query
            ->when($data['from'] ?? null, fn (Builder $q, string $from) => $q->where('date', '>=', Carbon::parse($from)->toDateString()))
            ->when($data['until'] ?? null, fn (Builder $q, string $until) => $q->where('date', '<=', Carbon::parse($until)->toDateString()));
    }

    protected function formatArrival(?string $entryTime): string
    {
        return $entryTime ? Carbon::parse($entryTime)->format('h:i A') : '-';
    }

    protected function formatLateBy(Attendance $record, AttendanceSetting $setting): string
    {
        $minutes = $setting->minutesLate($record->attendable_type, $record->entry_time);

        return $minutes === null ? '-' : "{$minutes} min";
    }
}
