<?php

namespace App\Filament\Resources\RoutineSets\Schemas;

use App\Enums\ClassLevel;
use App\Models\Classes;
use App\Support\AcademicSession;
use App\Support\Routine\RoutineDays;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class RoutineSetForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Routine')
                    ->schema([
                        TextInput::make('name')
                            ->label('Routine Name')
                            ->placeholder('e.g. Secondary Routine 2027')
                            ->required()
                            ->maxLength(100),

                        Select::make('session_year')
                            ->label('Session')
                            ->options(fn (): array => self::sessionOptions())
                            ->default(fn (): int => AcademicSession::currentYearFor())
                            ->required()
                            ->helperText('এই সেশনের Teacher Subjects থেকে বিষয়ের শিক্ষক নিজে থেকে বসবে।'),

                        TextInput::make('max_teacher_periods_per_day')
                            ->label('Max Periods per Teacher per Day')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(20)
                            ->default(6)
                            ->helperText('একজন শিক্ষক দিনে (সব চালু রুটিন মিলিয়ে) এর বেশি পিরিয়ড পেলে হলুদ সতর্কতা দেখাবে। খালি রাখলে সীমা নেই।'),

                        Toggle::make('is_active')
                            ->label('Active')
                            ->default(true)
                            ->helperText('শুধু চালু রুটিনগুলোর মধ্যে শিক্ষকের সময়-সংঘর্ষ খোঁজা হয়। পুরনো সেশনের রুটিন বন্ধ করে দিন।'),
                    ])
                    ->columns(2)
                    ->columnSpanFull(),

                Section::make('Classes & Working Days')
                    ->schema([
                        Select::make('level_shortcut')
                            ->label('Select Classes by Level')
                            ->options(ClassLevel::options())
                            ->placeholder('Choose a level to tick its classes')
                            ->live()
                            ->dehydrated(false)
                            ->afterStateUpdated(function (Set $set, ?string $state): void {
                                if (! $state) {
                                    return;
                                }

                                $set('classes', Classes::active()
                                    ->where('level', $state)
                                    ->pluck('id')
                                    ->map(fn (mixed $id): string => (string) $id)
                                    ->all());
                            })
                            ->helperText('যেমন Primary বাছলে প্রাইমারির সব ক্লাসে টিক পড়বে - তারপর নিচে হাতে যোগ বা বাদ দিন।'),

                        CheckboxList::make('classes')
                            ->label('Classes')
                            ->relationship(
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('classes.is_active', true),
                            )
                            ->columns(['default' => 2, 'sm' => 4, 'lg' => 6])
                            ->gridDirection('row')
                            ->bulkToggleable()
                            ->required(),

                        CheckboxList::make('working_days')
                            ->label('Working Days')
                            ->options(RoutineDays::options())
                            ->default(fn (): array => RoutineDays::defaultWorkingDays())
                            ->columns(['default' => 2, 'sm' => 4, 'lg' => 7])
                            ->gridDirection('row')
                            ->required(),
                    ])
                    ->columnSpanFull(),

                Section::make('Periods')
                    ->description('পিরিয়ডের নাম ও সময়। টিফিন / বিরতি হলে "Break" চালু করুন - সেই ঘরে কোনো বিষয় বসে না। একটা পিরিয়ড মুছলে তার সব ঘরও মুছে যায়।')
                    ->schema([
                        Repeater::make('periods')
                            ->hiddenLabel()
                            ->relationship()
                            ->orderColumn('sort_order')
                            ->reorderable()
                            ->schema([
                                TextInput::make('name')
                                    ->label('Name')
                                    ->required()
                                    ->maxLength(50),

                                TimePicker::make('start_time')
                                    ->label('Start')
                                    ->seconds(false)
                                    ->required(),

                                TimePicker::make('end_time')
                                    ->label('End')
                                    ->seconds(false)
                                    ->required()
                                    ->after('start_time'),

                                Toggle::make('is_break')
                                    ->label('Break')
                                    ->inline(false),
                            ])
                            ->columns(4)
                            ->default(self::defaultPeriods())
                            ->minItems(1)
                            ->rules([fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if ($message = self::overlapMessage(is_array($value) ? $value : [])) {
                                    $fail($message);
                                }
                            }])
                            ->addActionLabel('Add Period')
                            ->itemLabel(fn (array $state): ?string => $state['name'] ?? null)
                            ->collapsible(),
                    ])
                    ->columnSpanFull(),
            ]);
    }

    /**
     * Sessions from the first one the system offers to next year.
     *
     * @return array<int, string>
     */
    public static function sessionOptions(): array
    {
        return collect(range(AcademicSession::currentYearFor() + 1, AcademicSession::FIRST_SESSION_YEAR))
            ->mapWithKeys(fn (int $year): array => [$year => (string) $year])
            ->all();
    }

    /**
     * Six 40-minute periods from 10:00 with a half-hour tiffin after the third.
     *
     * @return list<array{name: string, start_time: string, end_time: string, is_break: bool}>
     */
    public static function defaultPeriods(): array
    {
        return [
            ['name' => '1st Period', 'start_time' => '10:00', 'end_time' => '10:40', 'is_break' => false],
            ['name' => '2nd Period', 'start_time' => '10:40', 'end_time' => '11:20', 'is_break' => false],
            ['name' => '3rd Period', 'start_time' => '11:20', 'end_time' => '12:00', 'is_break' => false],
            ['name' => 'Tiffin', 'start_time' => '12:00', 'end_time' => '12:30', 'is_break' => true],
            ['name' => '4th Period', 'start_time' => '12:30', 'end_time' => '13:10', 'is_break' => false],
            ['name' => '5th Period', 'start_time' => '13:10', 'end_time' => '13:50', 'is_break' => false],
            ['name' => '6th Period', 'start_time' => '13:50', 'end_time' => '14:30', 'is_break' => false],
        ];
    }

    /**
     * Why the periods cannot be saved - two of them share the same time - or null.
     *
     * @param  array<array-key, array<string, mixed>>  $periods
     */
    public static function overlapMessage(array $periods): ?string
    {
        $periods = array_values(array_filter($periods, fn (mixed $period): bool => is_array($period)
            && filled($period['start_time'] ?? null) && filled($period['end_time'] ?? null)));

        foreach ($periods as $index => $period) {
            foreach (array_slice($periods, $index + 1) as $other) {
                if (substr((string) $period['start_time'], 0, 5) < substr((string) $other['end_time'], 0, 5)
                    && substr((string) $other['start_time'], 0, 5) < substr((string) $period['end_time'], 0, 5)) {
                    return "\"{$period['name']}\" ও \"{$other['name']}\" পিরিয়ডের সময় একটার সাথে আরেকটা মিলে যাচ্ছে।";
                }
            }
        }

        return null;
    }
}
