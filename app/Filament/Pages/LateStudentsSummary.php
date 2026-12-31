<?php

namespace App\Filament\Pages;

use App\Enums\Permissions\AttendancePermission;
use App\Filament\Concerns\HasAttendancePagePermission;
use App\Filament\Concerns\ListsLateArrivals;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\StudentProfile;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * How many days each student came late in a date range, the most often late
 * first; a click on a student lists the dates and arrival times.
 */
class LateStudentsSummary extends Page implements HasTable
{
    use HasAttendancePagePermission;
    use InteractsWithTable;
    use ListsLateArrivals;

    protected string $view = 'filament.pages.late-arrivals-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Attendance';

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $title = 'Late Arrivals';

    protected static function attendancePermission(): AttendancePermission
    {
        return AttendancePermission::VIEW_ATTENDANCE;
    }

    public function table(Table $table): Table
    {
        $setting = AttendanceSetting::current();
        $schoolStart = Carbon::parse($setting->lateMeasuredFromFor(StudentProfile::class));
        $schoolStartMinutes = $schoolStart->hour * 60 + $schoolStart->minute;

        return $table
            ->query(fn (): Builder => $this->summaryQuery())
            ->defaultSort('late_days', 'desc')
            ->columns([
                TextColumn::make('roll_no')
                    ->label('Roll')
                    ->sortable(),

                TextColumn::make('user.name')
                    ->label('Student')
                    ->weight('medium')
                    ->searchable(),

                TextColumn::make('class.display_name')
                    ->label('Class')
                    ->placeholder('-'),

                TextColumn::make('late_days')
                    ->label('Late Days')
                    ->badge()
                    ->color('warning')
                    ->sortable(),

                TextColumn::make('average_entry_minutes')
                    ->label('Average Late By')
                    ->formatStateUsing(fn (string|float $state): string => max((int) round((float) $state - $schoolStartMinutes), 0).' min')
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('last_late_date')
                    ->label('Last Late')
                    ->date('d M Y (D)')
                    ->sortable(),
            ])
            ->filters([
                $this->lateDateRangeFilter()->query(fn (Builder $query): Builder => $query),
                $this->lateClassFilter()->query(fn (Builder $query): Builder => $query),
            ], layout: FiltersLayout::AboveContent)
            ->recordActions([
                Action::make('lateDates')
                    ->label(__('Late Dates'))
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->color('gray')
                    ->modalHeading(fn (StudentProfile $record): string => __('Late Dates').' - '.($record->user?->name ?? '-'))
                    ->modalContent(fn (StudentProfile $record): View => view('filament.shared.late-dates', [
                        'days' => $this->lateDatesOf($record, $setting),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel(__('Close')),
            ])
            ->recordAction('lateDates')
            ->emptyStateHeading('No late arrivals')
            ->emptyStateDescription('No student arrived after the grace period in the selected range.');
    }

    /**
     * Students with their late totals. The filters narrow the late rows being
     * counted, not the students, so they are applied in here.
     *
     * @return Builder<StudentProfile>
     */
    private function summaryQuery(): Builder
    {
        $totals = $this->filteredLateRows()
            ->selectRaw('attendable_id as late_student_id')
            ->selectRaw('count(*) as late_days')
            ->selectRaw('max(date) as last_late_date')
            ->selectRaw('avg(substr(entry_time, 1, 2) * 60 + substr(entry_time, 4, 2)) as average_entry_minutes')
            ->groupBy('attendable_id');

        return StudentProfile::query()
            ->with(['user', 'class'])
            ->select('student_profiles.*')
            ->addSelect(['late.late_days', 'late.last_late_date', 'late.average_entry_minutes'])
            ->joinSub($totals, 'late', 'late.late_student_id', '=', 'student_profiles.id');
    }

    /**
     * @return Builder<Attendance>
     */
    private function filteredLateRows(): Builder
    {
        $rows = $this->lateRows()->where('attendable_type', StudentProfile::class);
        $classId = $this->getTableFilterState('class_id')['value'] ?? null;

        return $this->applyLateDateRange($rows, $this->getTableFilterState('date_range') ?? [])
            ->when(filled($classId), fn (Builder $query) => $query->where('class_id', $classId));
    }

    /**
     * @return list<array{date: string, arrived: string, late_by: string}>
     */
    private function lateDatesOf(StudentProfile $student, AttendanceSetting $setting): array
    {
        return $this->filteredLateRows()
            ->where('attendable_id', $student->id)
            ->orderByDesc('date')
            ->get()
            ->map(fn (Attendance $row): array => [
                'date' => $row->date->format('d M Y (D)'),
                'arrived' => $this->formatArrival($row->entry_time),
                'late_by' => $this->formatLateBy($row, $setting),
            ])
            ->all();
    }
}
