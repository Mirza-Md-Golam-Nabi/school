<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Actions\Routine\AssignRoutineSubstituteAction;
use App\Filament\Resources\RoutineSets\RoutineSetResource;
use App\Models\RoutineEntry;
use App\Models\RoutineSubstitution;
use App\Models\TeacherProfile;
use App\Support\Routine\RoutineCellOptions;
use App\Support\Routine\RoutineSubstitutes;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;

/**
 * Substitute teachers for a day: pick the date and the absent teacher, see
 * their periods that weekday in the published routines, and give each to a
 * teacher who is free at that time. The substitute is told in their panel.
 *
 * @property-read Schema $form
 */
class RoutineSubstitutesPage extends Page
{
    protected static string $resource = RoutineSetResource::class;

    protected string $view = 'filament.shared.routine-substitutes';

    protected static ?string $title = 'Substitute Teachers';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(static::getResource()::canViewRoutines(), 403);

        $this->form->fill(['date' => now()->toDateString(), 'teacher_id' => null]);
    }

    public function canManage(): bool
    {
        return static::getResource()::canManage();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Grid::make(2)->schema([
                    DatePicker::make('date')
                        ->label('Date')
                        ->native(false)
                        ->required()
                        ->live()
                        ->afterStateUpdated(fn () => $this->forgetCaches()),
                    Select::make('teacher_id')
                        ->label('Absent teacher')
                        ->options(fn (): array => $this->teacherOptions())
                        ->searchable()
                        ->live()
                        ->helperText('অনুমোদিত ছুটিতে থাকা শিক্ষকরা তালিকার উপরে "ছুটিতে" লেখাসহ থাকেন।')
                        ->afterStateUpdated(fn () => $this->forgetCaches()),
                ]),
            ])
            ->statePath('data');
    }

    public function selectedDate(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->data['date'] ?? now()->toDateString());
    }

    /**
     * Active teachers by name, those on an approved leave that day first.
     *
     * @return array<int, string>
     */
    public function teacherOptions(): array
    {
        $onLeave = RoutineSubstitutes::onLeave($this->selectedDate());

        return RoutineCellOptions::activeTeacherLabels(
            fn (TeacherProfile $teacher): string => in_array($teacher->id, $onLeave, true) ? ' - ছুটিতে' : '',
            fn (TeacherProfile $teacher): int => in_array($teacher->id, $onLeave, true) ? 0 : 1,
        )->all();
    }

    /**
     * The absent teacher's periods on the chosen date.
     *
     * @return Collection<int, RoutineEntry>
     */
    #[Computed]
    public function periods(): Collection
    {
        $teacher = filled($this->data['teacher_id'] ?? null) ? TeacherProfile::query()->find((int) $this->data['teacher_id']) : null;

        return $teacher ? RoutineSubstitutes::periodsOf($teacher, $this->selectedDate()) : collect();
    }

    /**
     * Every substitution on the chosen date, keyed by routine entry id.
     *
     * @return Collection<int, RoutineSubstitution>
     */
    #[Computed]
    public function substitutions(): Collection
    {
        return RoutineSubstitutes::on($this->selectedDate());
    }

    public function assignAction(): Action
    {
        return Action::make('assign')
            ->label('Choose substitute')
            ->icon('heroicon-o-user-plus')
            ->size('sm')
            ->visible(fn (): bool => $this->canManage())
            ->modalHeading(fn (array $arguments): string => $this->entryFor($arguments)->classSectionLabel().' - '.$this->entryFor($arguments)->period->name)
            ->fillForm(fn (array $arguments): array => [
                'substitute_teacher_id' => $this->substitutions->get((int) $arguments['entryId'])?->substitute_teacher_id,
                'note' => $this->substitutions->get((int) $arguments['entryId'])?->note,
            ])
            ->schema(fn (array $arguments): array => [
                Select::make('substitute_teacher_id')
                    ->label('Substitute teacher')
                    ->options(fn (): array => RoutineSubstitutes::freeTeachersFor($this->entryFor($arguments), $this->selectedDate()))
                    ->searchable()
                    ->required()
                    ->helperText('শুধু ওই সময় ফাঁকা শিক্ষকরা আছেন - কোনো রুটিনে ক্লাস নেই, ওই সময় অন্য বদলিও নেই, ছুটিতে নেই। আজ যার পিরিয়ড কম তিনি আগে।'),
                TextInput::make('note')
                    ->label('Note')
                    ->maxLength(255),
            ])
            ->modalSubmitActionLabel('Save')
            ->action(function (array $data, array $arguments): void {
                $substitute = TeacherProfile::query()->findOrFail((int) $data['substitute_teacher_id']);

                try {
                    app(AssignRoutineSubstituteAction::class)->handle($this->selectedDate(), $this->entryFor($arguments), $substitute, $data['note'] ?? null, auth()->user());
                } catch (ValidationException $exception) {
                    Notification::make()->title('সংরক্ষণ করা যায়নি')->body(collect($exception->errors())->flatten()->implode(' '))->danger()->send();

                    return;
                }

                $this->forgetCaches();

                Notification::make()->title('Substitute assigned')->body("{$substitute->user?->name} - নোটিফিকেশন পাঠানো হয়েছে।")->success()->send();
            });
    }

    public function removeAction(): Action
    {
        return Action::make('remove')
            ->label('Remove')
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->size('sm')
            ->link()
            ->visible(fn (): bool => $this->canManage())
            ->requiresConfirmation()
            ->action(function (array $arguments): void {
                app(AssignRoutineSubstituteAction::class)->remove($this->selectedDate(), $this->entryFor($arguments));

                $this->forgetCaches();

                Notification::make()->title('Substitute removed')->success()->send();
            });
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function entryFor(array $arguments): RoutineEntry
    {
        return RoutineEntry::query()
            ->with(['period', 'routineSet', 'class', 'section', 'group', 'subject'])
            ->findOrFail((int) ($arguments['entryId'] ?? 0));
    }

    private function forgetCaches(): void
    {
        unset($this->periods, $this->substitutions);
    }
}
