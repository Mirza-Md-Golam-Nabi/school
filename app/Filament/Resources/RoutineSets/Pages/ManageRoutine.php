<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Actions\Routine\PublishRoutineSetAction;
use App\Actions\Routine\SaveRoutineCellAction;
use App\Enums\WeekDay;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Models\Classes;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\Section;
use App\Support\Routine\RoutineCellOptions;
use App\Support\Routine\RoutineRows;
use App\Support\Routine\TeacherRoutineSchedule;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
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
            ->groupBy(fn (RoutineEntry $entry): string => RoutineRows::key((int) $entry->class_id, $entry->section_id ? (int) $entry->section_id : null))
            ->map(fn (Collection $rowEntries): Collection => $rowEntries->groupBy('routine_period_id'));
    }

    /**
     * Every clash of this routine, keyed by entry id.
     *
     * @return Collection<int, Collection<int, RoutineEntry>>
     */
    #[Computed]
    public function clashes(): Collection
    {
        return $this->schedule->clashes();
    }

    /**
     * The clashes as lines for the warning panel, in day and period order.
     *
     * @return list<array{day: string, day_label: string, text: string}>
     */
    #[Computed]
    public function clashLines(): array
    {
        $entries = $this->schedule->entries()->keyBy('id');
        $dayOrder = array_map(fn (WeekDay $day): string => $day->value, $this->routineSet->workingDays());

        return $this->clashes
            ->map(function (Collection $others, int $entryId) use ($entries): ?array {
                $entry = $entries->get($entryId);

                if (! $entry) {
                    return null;
                }

                return [
                    'day' => $entry->day->value,
                    'day_label' => __($entry->day->getLabel()),
                    'sort' => $entry->period->startMinute(),
                    'text' => ($entry->teacher?->user?->name ?? 'Teacher').': '.$this->schedule->whereLabel($entry)
                        .' ও '.$others->map(fn (RoutineEntry $other): string => $this->schedule->whereLabel($other))->implode(', '),
                ];
            })
            ->filter()
            ->sortBy(fn (array $line): array => [array_search($line['day'], $dayOrder, true), $line['sort']])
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
                    ])
                    ->all();

                return ['rows' => $rows !== [] ? $rows : [['group_id' => null, 'subject_id' => null, 'teacher_id' => null]]];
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
                        ])
                        ->columns($groupOptions !== [] ? 3 : 2)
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

                if ($clashes->isNotEmpty()) {
                    Notification::make()
                        ->title('সংরক্ষণ হয়েছে, কিন্তু শিক্ষকের সময়-সংঘর্ষ আছে')
                        ->body($clashes->flatten()->map(fn (RoutineEntry $other): string => ($other->teacher?->user?->name ?? '').': '.$this->schedule->whereLabel($other))->unique()->implode("\n"))
                        ->warning()
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()->title('Saved')->success()->send();
            });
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
        unset($this->schedule, $this->cells, $this->clashes, $this->clashLines, $this->teacherLoads);
    }
}
