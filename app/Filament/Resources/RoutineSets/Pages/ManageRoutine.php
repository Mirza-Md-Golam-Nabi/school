<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Actions\Routine\AutoFillRoutineAction;
use App\Actions\Routine\CopyRoutineDayAction;
use App\Actions\Routine\PublishRoutineSetAction;
use App\Actions\Routine\SaveRoutineCellAction;
use App\Actions\Routine\SaveRoutineClassRoomsAction;
use App\Actions\Routine\SaveRoutineSubjectLoadsAction;
use App\Actions\Routine\SwapRoutineCellsAction;
use App\Enums\WeekDay;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Models\Classes;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\RoutineSubjectLoad;
use App\Models\Section;
use App\Support\Routine\RoutineCellOptions;
use App\Support\Routine\RoutineRows;
use App\Support\Routine\RoutineSubjectProgress;
use App\Support\Routine\TeacherRoutineSchedule;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;

/**
 * The master routine grid of one routine set: a row per class (or section),
 * a column per period, a tab per working day. A teacher who is in two
 * places at once - in this routine or any other active routine of the
 * session - turns the cell red.
 *
 * @property-read RoutineSet $routineSet
 */
class ManageRoutine extends Page
{
    use InteractsWithRecord;

    protected static string $resource = RoutineSetResource::class;

    protected string $view = 'filament.shared.class-routine-grid';

    #[Url(as: 'day')]
    public string $day = '';

    /**
     * 'class' - a row per class / section; 'teacher' - a row per teacher.
     */
    #[Url(as: 'view')]
    public string $viewMode = 'class';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(static::getResource()::canViewRoutines(), 403);

        $workingDays = array_map(fn (WeekDay $day): string => $day->value, $this->routineSet->workingDays());

        if (! in_array($this->day, $workingDays, true)) {
            $this->day = $workingDays[0] ?? WeekDay::Saturday->value;
        }
    }

    public function getTitle(): string|Htmlable
    {
        return $this->routineSet->name;
    }

    #[Computed]
    public function routineSet(): RoutineSet
    {
        /** @var RoutineSet $record */
        $record = $this->getRecord();

        return $record;
    }

    public function canManage(): bool
    {
        return static::getResource()::canManage();
    }

    public function selectedDay(): WeekDay
    {
        return WeekDay::from($this->day);
    }

    public function selectDay(string $day): void
    {
        if (WeekDay::tryFrom($day)) {
            $this->day = $day;
        }
    }

    /**
     * @return array<string, string>
     */
    public function workingDayOptions(): array
    {
        return collect($this->routineSet->workingDays())
            ->mapWithKeys(fn (WeekDay $day): array => [$day->value => __($day->getLabel())])
            ->all();
    }

    public function selectViewMode(string $viewMode): void
    {
        $this->viewMode = $viewMode === 'teacher' ? 'teacher' : 'class';
    }

    /**
     * The teachers of this routine (any day), by name, for the teacher view.
     *
     * @return Collection<int, string> names keyed by teacher id
     */
    #[Computed]
    public function teacherRows(): Collection
    {
        return $this->schedule->entries()
            ->where('routine_set_id', $this->routineSet->id)
            ->mapWithKeys(fn (RoutineEntry $entry): array => [(int) $entry->teacher_id => $entry->teacher?->user?->name ?? "Teacher #{$entry->teacher_id}"])
            ->sort();
    }

    /**
     * The selected day's entries of this routine, keyed by teacher id, then by period id.
     *
     * @return Collection<int, Collection<int, Collection<int, RoutineEntry>>>
     */
    #[Computed]
    public function teacherCells(): Collection
    {
        return $this->schedule->entries()
            ->where('routine_set_id', $this->routineSet->id)
            ->filter(fn (RoutineEntry $entry): bool => $entry->day === $this->selectedDay())
            ->groupBy('teacher_id')
            ->map(fn (Collection $teacherEntries): Collection => $teacherEntries->groupBy('routine_period_id'));
    }

    /**
     * Each row's subjects with the periods placed this week against the periods needed.
     *
     * @return array<string, array<int, array{name: string, placed: int, required: int|null}>>
     */
    #[Computed]
    public function subjectProgress(): array
    {
        return RoutineSubjectProgress::for($this->routineSet);
    }

    /**
     * Swap two cells of one row on the selected day (drag and drop in the grid).
     */
    public function swapCells(string $rowKey, int $fromPeriodId, int $toPeriodId): void
    {
        if (! $this->canManage()) {
            return;
        }

        [$classId, $sectionId] = array_map('intval', explode('-', $rowKey) + [0, 0]);
        [$class, $section, $from] = $this->resolveCell(['classId' => $classId, 'sectionId' => $sectionId ?: null, 'periodId' => $fromPeriodId]);
        $to = $this->routineSet->periods()->whereKey($toPeriodId)->firstOrFail();

        try {
            $clashes = app(SwapRoutineCellsAction::class)->handle($this->routineSet, $this->selectedDay(), $class, $section, $from, $to);
        } catch (ValidationException $exception) {
            Notification::make()->title('অদলবদল করা যায়নি')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

            return;
        }

        $this->forgetRoutineCaches();
        $this->notifySaved($clashes, 'Cells swapped');
    }

    /**
     * @return Collection<int, RoutinePeriod>
     */
    #[Computed]
    public function periods(): Collection
    {
        return $this->routineSet->periods()->get();
    }

    /**
     * One row per section of each class (or per class without sections).
     *
     * @return list<array{key: string, class: Classes, section: Section|null, label: string}>
     */
    #[Computed]
    public function rows(): array
    {
        return RoutineRows::for($this->routineSet);
    }

    #[Computed]
    public function schedule(): TeacherRoutineSchedule
    {
        return TeacherRoutineSchedule::for($this->routineSet);
    }

    /**
     * The selected day's entries, keyed by row key, then by period id.
     *
     * @return Collection<string, Collection<int, Collection<int, RoutineEntry>>>
     */
    #[Computed]
    public function cells(): Collection
    {
        return $this->routineSet->entries()
            ->where('day', $this->day)
            ->with(['subject', 'teacher.user', 'group'])
            ->get()
            ->each(fn (RoutineEntry $entry) => $entry->setRelation('routineSet', $this->routineSet))
            ->groupBy(fn (RoutineEntry $entry): string => RoutineRows::key((int) $entry->class_id, $entry->section_id ? (int) $entry->section_id : null))
            ->map(fn (Collection $rowEntries): Collection => $rowEntries->groupBy('routine_period_id'));
    }

    /**
     * Every clash of this routine - a teacher or a room in two places at
     * once - keyed by entry id.
     *
     * @return Collection<int, Collection<int, RoutineEntry>>
     */
    #[Computed]
    public function clashes(): Collection
    {
        return $this->schedule->allClashes();
    }

    /**
     * The clashes as lines for the warning panel, in day and period order.
     *
     * @return list<array{day: string, day_label: string, text: string}>
     */
    #[Computed]
    public function clashLines(): array
    {
        $dayOrder = array_map(fn (WeekDay $day): string => $day->value, $this->routineSet->workingDays());

        return collect()
            ->merge($this->clashLinesFor(
                $this->schedule->clashes(),
                $this->schedule->entries()->keyBy('id'),
                fn (RoutineEntry $entry): string => $entry->teacher?->user?->name ?? 'Teacher',
            ))
            ->merge($this->clashLinesFor(
                $this->schedule->roomClashes(),
                $this->schedule->roomEntries()->keyBy('id'),
                fn (RoutineEntry $entry): string => 'রুম '.$entry->effectiveRoom(),
            ))
            ->sortBy(fn (array $line): array => [array_search($line['day'], $dayOrder, true), $line['sort']])
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Collection<int, RoutineEntry>>  $clashes
     * @param  Collection<int, RoutineEntry>  $entries
     * @param  \Closure(RoutineEntry): string  $who  the teacher or the room that is double-booked
     * @return list<array{day: string, day_label: string, sort: int, text: string}>
     */
    private function clashLinesFor(Collection $clashes, Collection $entries, \Closure $who): array
    {
        return $clashes
            ->map(function (Collection $others, int $entryId) use ($entries, $who): ?array {
                $entry = $entries->get($entryId);

                if (! $entry) {
                    return null;
                }

                return [
                    'day' => $entry->day->value,
                    'day_label' => __($entry->day->getLabel()),
                    'sort' => $entry->period->startMinute(),
                    'text' => $who($entry).': '.$this->schedule->whereLabel($entry)
                        .' ও '.$others->map(fn (RoutineEntry $other): string => $this->schedule->whereLabel($other))->implode(', '),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, array{name: string, days: array<string, int>, total: int}>
     */
    #[Computed]
    public function teacherLoads(): Collection
    {
        return $this->schedule->teacherLoads();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('publish')
                ->label('Publish')
                ->icon('heroicon-o-megaphone')
                ->color('success')
                ->visible(fn (): bool => $this->canManage() && ! $this->routineSet->isPublished())
                ->requiresConfirmation()
                ->modalDescription('প্রকাশ করলে শিক্ষক ও ছাত্ররা এই রুটিন দেখতে পাবে। কোনো শিক্ষকের সময়-সংঘর্ষ থাকলে প্রকাশ হবে না।')
                ->action(function (): void {
                    try {
                        app(PublishRoutineSetAction::class)->handle($this->routineSet);
                    } catch (ValidationException $exception) {
                        Notification::make()->title('প্রকাশ করা যায়নি')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

                        return;
                    }

                    Notification::make()->title('Routine published')->success()->send();
                }),

            Action::make('unpublish')
                ->label('Unpublish')
                ->icon('heroicon-o-eye-slash')
                ->color('gray')
                ->visible(fn (): bool => $this->canManage() && $this->routineSet->isPublished())
                ->requiresConfirmation()
                ->action(function (): void {
                    app(PublishRoutineSetAction::class)->unpublish($this->routineSet);

                    Notification::make()->title('Routine moved back to draft')->success()->send();
                }),

            ActionGroup::make([
                Action::make('copyDay')
                    ->label('Copy Day')
                    ->icon('heroicon-o-document-duplicate')
                    ->color('gray')
                    ->visible(fn (): bool => $this->canManage())
                    ->modalDescription('একটি দিনের রুটিন অন্য দিনগুলোতে কপি করুন, তারপর শুধু যা আলাদা তা বদলান।')
                    ->fillForm(fn (): array => ['source_day' => $this->day, 'target_days' => [], 'replace_existing' => false])
                    ->schema([
                        Select::make('source_day')
                            ->label('Copy from')
                            ->options(fn (): array => $this->workingDayOptions())
                            ->required(),
                        CheckboxList::make('target_days')
                            ->label('Copy to')
                            ->options(fn (): array => $this->workingDayOptions())
                            ->columns(3)
                            ->bulkToggleable()
                            ->required(),
                        Toggle::make('replace_existing')
                            ->label('Replace cells that are already filled')
                            ->helperText('বন্ধ থাকলে শুধু খালি ঘরগুলো পূরণ হবে; চালু করলে বেছে নেওয়া দিনগুলোর আগের সব ঘর মুছে নতুন করে কপি হবে।'),
                    ])
                    ->modalSubmitActionLabel('Copy')
                    ->action(function (array $data): void {
                        try {
                            $copied = app(CopyRoutineDayAction::class)->handle(
                                $this->routineSet,
                                WeekDay::from($data['source_day']),
                                $data['target_days'] ?? [],
                                (bool) ($data['replace_existing'] ?? false),
                            );
                        } catch (ValidationException $exception) {
                            Notification::make()->title('কপি করা যায়নি')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

                            return;
                        }

                        $this->forgetRoutineCaches();

                        Notification::make()->title("{$copied}টি ঘর কপি হয়েছে")->success()->send();
                    }),

                Action::make('weeklyPeriods')
                    ->label('Weekly Periods')
                    ->icon('heroicon-o-calculator')
                    ->color('gray')
                    ->visible(fn (): bool => $this->canManage())
                    ->modalDescription('কোন বিষয়ের সপ্তাহে কয়টি পিরিয়ড লাগবে। ঘর পূরণের সময় "এই সপ্তাহে ৪/৬টি পিরিয়ড" দেখাবে। খালি বা ০ রাখলে কোনো সংখ্যা ধরা হবে না।')
                    ->schema([
                        Select::make('class_id')
                            ->label('Class')
                            ->options(fn (): array => $this->routineSet->classes()->get()->mapWithKeys(fn (Classes $class): array => [$class->id => $class->display_name])->all())
                            ->required()
                            ->live()
                            ->afterStateUpdated(fn (Set $set, ?string $state) => $set('loads', $state
                                ? RoutineSubjectLoad::query()->where('class_id', (int) $state)->pluck('periods_per_week', 'subject_id')->all()
                                : [])),
                        Grid::make(3)
                            ->schema(fn (Get $get): array => $get('class_id')
                                ? collect(RoutineCellOptions::allSubjects(Classes::query()->findOrFail((int) $get('class_id'))))
                                    ->map(fn (string $subjectName, int $subjectId) => TextInput::make("loads.{$subjectId}")
                                        ->label($subjectName)
                                        ->numeric()
                                        ->minValue(0)
                                        ->maxValue(60))
                                    ->values()
                                    ->all()
                                : []),
                    ])
                    ->modalSubmitActionLabel('Save')
                    ->action(function (array $data): void {
                        $class = $this->routineSet->classes()->whereKey((int) $data['class_id'])->firstOrFail();

                        app(SaveRoutineSubjectLoadsAction::class)->handle($class, $data['loads'] ?? []);

                        $this->forgetRoutineCaches();

                        Notification::make()->title('Weekly periods saved')->success()->send();
                    }),

                Action::make('classRooms')
                    ->label('Rooms')
                    ->icon('heroicon-o-building-office')
                    ->visible(fn (): bool => $this->canManage())
                    ->modalDescription('প্রতিটি ক্লাস / শাখা সাধারণত কোন রুমে বসে। কোনো পিরিয়ড অন্য রুমে হলে (যেমন ল্যাব) সেই ঘরে আলাদা রুম লিখুন। একই সময়ে একই রুমে দুই ক্লাস পড়লে ঘর লাল হবে।')
                    ->fillForm(fn (): array => ['rooms' => $this->routineSet->class_rooms ?? []])
                    ->schema(fn (): array => [
                        Grid::make(3)->schema(collect($this->rows)
                            ->map(fn (array $row) => TextInput::make("rooms.{$row['key']}")
                                ->label($row['label'])
                                ->maxLength(50))
                            ->all()),
                    ])
                    ->modalSubmitActionLabel('Save')
                    ->action(function (array $data): void {
                        app(SaveRoutineClassRoomsAction::class)->handle($this->routineSet, $data['rooms'] ?? []);

                        $this->forgetRoutineCaches();

                        Notification::make()->title('Rooms saved')->success()->send();
                    }),

                Action::make('autoFill')
                    ->label('Auto Fill')
                    ->icon('heroicon-o-sparkles')
                    ->visible(fn (): bool => $this->canManage())
                    ->requiresConfirmation()
                    ->modalDescription('Weekly Periods ও Teacher Subjects দেখে খালি ঘরগুলো নিজে থেকে পূরণ হবে - শিক্ষকের সময়-সংঘর্ষ ছাড়া, দিনের সর্বোচ্চ পিরিয়ড মেনে, একই বিষয় যতটা সম্ভব আলাদা দিনে। আগে পূরণ করা ঘর বদলাবে না। পছন্দ না হলে "Clear Auto Fill" দিয়ে ফিরিয়ে নিতে পারবেন।')
                    ->modalSubmitActionLabel('Auto Fill')
                    ->action(function (): void {
                        $result = app(AutoFillRoutineAction::class)->handle($this->routineSet);

                        $this->forgetRoutineCaches();

                        Notification::make()
                            ->title("{$result['placed']}টি পিরিয়ড বসানো হয়েছে")
                            ->body($result['problems'] !== [] ? implode("\n", array_slice($result['problems'], 0, 15)) : null)
                            ->{$result['problems'] !== [] ? 'warning' : 'success'}()
                            ->persistent($result['problems'] !== [])
                            ->send();
                    }),

                Action::make('clearAutoFill')
                    ->label('Clear Auto Fill')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('danger')
                    ->visible(fn (): bool => $this->canManage())
                    ->requiresConfirmation()
                    ->modalDescription('Auto Fill যে ঘরগুলো পূরণ করেছিল আর পরে হাতে বদলানো হয়নি, সেগুলো খালি হবে। হাতে পূরণ করা ঘর থাকবে।')
                    ->action(function (): void {
                        $cleared = app(AutoFillRoutineAction::class)->clear($this->routineSet);

                        $this->forgetRoutineCaches();

                        Notification::make()->title("{$cleared}টি ঘর খালি হয়েছে")->success()->send();
                    }),

                Action::make('substitutes')
                    ->label('Substitute Teachers')
                    ->icon('heroicon-o-arrows-right-left')
                    ->url(fn (): string => static::getResource()::getUrl('substitutes')),
            ])
                ->label('Routine Tools')
                ->icon('heroicon-o-wrench-screwdriver')
                ->color('gray')
                ->button(),

            Action::make('downloadPdf')
                ->label('Download PDF')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->schema([
                    Radio::make('type')
                        ->label('Routine')
                        ->options([
                            'class' => 'Class-wise (one page per class / section)',
                            'teacher' => 'Teacher-wise (one page per teacher)',
                            'master' => 'Master routine (one page per day)',
                        ])
                        ->default('class')
                        ->required(),
                    Radio::make('language')
                        ->label('Language')
                        ->options(config('app.available_locales'))
                        ->default('en')
                        ->inline()
                        ->required(),
                ])
                ->modalSubmitActionLabel('Download')
                ->action(fn (array $data) => $this->redirect(route('class-routines.pdf', [
                    'routineSet' => $this->routineSet->id,
                    'type' => $data['type'],
                    'language' => $data['language'],
                ]))),

            Action::make('editRoutineSet')
                ->label('Periods & Classes')
                ->icon('heroicon-o-cog-6-tooth')
                ->color('gray')
                ->visible(fn (): bool => $this->canManage())
                ->url(fn (): string => static::getResource()::getUrl('edit', ['record' => $this->routineSet])),
        ];
    }

    /**
     * Fill one cell: a subject and teacher for the whole class, or one per group.
     */
    public function editCellAction(): Action
    {
        return Action::make('editCell')
            ->visible(fn (): bool => $this->canManage())
            ->modalHeading(function (array $arguments): string {
                [$class, $section, $period] = $this->resolveCell($arguments);

                return ($section ? "{$class->display_name} - {$section->name}" : $class->display_name)
                    .' | '.__($this->selectedDay()->getLabel()).', '.$period->name.' ('.$period->timeRange().')';
            })
            ->modalWidth('3xl')
            ->fillForm(function (array $arguments): array {
                [$class, $section, $period] = $this->resolveCell($arguments);

                $rows = app(SaveRoutineCellAction::class)
                    ->cellQuery($this->routineSet, $period, $this->selectedDay(), $class, $section)
                    ->get()
                    ->map(fn (RoutineEntry $entry): array => [
                        'group_id' => $entry->group_id,
                        'subject_id' => $entry->subject_id,
                        'teacher_id' => $entry->teacher_id,
                        'room' => $entry->room,
                    ])
                    ->all();

                return ['rows' => $rows !== [] ? $rows : [['group_id' => null, 'subject_id' => null, 'teacher_id' => null, 'room' => null]]];
            })
            ->schema(function (array $arguments): array {
                [$class, $section, $period] = $this->resolveCell($arguments);

                $cellEntryIds = app(SaveRoutineCellAction::class)
                    ->cellQuery($this->routineSet, $period, $this->selectedDay(), $class, $section)
                    ->pluck('id')
                    ->map(fn (mixed $id): int => (int) $id)
                    ->all();

                $busyTeachers = $this->schedule->busyTeachersAt($period, $this->selectedDay(), $cellEntryIds);
                $groupOptions = $class->has_group ? RoutineCellOptions::groups($class) : [];

                return [
                    Repeater::make('rows')
                        ->hiddenLabel()
                        ->schema([
                            Select::make('group_id')
                                ->label('Group')
                                ->options($groupOptions)
                                ->placeholder('Whole class')
                                ->visible($groupOptions !== [])
                                ->live(),

                            Select::make('subject_id')
                                ->label('Subject')
                                ->options(fn (Get $get): array => RoutineCellOptions::subjects($class, filled($get('group_id')) ? (int) $get('group_id') : null))
                                ->searchable()
                                ->live()
                                ->helperText(function (Get $get) use ($class, $section): ?string {
                                    $progress = $this->subjectProgress[RoutineRows::key($class->id, $section?->id)][(int) $get('subject_id')] ?? null;

                                    return $progress
                                        ? "এই সপ্তাহে {$progress['placed']}".($progress['required'] !== null ? "/{$progress['required']}" : '').'টি পিরিয়ড'
                                        : null;
                                })
                                ->afterStateUpdated(fn (Set $set, ?string $state) => $set(
                                    'teacher_id',
                                    RoutineCellOptions::suggestedTeacherId($this->routineSet, $class, $section?->id, filled($state) ? (int) $state : null),
                                )),

                            Select::make('teacher_id')
                                ->label('Teacher')
                                ->options(fn (Get $get): array => RoutineCellOptions::teachers(
                                    $this->routineSet,
                                    $class,
                                    $section?->id,
                                    filled($get('subject_id')) ? (int) $get('subject_id') : null,
                                    $busyTeachers,
                                ))
                                ->searchable()
                                ->live()
                                ->helperText(fn (Get $get): ?string => filled($get('teacher_id')) && isset($busyTeachers[(int) $get('teacher_id')])
                                    ? '⚠ এই সময় এই শিক্ষকের ক্লাস আছে: '.$busyTeachers[(int) $get('teacher_id')]
                                    : null),

                            TextInput::make('room')
                                ->label('Room')
                                ->maxLength(50)
                                ->placeholder(fn (): ?string => $this->routineSet->classRoom($class->id, $section?->id))
                                ->helperText('খালি রাখলে ক্লাসের রুম (Rooms) ধরা হবে।'),
                        ])
                        ->columns($groupOptions !== [] ? 4 : 3)
                        ->addable($groupOptions !== [])
                        ->addActionLabel('Add another group')
                        ->deletable(true)
                        ->reorderable(false)
                        ->minItems(0)
                        ->helperText($groupOptions !== []
                            ? 'গ্রুপভিত্তিক বিষয় হলে প্রতিটি গ্রুপের জন্য আলাদা সারি যোগ করুন। ঘর খালি করতে সব সারি মুছে Save দিন।'
                            : 'ঘর খালি করতে সারিটি মুছে Save দিন।'),
                ];
            })
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data, array $arguments): void {
                [$class, $section, $period] = $this->resolveCell($arguments);

                try {
                    $clashes = app(SaveRoutineCellAction::class)->handle(
                        $this->routineSet,
                        $period,
                        $this->selectedDay(),
                        $class,
                        $section,
                        array_values($data['rows'] ?? []),
                    );
                } catch (ValidationException $exception) {
                    Notification::make()->title('সংরক্ষণ করা যায়নি')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

                    return;
                }

                $this->forgetRoutineCaches();
                $this->notifySaved($clashes, 'Saved');
            });
    }

    /**
     * "Saved", or a lasting warning naming where the saved teachers also are.
     *
     * @param  Collection<int, Collection<int, RoutineEntry>>  $clashes
     */
    private function notifySaved(Collection $clashes, string $successTitle): void
    {
        if ($clashes->isEmpty()) {
            Notification::make()->title($successTitle)->success()->send();

            return;
        }

        Notification::make()
            ->title('সংরক্ষণ হয়েছে, কিন্তু সময়-সংঘর্ষ আছে (শিক্ষক বা রুম)')
            ->body($clashes->flatten()->map(fn (RoutineEntry $other): string => ($other->teacher?->user?->name ?? '')
                .(filled($other->effectiveRoom()) ? ' [রুম '.$other->effectiveRoom().']' : '')
                .': '.$this->schedule->whereLabel($other))->unique()->implode("\n"))
            ->warning()
            ->persistent()
            ->send();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array{0: Classes, 1: Section|null, 2: RoutinePeriod}
     */
    private function resolveCell(array $arguments): array
    {
        $class = $this->routineSet->classes()->whereKey((int) ($arguments['classId'] ?? 0))->firstOrFail();
        $section = filled($arguments['sectionId'] ?? null)
            ? Section::query()->where('class_id', $class->id)->findOrFail((int) $arguments['sectionId'])
            : null;
        $period = $this->routineSet->periods()->whereKey((int) ($arguments['periodId'] ?? 0))->firstOrFail();

        return [$class, $section, $period];
    }

    private function forgetRoutineCaches(): void
    {
        unset($this->schedule, $this->cells, $this->clashes, $this->clashLines, $this->teacherLoads, $this->teacherRows, $this->teacherCells, $this->subjectProgress);
    }
}
