<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use App\Actions\ApplyExamSubjectTemplatesAction;
use App\Actions\CopyExamSubjectConfigsAction;
use App\Enums\ExamNotificationAudience;
use App\Enums\ExamNotificationKind;
use App\Filament\Pages\EnterStudentMarks;
use App\Filament\Resources\Concerns\ExamSubjectMarksFields;
use App\Filament\Resources\Concerns\SubjectCopyPreview;
use App\Filament\Resources\Exams\Actions\ExamNotificationActions;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamNotificationBatch;
use App\Models\ExamSubjectConfig;
use App\Models\ResultRule;
use App\Models\Subject;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;

class SubjectConfigsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjectConfigs';

    /**
     * @var EloquentCollection<int, ExamNotificationBatch>|null
     */
    private ?EloquentCollection $subjectMarksBatches = null;

    public function form(Schema $schema): Schema
    {
        $exam = $this->getOwnerRecord();
        $classId = $exam->class_id;

        $subjectOptions = Subject::taughtInClass($classId)
            ->ordered()
            ->get()
            ->pluck('display_name', 'id')
            ->toArray();

        // The rule making this exam's result, and the rules (e.g. Half Yearly
        // and Yearly) whose results this exam's marks feed.
        $resultRule = ResultRule::forExam($exam)?->load('components.examType');
        $fedResultNames = ResultRule::fedByExamType($classId, (int) $exam->exam_type_id)
            ->map(fn (ResultRule $rule): ?string => $rule->targetExamType?->name)
            ->filter()
            ->unique()
            ->implode(', ');

        return $schema
            ->columns(1)
            ->components([
                Select::make('subject_id')
                    ->label('Subject')
                    ->options(fn (?ExamSubjectConfig $record): array => array_diff_key(
                        $subjectOptions,
                        array_flip(self::configuredSubjectIds($exam->id, exceptConfigId: $record?->id)),
                    ))
                    ->searchable()
                    ->live()
                    ->required()
                    ->rules([
                        fn (?ExamSubjectConfig $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($exam, $record): void {
                            $problem = self::paperConflict($exam->id, (int) $value, $record?->id);

                            if ($problem) {
                                $fail($problem);
                            }
                        },
                    ])
                    ->afterStateUpdated(fn (Set $set, Get $get) => ExamSubjectMarksFields::turnOnSubjectParts($set, $get)),

                ...ExamSubjectMarksFields::form(
                    $fedResultNames !== '',
                    "এই subject-এর মার্কস কি {$fedResultNames}-এর রেজাল্টে যোগ হবে?",
                ),

                TextEntry::make('result_rule_info')
                    ->label('Result')
                    ->state(fn (): string => $resultRule
                        ? "{$resultRule->resolvedFullMarks()} মার্কে: {$resultRule->componentsSummary()}"
                        : '')
                    ->visible($resultRule !== null),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('subject_id')
            ->recordUrl(fn (ExamSubjectConfig $record): ?string => ! self::isAdminPanel() && self::canEnterMarks($record)
                ? self::resolveEnterMarksUrl($record)
                : null)
            ->columns([
                TextColumn::make('subject.name')
                    ->label('Subject')
                    ->formatStateUsing(fn ($record) => $record->subject?->display_name)
                    ->description(fn (ExamSubjectConfig $record): ?string => filled($record->subject_name) || filled($record->subject_name_bn)
                        ? 'এই পরীক্ষায়: '.collect([$record->subject_name, $record->subject_name_bn])->filter()->implode(' / ')
                        : null)
                    ->searchable(),

                ...ExamSubjectMarksFields::columns(),

                TextColumn::make('marks_last_sent_at')
                    ->label('Marks Sent')
                    ->state(fn (ExamSubjectConfig $record): ?string => $this->marksLastSentAt($record))
                    ->placeholder('-')
                    ->visible(fn (): bool => ExamNotificationActions::canSend())
                    ->toggleable(),

                ...ExamSubjectMarksFields::partPassColumns(),
            ])
            ->filters([
                TrashedFilter::make()
                    ->visible(fn (): bool => self::isAdminPanel()),
            ])
            ->headerActions([
                ExamNotificationActions::sendSeveralSubjectMarks($this->getOwnerRecord()),

                Action::make('applyClassDefault')
                    ->label('Apply Class Default')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->color('gray')
                    ->visible(fn (): bool => self::isAdminPanel() && ! $this->getOwnerRecord()->is_published)
                    ->requiresConfirmation()
                    ->modalHeading('ক্লাসের ডিফল্ট Subject Configs বসাবেন?')
                    ->modalDescription('Classes → Default Subject Configs-এ এই পরীক্ষার ধরনের জন্য যা ঠিক করা আছে, সেটাই বসবে: যে বিষয় এই পরীক্ষায় নেই সেটা যোগ হবে (মুছে ফেলা বিষয়ও ফিরে আসবে), আর যে বিষয় আছে তার নম্বর ডিফল্টের মতো হবে। যে বিষয়ে মার্কস দেওয়া হয়ে গেছে সেটা বদলাবে না। ডিফল্টে নেই এমন বিষয় যেমন আছে তেমনই থাকবে।')
                    ->action(function (): void {
                        $summary = app(ApplyExamSubjectTemplatesAction::class)->handle($this->getOwnerRecord());

                        self::notifyClassDefaultApplied($summary);
                    }),

                $this->copyFromExamAction(),

                CreateAction::make()
                    ->modalWidth(Width::Large)
                    ->createAnother(false)
                    ->visible(fn (): bool => self::isAdminPanel()),
            ])
            ->recordActions([
                Action::make('enterMarks')
                    ->label('Enter Marks')
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->color('info')
                    ->iconButton()
                    ->visible(fn (ExamSubjectConfig $record): bool => self::canEnterMarks($record))
                    ->url(fn (ExamSubjectConfig $record): string => self::resolveEnterMarksUrl($record)),

                ExamNotificationActions::sendSubjectMarks($this->getOwnerRecord()),

                EditAction::make()
                    ->modalWidth(Width::Large)
                    ->iconButton()
                    ->after(function (ExamSubjectConfig $record): void {
                        if ($record->wasChanged(['subject_name', 'subject_name_bn'])) {
                            Notification::make()
                                ->title('সাবজেক্টের নাম বদলেছে')
                                ->body('এই পরীক্ষার আগে তৈরি marksheet ও admit card PDF নতুন নামে আবার Generate করুন।')
                                ->warning()
                                ->send();
                        }
                    })
                    ->mutateRecordDataUsing(fn (array $data): array => ExamSubjectMarksFields::fillPartsApplicable($data)),

                DeleteAction::make()
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->visible(fn (): bool => self::isAdminPanel()),
                    RestoreBulkAction::make()
                        ->visible(fn (): bool => self::isAdminPanel()),
                    ForceDeleteBulkAction::make()
                        ->visible(fn (): bool => self::isAdminPanel()),
                ]),
            ])
            ->modifyQueryUsing(
                fn (Builder $query) => $query
                    ->with('exam')
                    ->withoutGlobalScopes([SoftDeletingScope::class])
            )
            ->paginated(false);
    }

    /**
     * Another exam's subject configs - of this class or any other - copied
     * onto this exam, with a preview of what each subject would do.
     */
    private function copyFromExamAction(): Action
    {
        /** @var Exam $exam */
        $exam = $this->getOwnerRecord();

        $preview = new SubjectCopyPreview(
            function (Get $get) use ($exam): ?Collection {
                $source = filled($get('source_exam_id')) ? Exam::find($get('source_exam_id')) : null;

                return $source === null || $source->is($exam)
                    ? null
                    : app(CopyExamSubjectConfigsAction::class)->plan($source, $exam, (bool) $get('update_existing'));
            },
            ['source_exam_id', 'update_existing'],
        );

        return Action::make('copyFromExam')
            ->label('Copy From Exam')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->visible(fn (): bool => self::isAdminPanel() && ! $exam->is_published)
            ->modalHeading('অন্য পরীক্ষা থেকে Subject Configs কপি')
            ->modalDescription('যেকোনো ক্লাসের যেকোনো পরীক্ষার বিষয় ও নম্বর এই পরীক্ষায় কপি করা যায়। নিচে প্রতিটা বিষয়ের পাশে দেখাবে কপি করলে কী হবে। যে বিষয়ে মার্কস দেওয়া হয়ে গেছে সেটা বদলাবে না, আর এই ক্লাসে পড়ানো হয় না এমন বিষয় বাদ যাবে।')
            ->modalWidth(Width::TwoExtraLarge)
            ->modalSubmitActionLabel('Copy')
            ->fillForm(['source_class_id' => $exam->class_id, 'update_existing' => true])
            ->schema([
                Select::make('source_class_id')
                    ->label('From Class')
                    ->options(fn (): array => Classes::query()->orderBy('order')->pluck('name', 'id')->all())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('source_exam_id', null);
                        $set('subject_ids', []);
                    })
                    ->required(),

                Select::make('source_exam_id')
                    ->label('From Exam')
                    ->options(fn (Get $get): array => filled($get('source_class_id'))
                        ? SubjectCopyPreview::examOptions((int) $get('source_class_id'), exceptExamId: $exam->id)
                        : [])
                    ->helperText(fn (Get $get): ?string => filled($get('source_class_id')) && SubjectCopyPreview::examOptions((int) $get('source_class_id'), exceptExamId: $exam->id) === []
                        ? 'এই ক্লাসে Subject Configs আছে এমন অন্য কোনো পরীক্ষা নেই।'
                        : null)
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $preview->selectAll($get, $set))
                    ->required(),

                Toggle::make('update_existing')
                    ->label('এই পরীক্ষায় আগে থেকে থাকা বিষয়ের নম্বরও বদলাও')
                    ->helperText('বন্ধ রাখলে শুধু নতুন বিষয় যোগ হবে, আগের বিষয়গুলো যেমন আছে তেমন থাকবে।')
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => $preview->selectAll($get, $set)),

                ...$preview->components(),
            ])
            ->action(function (array $data) use ($exam): void {
                $source = Exam::query()->whereKeyNot($exam->id)->findOrFail($data['source_exam_id']);

                $summary = app(CopyExamSubjectConfigsAction::class)->handle(
                    $source,
                    $exam,
                    array_map('intval', (array) ($data['subject_ids'] ?? [])),
                    (bool) ($data['update_existing'] ?? true),
                );

                Notification::make()
                    ->title("কপি হয়েছে - {$summary['added']}টা বিষয় যোগ, {$summary['updated']}টা বদলানো হয়েছে।")
                    ->body($summary['skipped'] === [] ? null : 'কপি হয়নি: '.implode(', ', $summary['skipped']).'।')
                    ->status($summary['skipped'] === [] ? 'success' : 'warning')
                    ->send();
            });
    }

    /**
     * When this subject's marks last went out, from the exam's sends
     * (loaded once per request).
     */
    private function marksLastSentAt(ExamSubjectConfig $record): ?string
    {
        $this->subjectMarksBatches ??= ExamNotificationBatch::query()
            ->where('exam_id', $record->exam_id)
            ->where('kind', ExamNotificationKind::SubjectMarks)
            ->where('audience', '!=', ExamNotificationAudience::Selected->value)
            ->latest('id')
            ->get();

        return $this->subjectMarksBatches
            ->first(fn (ExamNotificationBatch $batch): bool => $batch->includesSubject((int) $record->subject_id))
            ?->created_at
            ?->format('d M Y, h:i A');
    }

    /**
     * @param  array{added: int, updated: int, has_template: bool, skipped_with_marks: list<string>, skipped_other: list<string>}  $summary
     */
    private static function notifyClassDefaultApplied(array $summary): void
    {
        if (! $summary['has_template']) {
            Notification::make()
                ->title('ক্লাসের ডিফল্ট নেই')
                ->body('এই ক্লাসে এই পরীক্ষার ধরনের Default Subject Configs ঠিক করা নেই। Classes → Edit → Default Subject Configs-এ আগে ঠিক করুন।')
                ->warning()
                ->send();

            return;
        }

        $body = collect([
            $summary['skipped_with_marks'] === [] ? null : 'মার্কস দেওয়া হয়ে গেছে বলে বদলানো হয়নি: '.implode(', ', $summary['skipped_with_marks']).'।',
            $summary['skipped_other'] === [] ? null : 'ক্লাসে পড়ানো হয় না, বা এর মূল বিষয় / পত্র পরীক্ষায় আগেই আছে বলে যোগ হয়নি: '.implode(', ', $summary['skipped_other']).'।',
        ])->filter()->implode(' ');

        Notification::make()
            ->title("ডিফল্ট বসানো হয়েছে - {$summary['added']}টা বিষয় যোগ, {$summary['updated']}টা বদলানো হয়েছে।")
            ->body($body ?: null)
            ->status($body === '' ? 'success' : 'warning')
            ->send();
    }

    private static function isAdminPanel(): bool
    {
        return Filament::getCurrentPanel()?->getId() === 'admin';
    }

    /**
     * Admins can always enter marks; a teacher only for a subject they're
     * actually assigned to teach in that class (via TeacherSubject).
     */
    private static function canEnterMarks(ExamSubjectConfig $record): bool
    {
        if (self::isAdminPanel()) {
            return EnterStudentMarks::canAccess();
        }

        $teacherProfile = auth()->user()?->teacherProfile;

        return (bool) $teacherProfile?->isAssignedToTeach(
            $record->exam->class_id,
            $record->subject_id,
            $record->exam->session_year,
        );
    }

    private static function resolveEnterMarksUrl(ExamSubjectConfig $record): string
    {
        $params = http_build_query([
            'examId' => $record->exam_id,
            'subjectId' => $record->subject_id,
            'classId' => $record->exam->class_id,
        ]);

        if (Filament::getCurrentPanel()?->getId() === 'teacher') {
            return route('filament.teacher.pages.enter-student-marks').'?'.$params;
        }

        return route('filament.admin.pages.enter-student-marks').'?'.$params;
    }

    /**
     * Subjects already configured for this exam (trashed rows included, since
     * the exam_id + subject_id unique key still holds them), leaving out the
     * config being edited so its own subject stays selectable.
     *
     * @return array<int, int>
     */
    private static function configuredSubjectIds(int $examId, ?int $exceptConfigId = null): array
    {
        return ExamSubjectConfig::withTrashed()
            ->where('exam_id', $examId)
            ->when($exceptConfigId, fn (Builder $query) => $query->whereKeyNot($exceptConfigId))
            ->pluck('subject_id')
            ->all();
    }

    /**
     * An exam takes a subject either whole (Biology) or by its papers
     * (Biology 1st / 2nd Paper), never both - why the subject can't be added,
     * or null when it can.
     */
    private static function paperConflict(int $examId, int $subjectId, ?int $exceptConfigId = null): ?string
    {
        $problem = Subject::find($subjectId)?->paperConflictAmong(self::configuredSubjectIds($examId, $exceptConfigId));

        return $problem === null ? null : "এই পরীক্ষায় {$problem}";
    }
}
