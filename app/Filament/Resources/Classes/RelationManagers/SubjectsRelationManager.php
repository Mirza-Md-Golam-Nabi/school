<?php

namespace App\Filament\Resources\Classes\RelationManagers;

use App\Actions\FindSubjectTypeChangeWarningsAction;
use App\Enums\SubjectType;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Group;
use App\Models\Subject;
use App\Support\ClassGroupSubjectDefinitions;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\AttachAction;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DetachAction;
use Filament\Actions\DetachBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

class SubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    /**
     * Edit-এর আগের সিলেবাস সারির ধরন ও subject - সেভের পর সতর্কবার্তার জন্য একই request-এ লাগে।
     *
     * @var array{subject_type: SubjectType, subject_id: int}|null
     */
    private ?array $syllabusRowBeforeEdit = null;

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('subject_id')
                    ->label('Subject')
                    ->options(fn () => Subject::active()->orderBy('name')->get()->pluck('display_name', 'id'))
                    ->searchable()
                    ->preload()
                    ->required()
                    ->rule(self::duplicateSyllabusRowRule()),

                self::subjectTypeSelect(),

                // শুধু has_group = true হলে group field দেখাবে
                Select::make('group_id')
                    ->label('Group')
                    ->placeholder('All Groups (সব গ্রুপের জন্য)')
                    ->options(function (RelationManager $livewire) {
                        $class = $livewire->getOwnerRecord();

                        if (! $class->has_group) {
                            return [];
                        }

                        return Group::query()
                            ->whereHas('classes', fn ($q) => $q->where('classes.id', $class->id))
                            ->pluck('name', 'id');
                    })
                    ->hidden(function (RelationManager $livewire) {
                        return ! $livewire->getOwnerRecord()->has_group;
                    })
                    ->nullable(),
            ])
            ->columns([1]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->allowDuplicates()
            ->recordTitleAttribute('name')
            ->defaultSort(fn (Builder $query): Builder => $this->orderByGroupThenName($query))
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('code')
                    ->searchable(),
                IconColumn::make('has_written')
                    ->boolean(),
                IconColumn::make('has_mcq')
                    ->boolean(),
                IconColumn::make('has_practical')
                    ->boolean(),
                TextColumn::make('group_name')
                    ->label('Group')
                    ->state(function (Subject $record): ?string {
                        $row = self::syllabusRow($record);

                        if ($row->group_id === null) {
                            return $row->subject_type === SubjectType::Compulsory ? 'General' : 'Optional (All Groups)';
                        }

                        return self::groupNames()->get($row->group_id);
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'General' => 'danger',
                        'Optional (All Groups)' => 'warning',
                        default => 'info', // গ্রুপগুলোর নাম থাকলে নীল দেখাবে
                    }),
                TextColumn::make('subject_type')
                    ->label('Type')
                    ->state(fn (Subject $record): ?SubjectType => self::syllabusRow($record)->subject_type)
                    ->badge(),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('deleted_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                // TrashedFilter::make(),
            ])
            ->headerActions([
                $this->mainOptionalCountAction(),
                AttachAction::make()
                    ->label('Assign Subject')
                    ->preloadRecordSelect()
                    ->multiple()
                    ->recordSelectOptionsQuery(fn (Builder $query, AttachAction $action): Builder => $query
                        ->active()
                        ->whereNotIn('subjects.id', $this->assignedSubjectIdsQuery($action->getRawData()['group_id'] ?? null))
                        ->reorder()
                        ->orderBy('subjects.name'))
                    ->extraModalFooterActions(fn (AttachAction $action): array => [
                        $action->makeModalSubmitAction('attachAnother', ['another' => true])
                            ->label(__('filament-actions::attach.single.modal.actions.attach_another.label'))
                            ->keyBindings(['mod+enter']),
                    ])
                    ->schema(fn (AttachAction $action): array => [
                        // Group আগে - বাছাই করা group-এ যে subject আগেই আছে সেটা নিচের তালিকায় আসে না
                        Select::make('group_id')
                            ->label('Group')
                            ->placeholder('All Groups (সব গ্রুপের জন্য)')
                            ->options(function (RelationManager $livewire) {
                                $class = $livewire->getOwnerRecord();
                                if (! $class->has_group) {
                                    return [];
                                }

                                return Group::query()
                                    ->whereHas('classes', fn ($q) => $q->where('classes.id', $class->id))
                                    ->pluck('name', 'id');
                            })
                            ->hidden(fn (RelationManager $livewire) => ! $livewire->getOwnerRecord()->has_group)
                            ->live()
                            ->nullable(),

                        $action->getRecordSelect() // Subject List Dropdown
                            ->label('Subject Name')
                            ->hiddenLabel(false)
                            ->rule(self::duplicateSyllabusRowRule()),

                        self::subjectTypeSelect(),
                    ]),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->modalWidth('md')
                    ->before(function (Subject $record): void {
                        $row = self::syllabusRow($record);
                        $this->syllabusRowBeforeEdit = ['subject_type' => $row->subject_type, 'subject_id' => (int) $row->subject_id];
                    })
                    ->after(fn (array $data) => $this->warnAboutSubjectTypeChange($data)),
                DetachAction::make()
                    ->label('Remove')
                    ->modalHeading(fn (Subject $record): string => "Remove  {$record->name}")
                    ->modalSubmitActionLabel('Remove'),
                // ForceDeleteAction::make(),
                // RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DetachBulkAction::make()
                        ->label('Remove')
                        ->action(function (DetachBulkAction $action, iterable $records): void {
                            $this->removeSyllabusRows($records);
                            $action->success();
                        }),
                    // ForceDeleteBulkAction::make(),
                    // RestoreBulkAction::make(),
                ]),
            ]);
        /*

            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
                */
    }

    /**
     * Subject-এর ধরন: Compulsory, Main or 4th, Main only, 4th only। "All Groups"
     * (group খালি) subject কখনো main তালিকায় আসে না, তাই সেখানে "Main only"
     * দেওয়া যায় না।
     */
    private static function subjectTypeSelect(): Select
    {
        return Select::make('subject_type')
            ->label('Subject Type')
            ->options(SubjectType::class)
            ->required()
            ->default(SubjectType::Compulsory)
            ->helperText('Main or 4th: student main বা 4th যেকোনোটা হিসেবে নিতে পারে। Main only / 4th only: শুধু সেই তালিকায় আসে।')
            ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                $type = $value instanceof SubjectType ? $value : SubjectType::tryFrom((string) $value);

                if ($type === SubjectType::MainOnly && blank($get('group_id'))) {
                    $fail('"Main only" subject-এর জন্য একটা group বেছে নিন - All Groups subject শুধু 4th subject হিসেবে নেওয়া যায়।');
                }

                if ($type !== null && $type !== SubjectType::Compulsory) {
                    $papers = Subject::query()
                        ->whereKey(Arr::wrap($get('recordId') ?? $get('subject_id')))
                        ->whereNotNull('parent_subject_id')
                        ->with('parent')
                        ->get();

                    if ($papers->isNotEmpty()) {
                        $fail(self::optionalPaperMessage($papers));
                    }
                }
            });
    }

    /**
     * ধরন বদলের পর যে student-দের বাছাই ঠিক করে দিতে হবে, তাদের সংখ্যাসহ সতর্কবার্তা।
     * সেভ আটকানো হয় না।
     *
     * @param  array<string, mixed>  $data
     */
    private function warnAboutSubjectTypeChange(array $data): void
    {
        $oldType = $this->syllabusRowBeforeEdit['subject_type'] ?? null;
        $subject = Subject::withTrashed()->find($this->syllabusRowBeforeEdit['subject_id'] ?? null);
        $newType = $data['subject_type'] instanceof SubjectType ? $data['subject_type'] : SubjectType::tryFrom((string) $data['subject_type']);

        if ($oldType === null || $newType === null || $subject === null) {
            return;
        }

        $groupId = filled($data['group_id'] ?? null) ? (int) $data['group_id'] : null;

        $warnings = app(FindSubjectTypeChangeWarningsAction::class)
            ->handle((int) $this->getOwnerRecord()->getKey(), $groupId, $subject, $oldType, $newType);

        if ($warnings === []) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('শিক্ষার্থীদের বিষয় বাছাই ঠিক করে দিন')
            ->body(new HtmlString(collect($warnings)->map(fn (string $warning): string => e($warning))->implode('<br><br>')))
            ->persistent()
            ->send();
    }

    /**
     * Bulk Remove - Filament-এর নিজের bulk detach allowDuplicates()-এ pivot পায় না,
     * তাই প্রতিটা সারির class + group + subject (একসাথে unique) দিয়ে row মোছা হয়।
     *
     * @param  iterable<Subject>  $records
     */
    private function removeSyllabusRows(iterable $records): void
    {
        foreach ($records as $record) {
            ClassGroupSubject::query()
                ->where('class_id', $this->getOwnerRecord()->getKey())
                ->where('subject_id', $record->getAttribute('subject_id'))
                ->where('group_id', $record->getAttribute('group_id'))
                ->get()
                ->each(fn (ClassGroupSubject $row) => $row->delete());
        }
    }

    /**
     * Table-এর একটা সারির সিলেবাস row। একই subject দুটো group-এ থাকতে পারে বলে
     * table allowDuplicates() - তখন তালিকার সারিতে pivot relation থাকে না, pivot-এর
     * কলামগুলো (id, group_id, subject_type) সরাসরি record-এ আসে। Edit / Remove-এর
     * জন্য খোঁজা একক record-এ pivot থাকে।
     */
    private static function syllabusRow(Subject $record): ClassGroupSubject
    {
        $pivot = $record->getRelationValue('pivot');

        if ($pivot instanceof ClassGroupSubject) {
            return $pivot;
        }

        return (new ClassGroupSubject)->forceFill(Arr::only($record->getAttributes(), ['id', 'class_id', 'group_id', 'subject_id', 'subject_type']));
    }

    /**
     * এই ক্লাসের এই group-এ (null = All Groups / group ছাড়া ক্লাস) যে subject-গুলো
     * আগেই আছে - Assign Subject-এর তালিকা থেকে বাদ যায়। অন্য group-এ থাকা subject
     * বাদ যায় না, কারণ একই subject আলাদা group-এ আলাদা সারি হিসেবে থাকতে পারে।
     *
     * @return Builder<ClassGroupSubject>
     */
    private function assignedSubjectIdsQuery(mixed $groupId): Builder
    {
        return ClassGroupSubject::query()
            ->select('subject_id')
            ->where('class_id', $this->getOwnerRecord()->getKey())
            ->where('group_id', filled($groupId) ? (int) $groupId : null);
    }

    /**
     * @return Collection<int, string>
     */
    private static function groupNames(): Collection
    {
        return once(fn (): Collection => Group::withTrashed()->pluck('name', 'id')->toBase());
    }

    /**
     * একই ক্লাসে একই subject একই group-এ (বা দুবার All Groups হিসেবে) দুবার থাকতে
     * পারে না। Assign Subject-এ (recordId) ও Edit-এ (subject_id, নিজের সারি বাদে) খাটে।
     */
    private static function duplicateSyllabusRowRule(): Closure
    {
        return fn (Get $get, RelationManager $livewire, ?Model $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $livewire, $record): void {
            $groupId = filled($get('group_id')) ? (int) $get('group_id') : null;
            $ownRowId = $record instanceof Subject ? self::syllabusRow($record)->getKey() : null;

            $existing = ClassGroupSubject::query()
                ->where('class_id', $livewire->getOwnerRecord()->getKey())
                ->whereIn('subject_id', array_filter(Arr::wrap($value)))
                ->where('group_id', $groupId)
                ->when($ownRowId, fn (Builder $query) => $query->whereKeyNot($ownRowId))
                ->with('subject')
                ->get();

            if ($existing->isEmpty()) {
                return;
            }

            $where = $groupId === null ? 'All Groups হিসেবে' : '"'.(self::groupNames()->get($groupId) ?? '-').'" group-এ';

            $fail(sprintf('%s এই ক্লাসে %s আগেই যোগ করা আছে - সেই সারিটা Edit করুন।', $existing->map(fn (ClassGroupSubject $row): string => $row->subject?->display_name ?? '-')->implode(', '), $where));
        };
    }

    /**
     * পত্রকে (Biology 1st Paper) Main/4th হিসেবে যোগ করা যায় না - student শুধু
     * মূল বিষয় (Biology) বাছে, তার পত্রগুলো নিজে থেকেই পায়।
     *
     * @param  Collection<int, Subject>  $papers
     */
    private static function optionalPaperMessage(Collection $papers): string
    {
        $mainSubjects = $papers
            ->map(fn (Subject $paper): string => $paper->parent?->display_name ?? '-')
            ->unique()
            ->implode(', ');

        return sprintf(
            '%s পত্র - পত্রকে শুধু Compulsory হিসেবে যোগ করা যায়। Main বা 4th subject হিসেবে মূল বিষয় (%s) যোগ করুন, তার পত্রগুলো নিজে থেকেই পাওয়া যাবে।',
            $papers->map(fn (Subject $paper): string => $paper->display_name)->implode(', '),
            $mainSubjects,
        );
    }

    /**
     * প্রতিটা group-এ একজন student optional pool থেকে কয়টা main optional
     * subject নেবে (যেমন HSC Science ১, Business Studies ০, Humanities ৩)। সংখ্যা না
     * মিললে student form-এ শুধু সতর্ক করা হয়, সেভ আটকানো হয় না।
     */
    private function mainOptionalCountAction(): Action
    {
        return Action::make('mainOptionalCount')
            ->label('Main Subject Count')
            ->icon(Heroicon::OutlinedAdjustmentsHorizontal)
            ->color('gray')
            ->visible(fn (): bool => (bool) $this->getOwnerRecord()->has_group && $this->classGroups()->isNotEmpty())
            ->modalHeading('Main Optional Subject Count')
            ->modalDescription('প্রতিটা group-এর student optional subject থেকে কয়টা main subject নেবে। Additional (4th) subject সবসময় ১টা। ০ দিলে main subject বাছাইয়ের ঘর দেখাবে না।')
            ->modalWidth('md')
            ->fillForm(fn (): array => [
                'counts' => $this->classGroups()->mapWithKeys(fn (ClassGroup $classGroup): array => [
                    $classGroup->group_id => $classGroup->main_optional_count,
                ])->all(),
            ])
            ->schema(fn (): array => $this->classGroups()
                ->map(fn (ClassGroup $classGroup): TextInput => TextInput::make("counts.{$classGroup->group_id}")
                    ->label($classGroup->group?->name ?? "Group #{$classGroup->group_id}")
                    ->integer()
                    ->minValue(0)
                    ->maxValue(10)
                    ->required())
                ->all())
            ->action(function (array $data): void {
                foreach ($this->classGroups() as $classGroup) {
                    $classGroup->update([
                        'main_optional_count' => (int) ($data['counts'][$classGroup->group_id] ?? $classGroup->main_optional_count),
                    ]);
                }
            })
            ->successNotificationTitle('Main subject count saved');
    }

    /**
     * @return Collection<int, ClassGroup>
     */
    private function classGroups(): Collection
    {
        return ClassGroup::query()
            ->where('class_id', $this->getOwnerRecord()->getKey())
            ->with('group')
            ->get()
            ->sortBy(function (ClassGroup $classGroup): int {
                $position = array_search($classGroup->group?->name, ClassGroupSubjectDefinitions::SECONDARY_GROUPS, true);

                return $position === false ? count(ClassGroupSubjectDefinitions::SECONDARY_GROUPS) : $position;
            })
            ->values()
            ->toBase();
    }

    /**
     * General (no group) subjects first, then Science, Business Studies, Humanities
     * (any other group after them), each block sorted by subject name.
     */
    private function orderByGroupThenName(Builder $query): Builder
    {
        $groupNames = ClassGroupSubjectDefinitions::SECONDARY_GROUPS;

        $cases = collect($groupNames)
            ->keys()
            ->map(fn (int $position): string => "when ? then {$position}")
            ->implode(' ');

        $groupPosition = Group::query()
            ->withTrashed()
            ->selectRaw("case name {$cases} else ".count($groupNames).' end', $groupNames)
            ->whereColumn('groups.id', 'class_group_subject.group_id');

        return $query
            ->orderByRaw('class_group_subject.group_id is not null')
            ->orderBy($groupPosition)
            ->orderBy('class_group_subject.group_id')
            ->orderBy('subjects.name');
    }
}
