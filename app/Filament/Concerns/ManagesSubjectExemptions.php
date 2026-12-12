<?php

namespace App\Filament\Concerns;

use App\Actions\BuildSubjectExemptionListPdfAction;
use App\Actions\ResolveEligibleStudentsForSubject;
use App\Actions\SaveStudentSubjectExemptionsAction;
use App\Actions\UpdateStudentSubjectExemptionsAction;
use App\Enums\SubjectType;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\StudentProfile;
use App\Models\StudentSubjectExemption;
use App\Support\AcademicSession;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The "Subject Exemptions" page, shared by the admin panel (every class) and
 * the teacher panel (a class teacher's own classes): which students do not
 * sit which subject, for the whole session or for one exam. Such a subject
 * counts nowhere in the student's result (see StudentSubjectExemption).
 *
 * Without ?classId= the page shows a card per class; with it, that class's
 * exemptions table, whose form has the class already chosen.
 *
 * Expects the page to implement HasTable with InteractsWithTable, its
 * table() returning exemptionsTable() and its view
 * filament.shared.subject-exemptions.
 */
trait ManagesSubjectExemptions
{
    /** The class whose exemptions are open; null shows the class cards. */
    #[Url]
    public ?int $classId = null;

    public function mountManagesSubjectExemptions(): void
    {
        if ($this->classId !== null) {
            abort_unless(array_key_exists($this->classId, $this->exemptionClassOptions()), 404);
        }
    }

    public function getSelectedExemptionClass(): ?Classes
    {
        return $this->classId === null ? null : once(fn (): ?Classes => Classes::find($this->classId));
    }

    /**
     * One card per class this user may manage: its exemptions in the class's
     * current session and how many students they cover.
     *
     * @return Collection<int, array{class: Classes, session_label: string, exemption_count: int, student_count: int}>
     */
    public function getExemptionClassCards(): Collection
    {
        $classes = Classes::query()
            ->whereIn('id', array_keys($this->exemptionClassOptions()))
            ->orderBy('order')
            ->get();

        $exemptionsByClass = StudentSubjectExemption::query()
            ->whereIn('class_id', $classes->modelKeys())
            ->get(['class_id', 'session_year', 'student_id'])
            ->groupBy('class_id');

        return $classes->map(function (Classes $class) use ($exemptionsByClass): array {
            $sessionYear = AcademicSession::currentYearFor($class);
            $exemptions = $exemptionsByClass->get($class->id, collect())->where('session_year', $sessionYear);

            return [
                'class' => $class,
                'session_label' => AcademicSession::label($sessionYear, $class),
                'exemption_count' => $exemptions->count(),
                'student_count' => $exemptions->pluck('student_id')->unique()->count(),
            ];
        });
    }

    protected function exemptionsPageTitle(): string
    {
        $class = $this->getSelectedExemptionClass();

        return __('Subject Exemptions').($class ? " - {$class->name}" : '');
    }

    public function getExemptionsIndexUrl(): string
    {
        return static::getUrl();
    }

    public function getExemptionsClassUrl(int $classId): string
    {
        return static::getUrl(['classId' => $classId]);
    }

    /**
     * The classes this user may manage exemptions of; null for every class.
     *
     * @return list<int>|null
     */
    abstract protected function exemptionClassIds(): ?array;

    abstract protected function canEditExemptions(): bool;

    /** Whether "Download PDF" asks for the session; otherwise it downloads the current one. */
    abstract protected function exemptionPdfAsksForSession(): bool;

    /** The open class's current session - the only one listed and exempted in. */
    protected function currentExemptionSessionYear(): int
    {
        return AcademicSession::currentYearFor($this->getSelectedExemptionClass());
    }

    /**
     * One row per exempted student of the open class's current session, with
     * every subject they are exempted from in one cell.
     */
    protected function exemptionsTable(Table $table): Table
    {
        return $table
            ->query(
                // Only the open class (checked against the user's classes in mount())
                // and its current session - a past session's exemptions drop off the list.
                StudentProfile::query()
                    ->whereHas('subjectExemptions', fn (Builder $query) => $this->scopeToOpenSession($query))
                    ->with([
                        'user',
                        'subjectExemptions' => fn ($query) => $this->scopeToOpenSession($query)->with(['subject', 'exam.examType', 'exam.class']),
                    ])
            )
            ->defaultSort('roll_no')
            ->columns([
                TextColumn::make('roll_no')
                    ->label(__('Roll'))
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),

                TextColumn::make('user.name')
                    ->label(__('Student'))
                    ->searchable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),

                TextColumn::make('exempted_subjects')
                    ->label(__('Subjects'))
                    ->state(fn (StudentProfile $record): string => self::exemptedSubjectsLabel($record->subjectExemptions))
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),

                TextColumn::make('exemption_reason')
                    ->label(__('Reason'))
                    ->state(fn (StudentProfile $record): ?string => $record->subjectExemptions->pluck('reason')->filter()->unique()->implode(', ') ?: null)
                    ->placeholder('-')
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
            ])
            ->filters([
                SelectFilter::make('subject_id')
                    ->label(__('Subject'))
                    ->options(fn (): array => self::exemptableSubjectOptions($this->classId))
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('subjectExemptions', fn (Builder $exemptions) => $this->scopeToOpenSession($exemptions)->where('subject_id', (int) $data['value']))
                        : $query),
            ])
            ->headerActions([
                $this->downloadExemptionListPdfAction(),
                $this->createExemptionAction(),
            ])
            ->recordActions([
                $this->editStudentExemptionsAction(),

                Action::make('deleteExemptions')
                    ->label(__('filament-actions::delete.single.label'))
                    ->tooltip(__('filament-actions::delete.single.label'))
                    ->iconButton()
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->visible(fn (): bool => $this->canEditExemptions())
                    ->requiresConfirmation()
                    ->modalHeading(__('Remove exemption?'))
                    ->modalDescription('এই ছাত্রের এই সেশনের সব বিষয়ের অব্যাহতি তুলে দেওয়া হবে। সে আবার Enter Marks পেজে আসবে - তার নম্বর দিয়ে রেজাল্ট আবার Calculate করুন।')
                    ->action(function (StudentProfile $record): void {
                        $this->removeOpenSessionExemptions([(int) $record->id]);

                        Notification::make()->title('অব্যাহতি তুলে দেওয়া হয়েছে')->success()->send();
                    }),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('deleteExemptions')
                        ->label(__('Remove exemptions'))
                        ->icon(Heroicon::OutlinedTrash)
                        ->color('danger')
                        ->visible(fn (): bool => $this->canEditExemptions())
                        ->requiresConfirmation()
                        ->modalHeading(__('Remove exemption?'))
                        ->modalDescription('বাছাই করা ছাত্রদের এই সেশনের সব বিষয়ের অব্যাহতি তুলে দেওয়া হবে।')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (EloquentCollection $records): void {
                            $this->removeOpenSessionExemptions($records->modelKeys());

                            Notification::make()->title('অব্যাহতি তুলে দেওয়া হয়েছে')->success()->send();
                        }),
                ]),
            ])
            ->emptyStateHeading(__('No subject exemptions'))
            ->emptyStateDescription('একাডেমিক নিয়মে কোনো ছাত্র কোনো বিষয়ে পরীক্ষা না দিলে "Exempt Students" চেপে অব্যাহতি দিন।');
    }

    /**
     * Edit one student's whole-session subjects (add or remove) and reason;
     * one-exam exemptions are shown but not changed here.
     */
    protected function editStudentExemptionsAction(): Action
    {
        return Action::make('editExemptions')
            ->label(__('filament-actions::edit.single.label'))
            ->tooltip(__('filament-actions::edit.single.label'))
            ->iconButton()
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (): bool => $this->canEditExemptions())
            ->modalHeading(fn (StudentProfile $record): string => __('Edit exemptions').' - '.trim(($record->roll_no !== null ? "{$record->roll_no} - " : '').($record->user?->name ?? '')))
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->fillForm(function (StudentProfile $record): array {
                $wholeSession = $record->subjectExemptions->whereNull('exam_id');

                return [
                    'subject_ids' => $wholeSession->pluck('subject_id')->map(fn ($id): int => (int) $id)->unique()->values()->all(),
                    'reason' => $wholeSession->pluck('reason')->filter()->first(),
                ];
            })
            ->schema([
                Select::make('subject_ids')
                    ->label(__('Subjects'))
                    ->multiple()
                    ->searchable()
                    ->options(fn (): array => self::exemptableSubjectOptions($this->classId))
                    ->helperText('পুরো সেশনের সব পরীক্ষায় যেসব বিষয়ে অব্যাহতি। বিষয় যোগ বা বাদ দিন - বাদ দিলে ছাত্রটি আবার সেই বিষয়ের Enter Marks পেজে আসবে।'),

                TextEntry::make('one_exam_exemptions')
                    ->label(__('One exam only'))
                    ->state(fn (StudentProfile $record): string => self::exemptedSubjectsLabel($record->subjectExemptions->whereNotNull('exam_id')))
                    ->helperText('এগুলো এখানে বদলানো যায় না। তুলে দিতে সারির Delete চাপুন।')
                    ->visible(fn (StudentProfile $record): bool => $record->subjectExemptions->whereNotNull('exam_id')->isNotEmpty()),

                TextInput::make('reason')
                    ->label(__('Reason'))
                    ->maxLength(255),
            ])
            ->action(function (array $data, StudentProfile $record): void {
                abort_unless($this->classId !== null && array_key_exists($this->classId, $this->exemptionClassOptions()), 403);

                $outcome = app(UpdateStudentSubjectExemptionsAction::class)->handle(
                    $record,
                    $this->classId,
                    $this->currentExemptionSessionYear(),
                    array_map('intval', $data['subject_ids'] ?? []),
                    $data['reason'] ?? null,
                    auth()->user(),
                );

                $lines = collect([
                    $outcome['cleared_results'] > 0 ? "আগে দেওয়া {$outcome['cleared_results']}টা নম্বর মুছে গেছে - রেজাল্ট আবার Calculate করুন।" : null,
                    $outcome['removed'] > 0 ? "{$outcome['removed']}টা বিষয়ের অব্যাহতি তুলে দেওয়া হয়েছে - নম্বর দিয়ে রেজাল্ট আবার Calculate করুন।" : null,
                    $outcome['refused'] !== [] ? 'অব্যাহতি দেওয়া যায়নি (বিষয়টা তার GPA-র বিষয় নয়): '.implode(', ', $outcome['refused']) : null,
                ])->filter();

                Notification::make()
                    ->title('অব্যাহতি আপডেট হয়েছে')
                    ->body($lines->implode("\n") ?: null)
                    ->status($outcome['refused'] === [] ? 'success' : 'warning')
                    ->send();
            });
    }

    /**
     * @template TQuery of Builder|\Illuminate\Database\Eloquent\Relations\Relation
     *
     * @param  TQuery  $query  student_subject_exemptions
     * @return TQuery
     */
    private function scopeToOpenSession(mixed $query): mixed
    {
        return $query
            ->where('class_id', $this->classId ?? 0)
            ->where('session_year', $this->currentExemptionSessionYear());
    }

    /**
     * Remove every exemption these students have in the open class's current session.
     *
     * @param  array<int, int>  $studentIds
     */
    private function removeOpenSessionExemptions(array $studentIds): void
    {
        abort_unless($this->classId !== null && array_key_exists($this->classId, $this->exemptionClassOptions()), 403);

        $this->scopeToOpenSession(StudentSubjectExemption::query())
            ->whereIn('student_id', $studentIds)
            ->get()
            ->each->delete();
    }

    /**
     * "Agriculture, ICT (Half Yearly)" - each subject once, in subject order;
     * a subject exempted only for some exams names them in brackets.
     *
     * @param  Collection<int, StudentSubjectExemption>  $exemptions
     */
    private static function exemptedSubjectsLabel(Collection $exemptions): string
    {
        return $exemptions
            ->groupBy('subject_id')
            ->sortBy(fn (Collection $rows): array => [(int) $rows->first()->subject?->sort_order, (int) $rows->first()->subject_id])
            ->map(function (Collection $rows): string {
                $name = $rows->first()->subject?->display_name ?? '-';

                if ($rows->contains(fn (StudentSubjectExemption $exemption): bool => $exemption->exam_id === null)) {
                    return $name;
                }

                return $name.' ('.$rows->map(fn (StudentSubjectExemption $exemption): string => $exemption->exam?->displayLabel() ?? '-')->unique()->implode(', ').')';
            })
            ->implode(', ');
    }

    /**
     * The open class's exempted students as a PDF. Pages that let the user
     * pick a session (exemptionPdfAsksForSession()) open a modal with only
     * the session; the others download the current session at once.
     */
    protected function downloadExemptionListPdfAction(): Action
    {
        $action = Action::make('downloadExemptionListPdf')
            ->label(__('Download PDF'))
            ->icon(Heroicon::OutlinedDocumentArrowDown)
            ->color('gray')
            ->visible(fn (): bool => $this->classId !== null)
            ->action(function (array $data, BuildSubjectExemptionListPdfAction $builder): ?StreamedResponse {
                abort_unless($this->classId !== null && array_key_exists($this->classId, $this->exemptionClassOptions()), 403);

                $class = $this->getSelectedExemptionClass();
                $sessionYear = $this->exemptionPdfAsksForSession()
                    ? (int) $data['session_year']
                    : $this->currentExemptionSessionYear();

                if ($builder->students($class, $sessionYear)->isEmpty()) {
                    Notification::make()
                        ->title('এই সেশনে কোনো ছাত্রকে অব্যাহতি দেওয়া হয়নি')
                        ->warning()
                        ->send();

                    return null;
                }

                $pdf = $builder->handle($class, $sessionYear);

                return response()->streamDownload(
                    fn () => print ($pdf),
                    $builder->fileName($class, $sessionYear),
                    ['Content-Type' => 'application/pdf'],
                );
            });

        if (! $this->exemptionPdfAsksForSession()) {
            return $action;
        }

        return $action
            ->modalHeading(__('Download exempted students list'))
            ->modalSubmitActionLabel(__('Download'))
            ->schema([
                Select::make('session_year')
                    ->label(__('Session'))
                    ->options(fn (): array => AcademicSession::optionsFor($this->getSelectedExemptionClass()))
                    ->default(fn (): int => $this->currentExemptionSessionYear())
                    ->required(),
            ]);
    }

    protected function createExemptionAction(): Action
    {
        return Action::make('exemptStudents')
            ->label(__('Exempt Students'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->visible(fn (): bool => $this->canEditExemptions() && $this->classId !== null)
            ->modalHeading(__('Exempt students from subjects'))
            ->modalDescription('অব্যাহতি পাওয়া বিষয় ছাত্রের GPA, মোট নম্বর ও ফেলের হিসাবে ধরা হয় না - GPA বাকি বিষয়গুলোর সংখ্যা দিয়ে ভাগ হয়। প্রকাশিত হয়নি এমন পরীক্ষায় ওই বিষয়ে আগে দেওয়া নম্বর মুছে যাবে।')
            ->modalSubmitActionLabel(__('Exempt'))
            ->schema([
                // The open class, already chosen.
                Select::make('class_id')
                    ->label(__('Class'))
                    ->options(fn (): array => $this->exemptionClassOptions())
                    ->default(fn (): ?int => $this->classId)
                    ->disabled()
                    ->dehydrated(false),

                // Always the class's current session - the only one the list shows.
                Select::make('session_year')
                    ->label(__('Session'))
                    ->options(fn (): array => AcademicSession::optionsFor($this->getSelectedExemptionClass()))
                    ->default(fn (): int => $this->currentExemptionSessionYear())
                    ->disabled()
                    ->dehydrated(false),

                Select::make('subject_ids')
                    ->label(__('Subjects'))
                    ->multiple()
                    ->options(fn (): array => self::exemptableSubjectOptions($this->classId))
                    ->helperText('একসাথে কয়েকটা বিষয় বাছা যায়। শুধু বাধ্যতামূলক ও প্রধান ঐচ্ছিক বিষয় - ৪র্থ বিষয়ে অব্যাহতি লাগে না। পত্র থাকলে দুই পত্রই বাদ যায়।')
                    ->searchable()
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set) => $set('student_ids', [])),

                Select::make('exam_id')
                    ->label(__('Applies To'))
                    ->options(fn (): array => self::examOptions($this->classId, $this->currentExemptionSessionYear()))
                    ->placeholder(__('All exams of the session'))
                    ->helperText('খালি রাখলে পুরো সেশনের সব পরীক্ষায় প্রযোজ্য; একটা পরীক্ষা বাছলে শুধু সেটায়।'),

                Select::make('student_ids')
                    ->label(__('Students'))
                    ->multiple()
                    ->searchable()
                    ->options(fn (Get $get): array => self::studentOptions($this->classId, $this->currentExemptionSessionYear(), $get('subject_ids')))
                    ->helperText('বাছাই করা বিষয়গুলোর অন্তত একটা যে নেয়, শুধু সে-ই তালিকায় আছে। প্রত্যেককে বাছাই করা প্রতিটা বিষয়ে অব্যাহতি দেওয়া হয় - যে বিষয় সে নেয় না সেটা বাদ যায়।')
                    ->required(),

                TextInput::make('reason')
                    ->label(__('Reason'))
                    ->maxLength(255),
            ])
            ->action(function (array $data): void {
                abort_unless($this->classId !== null && array_key_exists($this->classId, $this->exemptionClassOptions()), 403);

                $subjectIds = array_map('intval', $data['subject_ids'] ?? []);

                $outcome = app(SaveStudentSubjectExemptionsAction::class)->handleForSubjects(
                    $this->classId,
                    $this->currentExemptionSessionYear(),
                    $subjectIds,
                    array_map('intval', $data['student_ids'] ?? []),
                    filled($data['exam_id'] ?? null) ? (int) $data['exam_id'] : null,
                    $data['reason'] ?? null,
                    auth()->user(),
                );

                $lines = collect([
                    $outcome['cleared_results'] > 0 ? "আগে দেওয়া {$outcome['cleared_results']}টা নম্বর মুছে গেছে - রেজাল্ট আবার Calculate করুন।" : null,
                    $outcome['already_exempted'] !== [] ? 'আগেই অব্যাহতি ছিল: '.implode(', ', $outcome['already_exempted']) : null,
                    $outcome['refused'] !== [] ? 'অব্যাহতি দেওয়া যায়নি (বিষয়টা তাদের GPA-র বিষয় নয়): '.implode(', ', $outcome['refused']) : null,
                ])->filter();

                Notification::make()
                    ->title(count($subjectIds) > 1
                        ? "{$outcome['exempted_student_count']} জন ছাত্রকে মোট {$outcome['created']}টা অব্যাহতি দেওয়া হয়েছে"
                        : "{$outcome['created']} জন ছাত্রকে অব্যাহতি দেওয়া হয়েছে")
                    ->body($lines->implode("\n") ?: null)
                    ->status($outcome['created'] > 0 ? 'success' : 'warning')
                    ->send();
            });
    }

    /**
     * @return array<int, string>
     */
    protected function exemptionClassOptions(): array
    {
        $classIds = $this->exemptionClassIds();

        return Classes::query()
            ->when($classIds !== null, fn (Builder $query) => $query->whereIn('id', $classIds), fn (Builder $query) => $query->active())
            ->orderBy('order')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * The class's subjects that can count in a GPA - compulsory, or one a
     * student can take as main optional - each named once.
     *
     * @return array<int, string>
     */
    private static function exemptableSubjectOptions(mixed $classId): array
    {
        if (! $classId) {
            return [];
        }

        return ClassGroupSubject::query()
            ->where('class_id', (int) $classId)
            ->with('subject')
            ->get()
            ->filter(fn (ClassGroupSubject $record): bool => $record->subject !== null
                && ($record->subject_type === SubjectType::Compulsory || $record->subject_type->canBeMain()))
            ->sortBy(fn (ClassGroupSubject $record): array => [(int) $record->subject->sort_order, (int) $record->subject_id])
            ->mapWithKeys(fn (ClassGroupSubject $record): array => [(int) $record->subject_id => $record->subject->display_name])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private static function examOptions(mixed $classId, mixed $sessionYear): array
    {
        if (! $classId || ! $sessionYear) {
            return [];
        }

        return Exam::query()
            ->where('class_id', (int) $classId)
            ->where('session_year', (int) $sessionYear)
            ->with(['examType', 'class'])
            ->orderBy('start_date')
            ->get()
            ->mapWithKeys(fn (Exam $exam): array => [$exam->id => $exam->displayLabel()])
            ->all();
    }

    /**
     * The students of the class's session who take at least one of the
     * subjects, by roll, "Roll - Name".
     *
     * @return array<int, string>
     */
    private static function studentOptions(mixed $classId, mixed $sessionYear, mixed $subjectIds): array
    {
        $subjectIds = array_values(array_filter(array_map('intval', (array) $subjectIds)));

        if (! $classId || ! $sessionYear || $subjectIds === []) {
            return [];
        }

        /** @var Collection<int, StudentProfile> $students */
        $students = app(ResolveEligibleStudentsForSubject::class)
            ->executeForSubjects((int) $classId, $subjectIds, (int) $sessionYear)
            ->flatten(1)
            ->unique('id')
            ->sortBy(fn (StudentProfile $student): array => [(int) $student->roll_no, (int) $student->id]);

        return $students
            ->mapWithKeys(fn (StudentProfile $student): array => [
                $student->id => trim(($student->roll_no !== null ? "{$student->roll_no} - " : '').($student->user?->name ?? "Student #{$student->id}")),
            ])
            ->all();
    }
}
