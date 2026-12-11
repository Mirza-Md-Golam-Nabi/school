<?php

namespace App\Filament\Resources\StudentProfiles\Actions;

use App\Enums\StudentListColumn;
use App\Enums\StudentListNameLanguage;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Section;
use Filament\Support\Enums\GridDirection;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * "Student List (PDF)" - a class's students with the chosen columns, name
 * language and page orientation. The admin's class page fixes the class with
 * forClass(); the class teacher's page offers a class picker via classOptions().
 * Both lead to the same route, guarded by the `download-class-students` gate.
 */
class DownloadStudentListAction extends Action
{
    protected int|Closure|null $classId = null;

    /** @var array<int, string>|Closure */
    protected array|Closure $classOptions = [];

    public static function getDefaultName(): ?string
    {
        return 'downloadStudentList';
    }

    public function forClass(int|Closure|null $classId): static
    {
        $this->classId = $classId;

        return $this;
    }

    /**
     * @param  array<int, string>|Closure  $options
     */
    public function classOptions(array|Closure $options): static
    {
        $this->classOptions = $options;

        return $this;
    }

    public function getClassId(): ?int
    {
        return $this->evaluate($this->classId) ?: null;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this
            ->label('Student List (PDF)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('info')
            ->schema(fn (): array => [
                Select::make('class_id')
                    ->label('Class')
                    ->options(fn (): array => $this->evaluate($this->classOptions))
                    ->required()
                    ->hidden(fn (): bool => $this->getClassId() !== null),
                Section::make('Columns')
                    ->schema([
                        CheckboxList::make('columns')
                            ->hiddenLabel()
                            ->options(StudentListColumn::options())
                            ->default(StudentListColumn::defaults())
                            ->columns(['default' => 2, 'md' => 3, 'lg' => 4])
                            ->gridDirection(GridDirection::Row)
                            ->bulkToggleable(),
                    ]),
                Section::make('Name')
                    ->schema([
                        Radio::make('name_language')
                            ->hiddenLabel()
                            ->options(StudentListNameLanguage::class)
                            ->default(StudentListNameLanguage::English->value)
                            ->inline()
                            ->inlineLabel(false)
                            ->required(),
                    ]),
                Section::make('Orientation')
                    ->schema([
                        Radio::make('orientation')
                            ->hiddenLabel()
                            ->options([
                                'P' => 'Portrait',
                                'L' => 'Landscape',
                            ])
                            ->default('P')
                            ->inline()
                            ->inlineLabel(false)
                            ->required(),
                    ]),
            ])
            ->modalHeading('Download Student List (PDF)')
            ->modalSubmitActionLabel('Download')
            ->action(fn (array $data, Component $livewire) => $livewire->redirect(route('student-list.class.download', [
                'class' => $this->getClassId() ?? $data['class_id'],
                'columns' => $data['columns'] ?? [],
                'orientation' => $data['orientation'] ?? 'P',
                'name_language' => ($data['name_language'] ?? null) instanceof StudentListNameLanguage
                    ? $data['name_language']->value
                    : ($data['name_language'] ?? StudentListNameLanguage::English->value),
            ])));
    }
}
