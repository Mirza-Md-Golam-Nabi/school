<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use App\Actions\ApplyExamSubjectTemplatesAction;
use App\Actions\CalculateMarksEntryProgressAction;
use App\Actions\CopyExamSubjectConfigsAction;
use App\Actions\SendMarksEntryReminderAction;
use App\Enums\ExamNotificationAudience;
use App\Enums\ExamNotificationKind;
use App\Enums\Permissions\AcademicPermission;
use App\Filament\Pages\EnterStudentMarks;
use App\Filament\Resources\Concerns\ExamSubjectMarksFields;
use App\Filament\Resources\Concerns\SubjectCopyPreview;
use App\Filament\Resources\Exams\Actions\ExamAllSubjectsMarksSpreadsheetActions;
use App\Filament\Resources\Exams\Actions\ExamNotificationActions;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamNotificationBatch;
use App\Models\ExamSubjectConfig;
use App\Models\ResultRule;
use App\Models\Subject;
use App\Models\TeacherSubject;
use App\Support\ClassTeacherAccess;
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
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class SubjectConfigsRelationManager extends RelationManager
{
    protected static string $relationship = 'subjectConfigs';

    /**
     * @var EloquentCollection<int, ExamNotificationBatch>|null
     */
    private ?EloquentCollection $subjectMarksBatches = null;

    /**
     * @var Collection<int, array<string, mixed>>|null
     */
    private ?Collection $marksEntryProgress = null;

    /**
     * @var Collection<int, Collection<int, TeacherSubject>>|null
     */
    private ?Collection $teacherAssignments = null;

    /**
     * @var Collection<int, Carbon>|null
     */
    private ?Collection $lastRemindedAt = null;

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
                        ? ($resultRule->resolvedFullMarksMode()->usesSubjectFullMarks() ? 'প্রতিটা বিষয়ের নিজের পূর্ণমানে' : "{$resultRule->resolvedFullMarks()} মার্কে").": {$resultRule->componentsSummary()}"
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

                TextColumn::make('marks_entry')
                    ->label('Marks Entry')
                    ->state(fn (ExamSubjectConfig $record): string => $this->marksEntryLabel($record))
                    ->badge()
                    ->color(fn (ExamSubjectConfig $record): string => $this->marksEntryColor($record))
                    ->description(fn (ExamSubjectConfig $record): ?string => $this->marksEntryPendingText($record)),

                TextColumn::make('teachers')
                    ->label('Teacher')
                    ->state(fn (ExamSubjectConfig $record): string => $this->teacherSummary($record))
                    ->wrap()
                    ->visible(fn (): bool => self::isAdminPanel())
                    ->toggleable(),

                TextColumn::make('marks_entry_reminded_at')
                    ->label('Reminded')
                    ->state(fn (ExamSubjectConfig $record): ?string => $this->lastRemindedAt($record))
                    ->placeholder('-')
                    ->visible(fn (): bool => self::canRemindTeachers())
                    ->toggleable(),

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
                Filter::make('marks_pending')
                    ->label('শুধু মার্কস বাকি থাকা বিষয়')
                    ->toggle()
                    ->query(fn (Builder $query): Builder => $query->whereIn('subject_id', $this->pendingSubjectIds())),

                TrashedFilter::make()
                    ->visible(fn (): bool => self::isAdminPanel()),
            ])
            ->headerActions([
                ExamAllSubjectsMarksSpreadsheetActions::group($this->getOwnerRecord()),

                $this->remindAllTeachersAction(),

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

                $this->remindTeacherAction(),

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
                    ->modalDescription('বিষয়টা পরীক্ষা থেকে সরে যাবে - মার্কস মুছবে না, তবে রেজাল্টে গোনা হবে না। Trashed ফিল্টার থেকে Restore করলে মার্কসসহ ফিরে আসবে।')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->modalDescription('বিষয়টা পরীক্ষা থেকে সরে যাবে - মার্কস মুছবে না, তবে রেজাল্টে গোনা হবে না। Trashed ফিল্টার থেকে Restore করলে মার্কসসহ ফিরে আসবে।')
                        ->visible(fn (): bool => self::isAdminPanel()),
                    RestoreBulkAction::make()
                        ->visible(fn (): bool => self::isAdminPanel()),
                    ForceDeleteBulkAction::make()
                        ->modalDescription('বিষয়গুলো স্থায়ীভাবে মুছে যাবে - সাথে এই পরীক্ষায় এদের সব শিক্ষার্থীর মার্কস, পরীক্ষার রুটিনের দিন ও হাতে লেখা উপস্থিতির নম্বরও। আর ফেরানো যাবে না।')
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
     * Row action: remind this subject's teachers of the students whose marks
     * are still not entered.
     */
    private function remindTeacherAction(): Action
    {
        return Action::make('remindTeacher')
            ->label('Remind Teacher')
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('warning')
            ->iconButton()
            ->visible(fn (ExamSubjectConfig $record): bool => self::canRemindTeachers() && $this->subjectProgress($record) !== null && $this->subjectProgress($record)['pending'] > 0)
            ->disabled(fn (ExamSubjectConfig $record): bool => $this->subjectTeachers($record)->isEmpty())
            ->tooltip(fn (ExamSubjectConfig $record): string => $this->subjectTeachers($record)->isEmpty() ? 'টিচার নির্ধারিত নেই' : 'টিচারকে রিমাইন্ড করুন')
            ->authorize(fn (): bool => self::canRemindTeachers())
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedBellAlert)
            ->modalHeading(fn (ExamSubjectConfig $record): string => 'রিমাইন্ড: '.$record->subjectDisplayName())
            ->modalDescription(fn (ExamSubjectConfig $record): string => 'এই টিচারদের নোটিফিকেশন ও পুশ নোটিফিকেশন যাবে - '
                .$this->subjectTeachers($record)
                    ->filter(fn (array $teacher): bool => $teacher['pending'] > 0)
                    ->map(fn (array $teacher): string => "{$teacher['teacher_name']} ({$teacher['pending']} জন বাকি)")
                    ->implode(', ')
                .'।')
            ->modalSubmitActionLabel('রিমাইন্ড পাঠান')
            ->action(fn (ExamSubjectConfig $record) => $this->sendReminders([(int) $record->subject_id]));
    }

    /**
     * Header action: remind the teachers of every subject with marks left.
     */
    private function remindAllTeachersAction(): Action
    {
        return Action::make('remindAllTeachers')
            ->label('Remind Pending Teachers')
            ->icon(Heroicon::OutlinedBellAlert)
            ->color('warning')
            ->visible(fn (): bool => self::canRemindTeachers() && $this->pendingSubjectIds() !== [])
            ->authorize(fn (): bool => self::canRemindTeachers())
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedBellAlert)
            ->modalHeading('মার্কস বাকি থাকা সব বিষয়ের টিচারকে রিমাইন্ড করবেন?')
            ->modalDescription(fn (): string => 'যে বিষয়ে মার্কস বাকি: '
                .$this->marksEntryProgress()
                    ->filter(fn (array $progress): bool => $progress['pending'] > 0)
                    ->map(fn (array $progress): string => $progress['config']->subjectDisplayName()." ({$progress['pending']} জন)")
                    ->implode(', ')
                .'। প্রত্যেক টিচার শুধু নিজের বিষয় ও সেকশনের বাকি সংখ্যা পাবেন। টিচার নির্ধারিত না থাকলে সেই বিষয়ে কিছু যাবে না।')
            ->modalSubmitActionLabel('রিমাইন্ড পাঠান')
            ->action(fn () => $this->sendReminders(null));
    }

    /**
     * @param  list<int>|null  $subjectIds
     */
    private function sendReminders(?array $subjectIds): void
    {
        $summary = app(SendMarksEntryReminderAction::class)->handle($this->getOwnerRecord(), $subjectIds);

        $this->lastRemindedAt = null;

        $withoutTeacher = $summary['subjects_without_teacher'] === []
            ? null
            : 'টিচার নির্ধারিত নেই বলে পাঠানো হয়নি: '.implode(', ', $summary['subjects_without_teacher']).'।';

        if ($summary['reminders'] === 0) {
            Notification::make()
                ->title('কোনো রিমাইন্ড পাঠানো হয়নি')
                ->body($withoutTeacher)
                ->warning()
                ->send();

            return;
        }

        Notification::make()
            ->title("{$summary['teachers']} জন টিচারকে রিমাইন্ড পাঠানো হয়েছে")
            ->body($withoutTeacher)
            ->status($withoutTeacher === null ? 'success' : 'warning')
            ->send();
    }

    /**
     * Marks entry progress of the exam's subjects (worked out once per request).
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function marksEntryProgress(): Collection
    {
        return $this->marksEntryProgress ??= app(CalculateMarksEntryProgressAction::class)->handle($this->getOwnerRecord());
    }

    /**
     * @return array<string, mixed>|null
     */
    private function subjectProgress(ExamSubjectConfig $record): ?array
    {
        return $this->marksEntryProgress()->get((int) $record->subject_id);
    }

    /**
     * @return list<int>
     */
    private function pendingSubjectIds(): array
    {
        return $this->marksEntryProgress()
            ->filter(fn (array $progress): bool => $progress['pending'] > 0)
            ->keys()
            ->all();
    }

    private function marksEntryLabel(ExamSubjectConfig $record): string
    {
        $progress = $this->subjectProgress($record);

        // A deleted subject (listed with the trashed filter) has no progress.
        if ($progress === null) {
            return '-';
        }

        if ($progress['eligible'] === 0) {
            return 'কোনো স্টুডেন্ট নেই';
        }

        return "{$progress['entered']}/{$progress['eligible']}";
    }

    private function marksEntryColor(ExamSubjectConfig $record): string
    {
        $progress = $this->subjectProgress($record);

        return match (true) {
            $progress === null || $progress['eligible'] === 0 => 'gray',
            $progress['pending'] === 0 => 'success',
            $progress['entered'] === 0 => 'danger',
            default => 'warning',
        };
    }

    private function marksEntryPendingText(ExamSubjectConfig $record): ?string
    {
        $pending = $this->subjectProgress($record)['pending'] ?? 0;

        return $pending > 0 ? "{$pending} জন বাকি" : null;
    }

    /**
     * The subject's teachers with the students left in the sections they teach.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function subjectTeachers(ExamSubjectConfig $record): Collection
    {
        $progress = $this->subjectProgress($record);

        if ($progress === null) {
            return collect();
        }

        $this->teacherAssignments ??= app(CalculateMarksEntryProgressAction::class)->teacherAssignments($this->getOwnerRecord());

        return app(CalculateMarksEntryProgressAction::class)->byTeacher($progress, $this->teacherAssignments->get((int) $record->subject_id, collect()));
    }

    private function teacherSummary(ExamSubjectConfig $record): string
    {
        $teachers = $this->subjectTeachers($record);

        if ($teachers->isEmpty()) {
            return 'টিচার নির্ধারিত নেই';
        }

        return $teachers
            ->map(fn (array $teacher): string => $teacher['section_names'] === []
                ? $teacher['teacher_name']
                : $teacher['teacher_name'].' ('.implode(', ', $teacher['section_names']).')')
            ->implode(', ');
    }

    private function lastRemindedAt(ExamSubjectConfig $record): ?string
    {
        $this->lastRemindedAt ??= app(SendMarksEntryReminderAction::class)->lastRemindedAt($this->getOwnerRecord());

        return $this->lastRemindedAt->get((int) $record->subject_id)?->format('d M Y, h:i A');
    }

    private static function canRemindTeachers(): bool
    {
        return self::isAdminPanel()
            && (Auth::user()?->can(AcademicPermission::EDIT_ACADEMIC->value) ?? false);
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
     * actually assigned to teach in that class (via TeacherSubject), or for
     * every subject as a class teacher the admin has allowed that.
     */
    private static function canEnterMarks(ExamSubjectConfig $record): bool
    {
        if (self::isAdminPanel()) {
            return EnterStudentMarks::canAccess();
        }

        $user = auth()->user();

        return $user !== null && ClassTeacherAccess::canEnterMarksOf($user, $record->exam, (int) $record->subject_id);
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
