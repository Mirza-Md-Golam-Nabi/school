<?php

namespace App\Filament\Pages;

use App\Enums\Permissions\AttendancePermission;
use App\Filament\Concerns\HasAttendancePagePermission;
use App\Filament\Concerns\ListsLateArrivals;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\DeviceUser;
use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use UnitEnum;

class LateArrivalsReport extends Page implements HasTable
{
    use HasAttendancePagePermission;
    use InteractsWithTable;
    use ListsLateArrivals;

    protected string $view = 'filament.pages.late-arrivals-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Attendance';

    protected static ?string $navigationLabel = 'Late Arrivals';

    protected static ?int $navigationSort = 60;

    protected static ?string $title = 'Late Arrivals';

    protected static function attendancePermission(): AttendancePermission
    {
        return AttendancePermission::VIEW_ATTENDANCE;
    }

    public function table(Table $table): Table
    {
        $setting = AttendanceSetting::current();

        return $table
            ->query(
                $this->lateRows()
                    ->with([
                        'attendable' => fn (MorphTo $morph) => $morph->morphWith([
                            StudentProfile::class => ['user', 'class'],
                            TeacherProfile::class => ['user'],
                            StaffProfile::class => ['user'],
                        ]),
                    ])
            )
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')
                    ->date('d M Y (D)')
                    ->sortable(),

                TextColumn::make('attendable_type')
                    ->label('Type')
                    ->badge()
                    ->state(fn (Attendance $record): string => DeviceUser::personTypes()[$record->attendable_type] ?? 'Unknown')
                    ->color(fn (string $state): string => match ($state) {
                        'Student' => 'info',
                        'Teacher' => 'success',
                        default => 'warning',
                    })
                    ->visible(static::lateClassIds() === null),

                TextColumn::make('person')
                    ->label('Person')
                    ->state(fn (Attendance $record): string => $record->attendable ? DeviceUser::describePerson($record->attendable) : 'Deleted profile')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHasMorph(
                        'attendable',
                        array_keys(DeviceUser::personTypes()),
                        fn (Builder $person) => $person->whereHas('user', fn (Builder $user) => $user->where('name', 'like', "%{$search}%")),
                    )),

                TextColumn::make('entry_time')
                    ->label('Arrived')
                    ->formatStateUsing(fn (?string $state): string => $this->formatArrival($state))
                    ->sortable(),

                TextColumn::make('minutes_late')
                    ->label('Late By')
                    ->state(fn (Attendance $record): string => $this->formatLateBy($record, $setting))
                    ->badge()
                    ->color('warning'),
            ])
            ->filters([
                $this->lateDateRangeFilter(),

                SelectFilter::make('attendable_type')
                    ->label('Type')
                    ->options(DeviceUser::personTypes())
                    ->visible(static::lateClassIds() === null),

                $this->lateClassFilter(),
            ], layout: FiltersLayout::AboveContent)
            ->emptyStateHeading('No late arrivals')
            ->emptyStateDescription('Nobody arrived after the grace period in the selected range.');
    }
}
