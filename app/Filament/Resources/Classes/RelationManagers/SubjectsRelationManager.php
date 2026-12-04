<?php

namespace App\Filament\Resources\Classes\RelationManagers;

use App\Enums\SubjectType;
use App\Models\ClassGroup;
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
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class SubjectsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjects';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('subject_id')
                    ->label('Subject')
                    ->options(fn () => Subject::active()->orderBy('name')->get()->pluck('display_name', 'id'))
                    ->searchable()
                    ->preload()
                    ->required(),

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
            ->recordTitleAttribute('name')
            ->defaultSort(fn (Builder $query): Builder => $this->orderByGroupThenName($query))
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('code')
                    ->searchable(),
                IconColumn::make('has_mcq')
                    ->boolean(),
                IconColumn::make('has_written')
                    ->boolean(),
                IconColumn::make('has_practical')
                    ->boolean(),
                TextColumn::make('group_name')
                    ->label('Group')
                    ->state(function ($record) {
                        // $record এখানে 'Subject' মডেল, যার সাথে 'pivot' অবজেক্টটি আছে।
                        $pivot = $record->pivot;

                        // চেক করুন পিভোট ডাটা লোড হয়েছে কিনা
                        if (! $pivot) {
                            return '-';
                        }

                        // যদি group_id নাল হয়
                        if (is_null($pivot->group_id)) {
                            return $pivot->subject_type === SubjectType::Compulsory ? 'General' : 'Optional (All Groups)';
                        }

                        return $pivot->group?->name;
                    })
                    ->badge()
                    ->color(fn ($state) => match ($state) {
                        'General' => 'danger',
                        'Optional (All Groups)' => 'warning',
                        default => 'info', // গ্রুপগুলোর নাম থাকলে নীল দেখাবে
                    }),
                TextColumn::make('subject_type')
                    ->label('Type')
                    ->state(fn ($record): ?SubjectType => $record->pivot?->subject_type)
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
                    ->recordSelectOptionsQuery(fn ($query) => $query->active()->reorder()->orderBy('subjects.name'))
                    ->schema(fn (AttachAction $action): array => [
                        $action->getRecordSelect() // Subject List Dropdown
                            ->label('Subject Name')
                            ->hiddenLabel(false),

                        self::subjectTypeSelect(),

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
                            ->nullable(),
                    ]),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->modalWidth('md'),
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
                        ->label('Remove'),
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
     * subject নেবে (যেমন HSC Science ১, Commerce ০, Humanities ৩)। সংখ্যা না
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
     * General (no group) subjects first, then Science, Commerce, Humanities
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
