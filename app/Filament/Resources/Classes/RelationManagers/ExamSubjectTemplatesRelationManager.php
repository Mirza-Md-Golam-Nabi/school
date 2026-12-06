<?php

namespace App\Filament\Resources\Classes\RelationManagers;

use App\Actions\CopyExamSubjectTemplatesAction;
use App\Filament\Resources\Concerns\ExamSubjectMarksFields;
use App\Filament\Resources\Concerns\SubjectCopyPreview;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectTemplate;
use App\Models\ExamType;
use App\Models\ResultRule;
use App\Models\Subject;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The class's default subject configs per exam type (Class Test, Half
 * Yearly, Yearly ...): which subjects each exam has, and their marks. Copied
 * onto an exam when it is created; an exam made earlier changes only when
 * "Apply Class Default" is pressed on it.
 */
class ExamSubjectTemplatesRelationManager extends RelationManager
{
    protected static string $relationship = 'examSubjectTemplates';

    protected static ?string $title = 'Default Subject Configs';

    public function form(Schema $schema): Schema
    {
        /** @var Classes $class */
        $class = $this->getOwnerRecord();

        $subjectOptions = Subject::taughtInClass($class->id)
            ->ordered()
            ->get()
            ->pluck('display_name', 'id')
            ->all();

        // The class's rules whose results an exam type's marks feed (e.g. a
        // Tutorial feeding both Half Yearly and Yearly), by name.
        $fedResultNames = fn (Get $get): string => filled($get('exam_type_id'))
            ? ResultRule::fedByExamType($class->id, (int) $get('exam_type_id'))
                ->map(fn (ResultRule $rule): ?string => $rule->targetExamType?->name)
                ->filter()
                ->unique()
                ->implode(', ')
            : '';

        return $schema
            ->columns(1)
            ->components([
                Select::make('exam_type_id')
                    ->label('Exam Type')
                    ->options(fn (): array => self::examTypeOptions())
                    ->default(fn (): ?int => ($this->getTableFilterState('exam_type_id')['value'] ?? null) ?: null)
                    ->searchable()
                    ->live()
                    ->required(),

                Select::make('subject_id')
                    ->label('Subject')
                    ->options(fn (Get $get, ?ExamSubjectTemplate $record): array => array_diff_key(
                        $subjectOptions,
                        array_flip(self::templatedSubjectIds($class->id, (int) $get('exam_type_id'), $record?->id)),
                    ))
                    ->searchable()
                    ->live()
                    ->required()
                    ->rules([
                        fn (Get $get, ?ExamSubjectTemplate $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($class, $get, $record): void {
                            $subjectIds = self::templatedSubjectIds($class->id, (int) $get('exam_type_id'), $record?->id);

                            if (in_array((int) $value, $subjectIds, true)) {
                                $fail('এই পরীক্ষার ধরনে এই বিষয় আগেই আছে।');

                                return;
                            }

                            $problem = Subject::find($value)?->paperConflictAmong($subjectIds);

                            if ($problem) {
                                $fail("এই পরীক্ষার ধরনে {$problem}");
                            }
                        },
                    ])
                    ->afterStateUpdated(fn (Set $set, Get $get) => ExamSubjectMarksFields::turnOnSubjectParts($set, $get)),

                ...ExamSubjectMarksFields::form(
                    fn (Get $get): bool => $fedResultNames($get) !== '',
                    fn (Get $get): string => "এই subject-এর মার্কস কি {$fedResultNames($get)}-এর রেজাল্টে যোগ হবে?",
                ),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description('প্রতিটা পরীক্ষার ধরনে (Class Test, Half Yearly, Yearly ...) কোন বিষয়ে কত নম্বর, তা এখানে একবার ঠিক করে রাখুন। এই ক্লাসে নতুন পরীক্ষা তৈরি করলে তার ধরনের বিষয়গুলো নিজে থেকেই পরীক্ষার Subject Configs-এ বসে যাবে। এখানে পরে বদলালে আগে তৈরি পরীক্ষা বদলায় না - সেই পরীক্ষার Subject Configs-এ "Apply Class Default" চাপলে বদলায়।')
            ->recordTitle(fn (ExamSubjectTemplate $record): string => "{$record->examType?->name} - {$record->subject?->display_name}")
            ->defaultGroup(
                Group::make('examType.name')
                    ->label('Exam Type')
                    ->collapsible()
                    ->orderQueryUsing(fn (Builder $query, string $direction): Builder => $query->orderBy('exam_type_id', $direction)->orderedBySubject()),
            )
            ->columns([
                TextColumn::make('subject.name')
                    ->label('Subject')
                    ->formatStateUsing(fn (ExamSubjectTemplate $record): ?string => $record->subject?->display_name)
                    ->description(fn (ExamSubjectTemplate $record): ?string => filled($record->subject_name) || filled($record->subject_name_bn)
                        ? 'পরীক্ষায়: '.collect([$record->subject_name, $record->subject_name_bn])->filter()->implode(' / ')
                        : null)
                    ->searchable(),

                ...ExamSubjectMarksFields::columns(),
                ...ExamSubjectMarksFields::partPassColumns(),
            ])
            ->filters([
                SelectFilter::make('exam_type_id')
                    ->label('Exam Type')
                    ->options(fn (): array => self::examTypeOptions()),
            ])
            ->headerActions([
                self::copyFromExamAction(),
                self::copyFromClassAction(),

                CreateAction::make()
                    ->label('Add Subject')
                    ->modalHeading('Default Subject Config যোগ করুন')
                    ->modalWidth(Width::Large),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton()
                    ->modalWidth(Width::Large)
                    ->mutateRecordDataUsing(fn (array $data): array => ExamSubjectMarksFields::fillPartsApplicable($data)),
                DeleteAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->with('examType', 'subject'))
            ->paginated(false)
            ->emptyStateHeading('কোনো Default Subject Config নেই')
            ->emptyStateDescription('Add Subject চেপে একটা একটা করে যোগ করুন, অথবা আগের কোনো পরীক্ষা বা অন্য ক্লাস থেকে কপি করুন।');
    }

    /**
     * An exam already set up - of this class or any other - whose subject
     * configs become this class's defaults for the exam's type.
     */
    private function copyFromExamAction(): Action
    {
        $classId = (int) $this->getOwnerRecord()->id;

        $preview = new SubjectCopyPreview(
            function (Get $get) use ($classId): ?Collection {
                $exam = filled($get('exam_id')) ? Exam::find($get('exam_id')) : null;

                return $exam === null ? null : app(CopyExamSubjectTemplatesAction::class)->planFromExam($exam, $classId);
            },
            ['exam_id'],
        );

        return Action::make('copyFromExam')
            ->label('Copy From Exam')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->modalHeading('পরীক্ষা থেকে কপি')
            ->modalDescription('এই ক্লাসের বা অন্য যেকোনো ক্লাসের পরীক্ষার বিষয় ও নম্বর এই ক্লাসের ওই পরীক্ষার ধরনের ডিফল্ট হবে। ডিফল্টে কোনো বিষয় আগে থেকে থাকলে তার নম্বর পরীক্ষার মতো হয়ে যাবে। এই ক্লাসে পড়ানো হয় না এমন বিষয় বাদ যাবে।')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Copy')
            ->fillForm(['source_class_id' => $classId])
            ->schema([
                Select::make('source_class_id')
                    ->label('From Class')
                    ->options(fn (): array => Classes::query()->orderBy('order')->pluck('name', 'id')->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('exam_id', null);
                        $set('subject_ids', []);
                    })
                    ->required(),

                Select::make('exam_id')
                    ->label('Exam')
                    ->options(fn (Get $get): array => filled($get('source_class_id')) ? SubjectCopyPreview::examOptions((int) $get('source_class_id')) : [])
                    ->helperText(fn (Get $get): ?string => filled($get('source_class_id')) && SubjectCopyPreview::examOptions((int) $get('source_class_id')) === []
                        ? 'এই ক্লাসে Subject Configs আছে এমন কোনো পরীক্ষা নেই।'
                        : null)
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $preview->selectAll($get, $set))
                    ->required(),

                ...$preview->components(),
            ])
            ->action(function (array $data) use ($classId): void {
                $exam = Exam::query()->findOrFail($data['exam_id']);

                self::notifyCopied(app(CopyExamSubjectTemplatesAction::class)->fromExam(
                    $exam,
                    $classId,
                    self::tickedSubjectIds($data),
                ));
            });
    }

    /**
     * Another class's defaults (Class 6 → Class 7), or another exam type's
     * of this class (Half Yearly → Yearly). Every class is listed - one
     * without defaults says so, pointing to Copy From Exam instead.
     */
    private function copyFromClassAction(): Action
    {
        $classId = (int) $this->getOwnerRecord()->id;

        $preview = new SubjectCopyPreview(
            function (Get $get) use ($classId): ?Collection {
                [$sourceClassId, $sourceExamTypeId, $examTypeId] = [(int) $get('source_class_id'), (int) $get('source_exam_type_id'), (int) $get('exam_type_id')];

                if ($sourceClassId === 0 || $sourceExamTypeId === 0 || $examTypeId === 0 || ($sourceClassId === $classId && $sourceExamTypeId === $examTypeId)) {
                    return null;
                }

                return app(CopyExamSubjectTemplatesAction::class)->planFromTemplates($sourceClassId, $sourceExamTypeId, $classId, $examTypeId);
            },
            ['source_class_id', 'source_exam_type_id', 'exam_type_id'],
        );

        return Action::make('copyFromClass')
            ->label('Copy From Class')
            ->icon(Heroicon::OutlinedSquare2Stack)
            ->color('gray')
            ->modalHeading('অন্য ক্লাস বা পরীক্ষার ধরন থেকে কপি')
            ->modalDescription('যে ক্লাসের যে পরীক্ষার ধরনের ডিফল্ট আছে, সেটা এই ক্লাসের বাছাই করা পরীক্ষার ধরনে কপি হবে। একই ক্লাস বেছে এক ধরন থেকে আরেক ধরনেও কপি করা যায় (যেমন: Half Yearly → Yearly)। এই ক্লাসে পড়ানো হয় না এমন বিষয় বাদ যাবে।')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Copy')
            ->fillForm(['source_class_id' => $classId])
            ->schema([
                Select::make('source_class_id')
                    ->label('From Class')
                    ->options(fn (): array => self::classOptionsWithDefaults())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('source_exam_type_id', null);
                        $set('subject_ids', []);
                    })
                    ->required(),

                Select::make('source_exam_type_id')
                    ->label('From Exam Type')
                    ->options(fn (Get $get): array => ExamType::query()
                        ->whereIn('id', ExamSubjectTemplate::where('class_id', (int) $get('source_class_id'))->select('exam_type_id'))
                        ->pluck('name', 'id')
                        ->all())
                    ->helperText(fn (Get $get): ?string => filled($get('source_class_id')) && ! ExamSubjectTemplate::where('class_id', (int) $get('source_class_id'))->exists()
                        ? 'এই ক্লাসে কোনো Default Subject Config নেই। ওই ক্লাসের কোনো পরীক্ষা থেকে কপি করতে "Copy From Exam" ব্যবহার করুন।'
                        : null)
                    ->live()
                    ->afterStateUpdated(function (Get $get, Set $set, mixed $state) use ($preview): void {
                        $set('exam_type_id', $state);
                        $preview->selectAll($get, $set);
                    })
                    ->required(),

                Select::make('exam_type_id')
                    ->label('To Exam Type (এই ক্লাসে)')
                    ->options(fn (): array => self::examTypeOptions())
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $preview->selectAll($get, $set))
                    ->required()
                    ->rules([
                        fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $classId): void {
                            if ((int) $get('source_class_id') === $classId && (int) $get('source_exam_type_id') === (int) $value) {
                                $fail('একই ক্লাসের একই পরীক্ষার ধরনে কপি করা যায় না।');
                            }
                        },
                    ]),

                ...$preview->components(),
            ])
            ->action(fn (array $data) => self::notifyCopied(app(CopyExamSubjectTemplatesAction::class)->fromTemplates(
                (int) $data['source_class_id'],
                (int) $data['source_exam_type_id'],
                $classId,
                (int) $data['exam_type_id'],
                self::tickedSubjectIds($data),
            )));
    }

    /**
     * Every class, a class without any default marked so - picking it shows
     * where to copy from instead.
     *
     * @return array<int, string>
     */
    private static function classOptionsWithDefaults(): array
    {
        $classIdsWithDefaults = ExamSubjectTemplate::query()->distinct()->pluck('class_id')->map(fn (mixed $id): int => (int) $id);

        return Classes::query()
            ->orderBy('order')
            ->get(['id', 'name'])
            ->mapWithKeys(fn (Classes $class): array => [
                $class->id => $classIdsWithDefaults->contains((int) $class->id) ? $class->name : "{$class->name} (Default নেই)",
            ])
            ->all();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<int>
     */
    private static function tickedSubjectIds(array $data): array
    {
        return array_values(array_map('intval', (array) ($data['subject_ids'] ?? [])));
    }

    /**
     * @param  array{copied: int, skipped: list<string>}  $summary
     */
    private static function notifyCopied(array $summary): void
    {
        Notification::make()
            ->title("{$summary['copied']}টা বিষয় কপি হয়েছে।")
            ->body($summary['skipped'] === []
                ? null
                : 'এই ক্লাসে পড়ানো হয় না, বা এর মূল বিষয় / পত্র আগেই আছে বলে বাদ গেছে: '.implode(', ', $summary['skipped']).'।')
            ->status($summary['skipped'] === [] ? 'success' : 'warning')
            ->send();
    }

    /**
     * @return array<int, string>
     */
    private static function examTypeOptions(): array
    {
        return ExamType::query()->orderBy('id')->pluck('name', 'id')->all();
    }

    /**
     * Subjects that already have a default in this class's exam type,
     * leaving out the one being edited.
     *
     * @return array<int, int>
     */
    private static function templatedSubjectIds(int $classId, int $examTypeId, ?int $exceptTemplateId = null): array
    {
        return ExamSubjectTemplate::query()
            ->where('class_id', $classId)
            ->where('exam_type_id', $examTypeId)
            ->when($exceptTemplateId, fn (Builder $query) => $query->whereKeyNot($exceptTemplateId))
            ->pluck('subject_id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }
}
