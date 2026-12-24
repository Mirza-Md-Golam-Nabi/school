<?php

namespace App\Filament\Pages;

use App\Actions\CollectPromotionFeesAction;
use App\Actions\FindDuplicateRollsAction;
use App\Actions\PromoteStudentsAction;
use App\Actions\ResolveDefaultPromotionOptionalSubjects;
use App\Actions\ResolvePromotionRollAction;
use App\Actions\UndoStudentPromotionAction;
use App\Enums\ExamConfigType;
use App\Enums\PaymentMethod;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\PromotionRollScope;
use App\Enums\PromotionStatus;
use App\Filament\Concerns\CollectsFeePackages;
use App\Filament\Concerns\CollectsFeePaymentWaivers;
use App\Filament\Concerns\DescribesPromotionSession;
use App\Filament\Concerns\RequiresPermission;
use App\Filament\Resources\FeeStructures\FeeStructureResource;
use App\Filament\Resources\StudentFeeInvoices\Actions\FeeDefaultActions;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\FeePackage;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\Section;
use App\Models\StudentClassHistory;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section as SchemaSection;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;

class PromoteStudentsForClass extends Page implements HasTable
{
    use CollectsFeePackages;
    use CollectsFeePaymentWaivers;
    use DescribesPromotionSession;
    use InteractsWithTable;
    use RequiresPermission;

    protected static function requiredPermission(): BackedEnum
    {
        return ProfilePermission::PROMOTE_STUDENTS;
    }

    protected const LEAVING_STATUSES = [PromotionStatus::Graduated->value, PromotionStatus::Transferred->value, PromotionStatus::Dropped->value];

    protected const ADVANCING_STATUSES = [PromotionStatus::Promoted->value, PromotionStatus::Repeated->value];

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.promote-students-for-class';

    #[Url(as: 'classId')]
    public int $classId = 0;

    #[Url(as: 'year')]
    public int $year = 0;

    /**
     * "pending" lists the students still to promote; "promoted" the ones
     * promoted from this class and session, to take a wrong one back.
     */
    #[Url(as: 'list')]
    public string $listing = 'pending';

    private ?CollectPromotionFeesAction $collectPromotionFees = null;

    private ?ResolvePromotionRollAction $promotionRolls = null;

    public function mount(): void
    {
        abort_unless($this->classId && $this->year, 404);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Promote - '.($this->resolveClass()?->name ?? 'Class');
    }

    public function getBreadcrumbs(): array
    {
        return [
            PromoteStudents::getUrl() => 'Promote',
            '' => $this->resolveClass()?->name ?? 'Class',
        ];
    }

    public function getBackUrl(): string
    {
        return PromoteStudents::getUrl(['year' => $this->year]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('All Classes')
                ->icon('heroicon-o-arrow-left')
                ->url($this->getBackUrl())
                ->color('gray'),

            Action::make('bulkPromote')
                ->label('Bulk Promote')
                ->icon('heroicon-o-queue-list')
                ->color('success')
                ->url(fn (): string => $this->bulkPageUrl())
                ->visible(fn (): bool => $this->listing === 'pending'),

            Action::make('toggleListing')
                ->label(fn (): string => $this->listing === 'promoted' ? 'Promote বাকি যাদের' : 'Promote হয়ে গেছে যারা')
                ->icon(fn (): string => $this->listing === 'promoted' ? 'heroicon-o-user-group' : 'heroicon-o-arrow-uturn-left')
                ->color('gray')
                ->action(function (): void {
                    $this->listing = $this->listing === 'promoted' ? 'pending' : 'promoted';
                    $this->resetTable();
                }),

            Action::make('renumberRollsByGroup')
                ->label('Group অনুযায়ী রোল সাজান')
                ->icon('heroicon-o-arrows-up-down')
                ->color('warning')
                ->visible(fn (): bool => (bool) $this->resolveClass()?->booksRollsOnPromotion()
                    && $this->resolveClass()?->promotion_roll_scope === PromotionRollScope::Group)
                ->requiresConfirmation()
                ->modalHeading('Group অনুযায়ী রোল সাজাবেন?')
                ->modalDescription('পরের ক্লাসের নতুন সেশনের প্রতিটা group-এ রোল 1 থেকে নতুন করে বসবে: আগে এই ক্লাসে পাস করা ছাত্ররা (মেধাক্রম অনুযায়ী), তারপর বাকিরা তাদের এখনকার রোলের ক্রমে। সবাইকে promote করা শেষ হলে চাপুন।')
                ->modalSubmitActionLabel('হ্যাঁ, সাজাও')
                ->action(function (): void {
                    $class = $this->resolveClass();
                    $changed = $class ? $this->promotionRolls()->renumberByGroup($class, $this->year) : 0;

                    Notification::make()
                        ->success()
                        ->title("{$changed} জন ছাত্রের রোল বদলেছে")
                        ->send();
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->listing === 'promoted' ? $this->promotedStudentsQuery() : $this->pendingStudentsQuery())
            ->heading(fn (): ?string => $this->listing === 'promoted' ? 'এই ক্লাস থেকে promote হয়ে গেছে যারা' : null)
            ->description(fn (): ?string => $this->listing === 'promoted'
                ? 'ভুল হলে Undo চাপুন - student আগের ক্লাস, রোল ও সেশনে ফিরে যাবে। Promote-এর পর তৈরি হওয়া যেসব ইনভয়েসে টাকা নেওয়া হয়নি সেগুলো মুছে যাবে।'
                : null)
            ->emptyStateHeading(fn (): string => $this->listing === 'promoted' ? 'এই ক্লাস থেকে এখনো কেউ promote হয়নি' : 'Promote করার মতো কোনো student নেই')
            ->defaultSort('roll_no')
            ->columns([
                TextColumn::make('user.name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('roll_no')
                    ->label('Roll No')
                    ->numeric()
                    ->searchable()
                    ->sortable(),

                TextColumn::make('class.name')
                    ->label('এখন যে ক্লাসে')
                    ->visible(fn (): bool => $this->listing === 'promoted'),

                TextColumn::make('section.name')
                    ->label('Section')
                    ->placeholder('-'),

                TextColumn::make('main_exam_result')
                    ->label('Result')
                    ->badge()
                    ->state(fn (StudentProfile $record): ?string => match ($this->promotionRolls()->resultFor($record)['passed'] ?? null) {
                        true => 'Pass',
                        false => 'Fail',
                        default => null,
                    })
                    ->color(fn (?string $state): string => $state === 'Pass' ? 'success' : 'danger')
                    ->placeholder('-')
                    ->visible(fn (): bool => $this->listing === 'pending')
                    ->toggleable(),

                TextColumn::make('main_exam_merit_rank')
                    ->label('Merit Rank')
                    ->state(fn (StudentProfile $record): ?int => $this->promotionRolls()->resultFor($record)['class_rank'] ?? null)
                    ->placeholder('-')
                    ->visible(fn (): bool => $this->listing === 'pending')
                    ->toggleable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->recordActions([
                $this->promoteAction()
                    ->visible(fn (): bool => $this->listing === 'pending'),
                $this->undoPromotionAction(),
            ]);
    }

    /**
     * The students of this class and session still to promote.
     */
    protected function pendingStudentsQuery(): Builder
    {
        return StudentProfile::query()
            ->with(['user', 'class', 'section'])
            ->where('current_class_id', $this->classId)
            ->where('session_year', $this->year)
            ->active();
    }

    /**
     * The students whose latest promotion was out of this class and session.
     */
    protected function promotedStudentsQuery(): Builder
    {
        $latestHistoryIds = StudentClassHistory::query()
            ->selectRaw('MAX(id)')
            ->groupBy('student_id');

        return StudentProfile::query()
            ->with(['user', 'class', 'section'])
            ->whereHas('classHistories', fn (Builder $query) => $query
                ->whereIn('id', $latestHistoryIds)
                ->where('class_id', $this->classId)
                ->where('session_year', $this->year));
    }

    /**
     * Whether this user may take back the student's latest promotion here.
     */
    protected function canUndoPromotionOf(StudentProfile $record): bool
    {
        return $this->undoPromotion()->undoablePromotion($record) !== null;
    }

    protected function undoPromotionAction(): Action
    {
        return Action::make('undoPromotion')
            ->label('Undo')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('danger')
            ->iconButton()
            ->tooltip('Promotion ফেরান')
            ->visible(fn (StudentProfile $record): bool => $this->listing === 'promoted' && $this->canUndoPromotionOf($record))
            ->requiresConfirmation()
            ->modalHeading(fn (StudentProfile $record): string => 'Promotion ফেরাবেন? - '.($record->user?->name ?? $record->roll_no))
            ->modalDescription(fn (StudentProfile $record): string => $this->undoPromotion()->blockingReason($record)
                ?? 'Student আগের ক্লাস, সেকশন, রোল ও সেশনে ফিরে যাবে। Promote-এর পর তৈরি হওয়া যেসব ইনভয়েসে টাকা নেওয়া হয়নি সেগুলো মুছে যাবে।')
            ->modalSubmitActionLabel('হ্যাঁ, ফেরাও')
            ->action(function (StudentProfile $record, Action $action): void {
                $reason = $this->undoPromotion()->blockingReason($record);

                if ($reason !== null || ! $this->canUndoPromotionOf($record)) {
                    Notification::make()
                        ->danger()
                        ->title($reason ?? 'এই promotion ফেরানোর অনুমতি আপনার নেই।')
                        ->send();

                    $action->halt();
                }

                $this->undoPromotion()->handle($record, Auth::id());

                Notification::make()
                    ->success()
                    ->title('Promotion ফেরানো হয়েছে')
                    ->send();
            });
    }

    protected function undoPromotion(): UndoStudentPromotionAction
    {
        return app(UndoStudentPromotionAction::class);
    }

    public function bulkPageUrl(): string
    {
        return BulkPromoteStudentsForClass::getUrl(['classId' => $this->classId, 'year' => $this->year]);
    }

    /**
     * @return array<string, string>
     */
    protected function statusOptions(): array
    {
        return collect(PromotionStatus::cases())
            ->mapWithKeys(fn (PromotionStatus $status): array => [$status->value => $status->getLabel()])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    protected function targetClassOptions(): array
    {
        return Classes::active()->orderBy('order')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    protected function sectionOptionsFor(int $classId): array
    {
        return Section::dropdownOptionsByClass($classId)->all();
    }

    protected function sectionRequiredFor(int $classId): bool
    {
        return false;
    }

    /**
     * Whether the fee part of the promotion is offered to this user.
     */
    protected function canCollectFees(): bool
    {
        return true;
    }

    /**
     * Last check before promoting - a page for a narrower user halts here
     * when a tampered request asks for something the form would not offer.
     *
     * @param  array<string, mixed>  $data
     */
    protected function guardPromotion(StudentProfile $record, array $data, PromotionStatus $status, Action $action): void {}

    /**
     * Warning shown above the list when the class the students move into has
     * no active fee structure for the new session yet.
     */
    public function missingFeeStructureWarning(): ?string
    {
        $class = $this->resolveClass();
        $nextClass = $class
            ? Classes::active()->where('order', '>', $class->order)->orderBy('order')->first()
            : null;

        if (! $nextClass || ! $this->canCollectFees() || $this->listing !== 'pending') {
            return null;
        }

        $hasStructures = FeeStructure::query()
            ->where('class_id', $nextClass->id)
            ->where('session_year', $this->year + 1)
            ->where('is_active', true)
            ->exists();

        return $hasStructures
            ? null
            : "{$nextClass->name} - ".$nextClass->sessionLabel($this->year + 1).' সেশনের কোনো active Fee Structure নেই। তাই promote করার সময় ফি নেওয়া বা ইনভয়েস তৈরি করা যাবে না।';
    }

    /**
     * Where the "Fee Structures" link of the missing-structure warning goes -
     * null hides the link.
     */
    public function feeStructuresUrl(): ?string
    {
        return auth()->user()?->can('view_fee_structures')
            ? FeeStructureResource::getUrl('index')
            : null;
    }

    protected function promoteAction(): Action
    {
        return Action::make('promote')
            ->label('Promote')
            ->icon('heroicon-o-arrow-trending-up')
            ->color('info')
            ->iconButton()
            ->modalHeading(fn (StudentProfile $record): string => 'Promote - '.($record->user?->name ?? $record->roll_no))
            ->modalDescription(fn (StudentProfile $record): ?string => FeeDefaultActions::defaultedDuesWarning($record))
            ->modalWidth('lg')
            ->modalSubmitActionLabel('Promote')
            ->successNotificationTitle('Student has been promoted')
            ->fillForm(function (StudentProfile $record): array {
                $nextClassId = $this->resolveNextClassId($record);
                $status = $nextClassId ? PromotionStatus::Promoted : PromotionStatus::Graduated;
                $groupId = $this->resolveDefaultGroupId($record, $nextClassId);
                $optionalDefaults = $this->resolveDefaultOptionalSubjects($record, $nextClassId, $groupId);
                $sectionId = $this->resolveDefaultSectionId($record, $nextClassId);

                return [
                    'status' => $status->value,
                    'class_id' => $nextClassId,
                    'section_id' => $sectionId,
                    'group_id' => $groupId,
                    'main_optional_subject_ids' => $optionalDefaults['main_optional_subject_ids'],
                    'extra_optional_subject_id' => $optionalDefaults['extra_optional_subject_id'],
                    'roll_no' => match (true) {
                        $status !== PromotionStatus::Promoted => null,
                        (bool) $this->resolveClass()?->booksRollsOnPromotion() => $this->promotionRolls()->suggestedRoll($record, $status->value, Classes::find($nextClassId), $sectionId),
                        (bool) $this->resolveClass()?->keepsRollOnPromotion() => $record->roll_no,
                        default => $this->resolveMeritRoll($record) ?? $record->roll_no,
                    },
                    'remarks' => null,
                    'fee_package_id' => null,
                    'fee_structure_ids' => [],
                    'fee_months' => [1],
                    'waive_previous_dues' => false,
                    'previous_dues_paid' => null,
                    'previous_dues_waiver_reason' => null,
                    'total_waiver' => null,
                    'waiver_reason' => null,
                    'amount_paid' => null,
                    'payment_method' => PaymentMethod::Cash->value,
                    'receipt_no' => 'RCP-'.strtoupper(uniqid()),
                    'payment_date' => now()->toDateString(),
                    'transaction_id' => null,
                ];
            })
            ->schema([
                Select::make('status')
                    ->label('Status')
                    ->options(fn (): array => $this->statusOptions())
                    ->enum(PromotionStatus::class)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (Set $set, Get $get, StudentProfile $record): void {
                        $classId = match ($this->statusValue($get)) {
                            PromotionStatus::Repeated->value => $record->current_class_id,
                            PromotionStatus::Promoted->value => $this->resolveNextClassId($record),
                            default => null,
                        };

                        if ($classId && blank($get('roll_no')) && $this->resolveClass()?->keepsRollOnPromotion()) {
                            $set('roll_no', $record->roll_no);
                        }

                        if ((int) $get('class_id') === (int) $classId) {
                            $this->refillBookedRoll($set, $get, $record);

                            return;
                        }

                        $set('class_id', $classId);
                        $this->resetTargetClassDependents($set, $record, $classId);
                        $this->refillBookedRoll($set, $get, $record);
                    }),

                Select::make('class_id')
                    ->label('Target Class')
                    ->placeholder('-')
                    ->options(fn (): array => $this->targetClassOptions())
                    ->searchable()
                    ->live()
                    ->required(fn (Get $get): bool => in_array($this->statusValue($get), self::ADVANCING_STATUSES, true))
                    ->disabled(fn (Get $get): bool => in_array($this->statusValue($get), self::LEAVING_STATUSES, true))
                    ->afterStateUpdated(function (Set $set, Get $get, StudentProfile $record): void {
                        $this->resetTargetClassDependents($set, $record, $get('class_id') ? (int) $get('class_id') : null);
                        $this->refillBookedRoll($set, $get, $record);
                    }),

                Select::make('section_id')
                    ->label('Section')
                    ->options(fn (Get $get): array => $get('class_id') ? $this->sectionOptionsFor((int) $get('class_id')) : [])
                    ->required(fn (Get $get): bool => filled($get('class_id')) && $this->sectionRequiredFor((int) $get('class_id')))
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, Get $get, StudentProfile $record) => $this->refillBookedRoll($set, $get, $record))
                    ->visible(fn (Get $get): bool => ! in_array($this->statusValue($get), self::LEAVING_STATUSES, true)
                        && $get('class_id')
                        && $this->sectionOptionsFor((int) $get('class_id')) !== []),

                Select::make('group_id')
                    ->label('Group')
                    ->options(function (Get $get): array {
                        $classId = $get('class_id');

                        if (! $classId) {
                            return [];
                        }

                        $class = Classes::find($classId);

                        if (! $class?->has_group) {
                            return [];
                        }

                        return $class->groups()->where('groups.is_active', true)->pluck('groups.name', 'groups.id')->toArray();
                    })
                    ->searchable()
                    ->live()
                    ->visible(fn (Get $get): bool => ! in_array($this->statusValue($get), self::LEAVING_STATUSES, true)
                        && $get('class_id')
                        && Classes::find($get('class_id'))?->has_group)
                    ->afterStateUpdated(function (Set $set, Get $get, StudentProfile $record): void {
                        $classId = $get('class_id') ? (int) $get('class_id') : null;
                        $groupId = $get('group_id') ? (int) $get('group_id') : null;
                        $optionalDefaults = $this->resolveDefaultOptionalSubjects($record, $classId, $groupId);

                        $set('main_optional_subject_ids', $optionalDefaults['main_optional_subject_ids']);
                        $set('extra_optional_subject_id', $optionalDefaults['extra_optional_subject_id']);
                    }),

                Select::make('main_optional_subject_ids')
                    ->label('Main Optional Subjects')
                    ->multiple()
                    ->helperText(fn (Get $get): string => ClassGroup::mainOptionalCountWarning(
                        $get('class_id') ? (int) $get('class_id') : null,
                        $get('group_id') ? (int) $get('group_id') : null,
                        count(array_filter((array) $get('main_optional_subject_ids'))),
                    ) ?? 'সাধারণত আগের ক্লাসের subject-ই বহাল থাকে - group বা subject বদলে গেলে নতুন করে বেছে নিন। শুধু নির্বাচিত group-এর নিজস্ব optional subject')
                    ->options(fn (Get $get) => ClassGroupSubject::mainOptionalSubjectOptions($get('class_id'), $get('group_id')))
                    ->visible(fn (Get $get): bool => $this->mainOptionalCount($get) > 0
                        && ClassGroupSubject::mainOptionalSubjectOptions($get('class_id'), $get('group_id'))->isNotEmpty())
                    ->maxItems(fn (Get $get): int => max(1, $this->mainOptionalCount($get)))
                    ->searchable()
                    ->live()
                    ->placeholder('Select main optional subjects'),

                Select::make('extra_optional_subject_id')
                    ->label('Extra Optional Subject')
                    ->helperText('সাধারণত আগের ক্লাসের subject-ই বহাল থাকে - group বা subject বদলে গেলে নতুন করে বেছে নিন। নির্বাচিত group-এর optional subject + All Groups optional subject')
                    ->options(fn (Get $get) => ClassGroupSubject::extraOptionalSubjectOptions($get('class_id'), $get('group_id')))
                    ->visible(fn (Get $get): bool => ClassGroupSubject::extraOptionalSubjectOptions($get('class_id'), $get('group_id'))->isNotEmpty())
                    ->searchable()
                    ->placeholder('Select extra optional subject')
                    ->rules(fn (Get $get): array => [Rule::notIn(array_filter((array) $get('main_optional_subject_ids')))])
                    ->validationMessages([
                        'not_in' => 'Extra optional subject must be different from the main optional subjects.',
                    ]),

                TextEntry::make('previous_result')
                    ->label('আগের ফলাফল (Main পরীক্ষা)')
                    ->state(fn (StudentProfile $record): ?string => $this->previousResultText($record))
                    ->visible(fn (Get $get, StudentProfile $record): bool => in_array($this->statusValue($get), self::ADVANCING_STATUSES, true)
                        && $this->previousResultText($record) !== null),

                TextEntry::make('roll_booking')
                    ->label('রোল বুকিং')
                    ->state(function (Get $get, StudentProfile $record): ?string {
                        $targetClass = $get('class_id') ? Classes::find($get('class_id')) : null;

                        if (! $targetClass) {
                            return null;
                        }

                        $bookedUpTo = $this->promotionRolls()->bookedUpTo($record, $targetClass, $get('section_id') ? (int) $get('section_id') : null);

                        return $bookedUpTo > 0
                            ? "{$bookedUpTo} পর্যন্ত বুক হয়েছে → পরের রোল: ".($bookedUpTo + 1)
                            : 'এখনো কোনো রোল বুক হয়নি → পরের রোল: 1';
                    })
                    ->visible(fn (Get $get, StudentProfile $record): bool => in_array($this->statusValue($get), self::ADVANCING_STATUSES, true)
                        && filled($get('class_id'))
                        && $this->promotionRolls()->appliesTo($record)),

                TextInput::make('roll_no')
                    ->label('New Roll (Merit)')
                    ->numeric()
                    ->minValue(1)
                    ->required(fn (Get $get): bool => in_array($this->statusValue($get), self::ADVANCING_STATUSES, true))
                    ->disabled(fn (Get $get): bool => in_array($this->statusValue($get), self::LEAVING_STATUSES, true))
                    ->readOnly(fn (Get $get, StudentProfile $record): bool => $this->isRollLocked($get, $record))
                    ->helperText(fn (Get $get, StudentProfile $record): ?string => $this->isRollLocked($get, $record)
                        ? 'পাস করা ছাত্র - মেধাক্রম অনুযায়ী রোল, বদলানো যাবে না।'
                        : null)
                    ->rule(fn (Get $get, StudentProfile $record): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $record): void {
                        $conflict = $this->bookedRollConflict($get, $record, $value);

                        if ($conflict !== null && $this->promotionRolls()->blocksBookedRoll($record)) {
                            $fail($conflict);
                        }
                    }),

                TextEntry::make('final_merit_rank')
                    ->label('Final Merit Rank (Main Exam)')
                    ->state(fn (StudentProfile $record): string => (string) ($this->resolveMeritRoll($record) ?? '-'))
                    ->visible(fn (Get $get, StudentProfile $record): bool => in_array($this->statusValue($get), self::LEAVING_STATUSES, true)
                        && $this->resolveMeritRoll($record) !== null),

                Textarea::make('remarks')
                    ->label('Remarks')
                    ->rows(2),

                $this->feeCollectionSection(),
            ])
            ->action(function (StudentProfile $record, array $data, Action $action): void {
                $status = $data['status'] instanceof PromotionStatus
                    ? $data['status']
                    : PromotionStatus::from($data['status']);

                if (
                    in_array($status, [PromotionStatus::Promoted, PromotionStatus::Repeated], true)
                    && (blank($data['class_id'] ?? null) || blank($data['roll_no'] ?? null))
                ) {
                    Notification::make()
                        ->danger()
                        ->title('Promoted/Repeated-এর জন্য Target Class ও New Roll পূরণ করা আবশ্যক')
                        ->send();

                    $action->halt();
                }

                $this->guardPromotion($record, $data, $status, $action);

                $targetClass = filled($data['class_id'] ?? null) ? Classes::find($data['class_id']) : null;

                if ($this->promotionRolls()->isLocked($record, $status->value, $targetClass)) {
                    $data['roll_no'] = $this->promotionRolls()->meritRoll($record, $status->value, $targetClass);
                }

                $bookedRollWarning = $targetClass && filled($data['roll_no'] ?? null)
                    ? $this->promotionRolls()->conflict($record, $status->value, $targetClass, filled($data['section_id'] ?? null) ? (int) $data['section_id'] : null, (int) $data['roll_no'])
                    : null;

                $collectsFees = $this->canCollectFees() && in_array($status, [PromotionStatus::Promoted, PromotionStatus::Repeated], true);
                $feeStructureIds = $collectsFees ? array_filter((array) ($data['fee_structure_ids'] ?? [])) : [];
                $feeSessionYear = $this->feeSessionYear($record);

                $payment = DB::transaction(function () use ($record, $data, $feeStructureIds, $feeSessionYear): ?FeePayment {
                    app(PromoteStudentsAction::class)->handle([
                        $record->id => [
                            'status' => $data['status'],
                            'class_id' => $data['class_id'] ?? null,
                            'section_id' => $data['section_id'] ?? null,
                            'group_id' => $data['group_id'] ?? null,
                            'roll_no' => $data['roll_no'] ?? null,
                            'remarks' => $data['remarks'] ?? null,
                            'main_optional_subject_ids' => $data['main_optional_subject_ids'] ?? [],
                            'extra_optional_subject_id' => $data['extra_optional_subject_id'] ?? null,
                        ],
                    ], Auth::id());

                    if ($feeStructureIds === []) {
                        return null;
                    }

                    return app(CollectPromotionFeesAction::class)->handle(
                        $record,
                        (int) $data['class_id'],
                        $feeSessionYear,
                        $feeStructureIds,
                        (array) ($data['fee_months'] ?? []),
                        [
                            'amount_paid' => $data['amount_paid'] ?? null,
                            'total_waiver' => $data['total_waiver'] ?? null,
                            'waiver_reason' => $data['waiver_reason'] ?? null,
                            'receipt_no' => $data['receipt_no'] ?? null,
                            'payment_method' => $data['payment_method'] ?? null,
                            'payment_date' => $data['payment_date'] ?? null,
                            'transaction_id' => $data['transaction_id'] ?? null,
                            'received_by' => Auth::id(),
                            ...self::feePackagePaymentOptions($data),
                        ],
                    );
                });

                if ($payment) {
                    Notification::make()
                        ->success()
                        ->title('Fee payment recorded')
                        ->actions([
                            Action::make('downloadSlip')
                                ->label('Download Payment Slip')
                                ->url(route('fee-payments.slip.download', $payment->payment_batch_id))
                                ->openUrlInNewTab()
                                ->button(),
                        ])
                        ->send();
                }

                if ($bookedRollWarning !== null) {
                    Notification::make()
                        ->warning()
                        ->title('বুক করা রোল দেওয়া হয়েছে')
                        ->body($bookedRollWarning)
                        ->persistent()
                        ->send();
                }

                $this->warnAboutDuplicateRolls([$record->id]);
            });
    }

    /**
     * ঐচ্ছিক ফি কালেকশন - Target Class ও নতুন সেশনের fee structure থেকে admin যেগুলো
     * বেছে নেয় (বা একটা Fee Package বেছে নিলে তার সব ফি) সেগুলোর ইনভয়েস তৈরি হয়;
     * টাকা কম দিলে (বা না দিলে) বাকিটা due থাকে। প্যাকেজ নিলে ছাত্রের পুরনো
     * বকেয়াও একই রিসিটে আসে - আগে পরিশোধ, অথবা মওকুফ।
     */
    protected function feeCollectionSection(): SchemaSection
    {
        $context = fn (Get $get, StudentProfile $record): ?array => $this->feeContext($get, $record);
        $afterChange = fn (Set $set, Get $get, StudentProfile $record) => $this->syncFeeAmount($set, $get, $record);

        return SchemaSection::make('Fee Collection')
            ->description('ঐচ্ছিক - কোনো ফি সিলেক্ট না করলে শুধু promote হবে।')
            ->compact()
            ->visible(fn (Get $get): bool => $this->canCollectFees() && in_array($this->statusValue($get), self::ADVANCING_STATUSES, true) && filled($get('class_id')))
            ->schema([
                TextEntry::make('fee_structure_warning')
                    ->hiddenLabel()
                    ->color('warning')
                    ->state(fn (Get $get, StudentProfile $record): string => (Classes::find($get('class_id'))?->name ?? 'এই ক্লাস')
                        .' - '.$this->feeSessionYear($record).' সেশনের কোনো active fee structure নেই। আগে Fee Structure তৈরি করুন, অথবা ফি ছাড়াই promote করুন।')
                    ->visible(fn (Get $get, StudentProfile $record): bool => ! $this->hasFeeStructures($get, $record)),

                self::feePackageSelect($context, $afterChange)
                    ->visible(fn (Get $get, StudentProfile $record): bool => $this->hasFeeStructures($get, $record) && FeePackage::active()->exists()),

                self::feePackageMissingWarning($context),

                self::feeStructureSelect($context, $afterChange)
                    ->visible(fn (Get $get, StudentProfile $record): bool => $this->hasFeeStructures($get, $record)),

                self::feeMonthsSelect($afterChange),

                self::previousDuesSection($context, $afterChange),

                TextEntry::make('fee_total_payable')
                    ->label('Total Payable')
                    ->helperText('নির্ধারিত Discount এবং আগে পরিশোধ করা টাকা বাদ দিয়ে')
                    ->state(fn (Get $get, StudentProfile $record): string => '৳'.number_format($this->feeBill($get, $record)['previous_taken'] + $this->feeBill($get, $record)['new_fees_due'], 2))
                    ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get)),

                self::totalWaiverInput(fn (Get $get, StudentProfile $record): float => $this->feeBill($get, $record)['new_fees_due'])
                    ->afterStateUpdated($afterChange)
                    ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get)),

                TextInput::make('amount_paid')
                    ->label('Amount Received')
                    ->helperText('Discount বাদ দিয়ে নিজে থেকে বসে। কম দিলে বাকিটা due থাকবে; ০ বা খালি রাখলে (আর কোনো Discount না দিলে) শুধু ইনভয়েস তৈরি হবে।')
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0)
                    ->maxValue(fn (Get $get, StudentProfile $record): float => $this->feeBill($get, $record)['payable'])
                    ->live(onBlur: true)
                    ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get)),

                self::waiverReasonInput(),

                Select::make('payment_method')
                    ->label('Payment Method')
                    ->options(PaymentMethod::class)
                    ->required(fn (Get $get): bool => $this->isReceivingPayment($get))
                    ->visible(fn (Get $get): bool => $this->isReceivingPayment($get)),

                TextInput::make('receipt_no')
                    ->label('Receipt No.')
                    ->required(fn (Get $get): bool => $this->isReceivingPayment($get))
                    ->rules([Rule::unique(FeePayment::class, 'receipt_no')])
                    ->visible(fn (Get $get): bool => $this->isReceivingPayment($get)),

                DatePicker::make('payment_date')
                    ->label('Payment Date')
                    ->native(false)
                    ->required(fn (Get $get): bool => $this->isReceivingPayment($get))
                    ->visible(fn (Get $get): bool => $this->isReceivingPayment($get)),

                TextInput::make('transaction_id')
                    ->label('Transaction / Cheque No.')
                    ->placeholder('For bKash/Nagad/Cheque')
                    ->visible(fn (Get $get): bool => $this->isReceivingPayment($get)),
            ]);
    }

    /**
     * Target Class বদলালে (সরাসরি বা status বদলের কারণে) তার ওপর নির্ভরশীল সব field
     * নতুন ক্লাস অনুযায়ী রিসেট হয় - ফি সিলেকশনও, কারণ fee structure ক্লাসভিত্তিক।
     */
    protected function resetTargetClassDependents(Set $set, StudentProfile $record, ?int $classId): void
    {
        $groupId = $this->resolveDefaultGroupId($record, $classId);
        $optionalDefaults = $this->resolveDefaultOptionalSubjects($record, $classId, $groupId);

        $set('section_id', null);
        $set('group_id', $groupId);
        $set('main_optional_subject_ids', $optionalDefaults['main_optional_subject_ids']);
        $set('extra_optional_subject_id', $optionalDefaults['extra_optional_subject_id']);
        $set('fee_package_id', null);
        $set('fee_structure_ids', []);
        $set('waive_previous_dues', false);
        $set('previous_dues_paid', null);
        $set('total_waiver', null);
        $set('amount_paid', null);
    }

    /**
     * Promoted বা Repeated - দুই ক্ষেত্রেই student নতুন সেশনে যায়, তাই ফি সবসময়
     * পরের সেশন বছরের fee structure থেকে আসে।
     */
    protected function feeSessionYear(StudentProfile $record): int
    {
        return $record->session_year + 1;
    }

    /**
     * @return array{student: StudentProfile, class_id: int, session_year: int}|null
     */
    protected function feeContext(Get $get, StudentProfile $record): ?array
    {
        return $get('class_id')
            ? ['student' => $record, 'class_id' => (int) $get('class_id'), 'session_year' => $this->feeSessionYear($record)]
            : null;
    }

    protected function hasFeeStructures(Get $get, StudentProfile $record): bool
    {
        return $this->collectPromotionFees()
            ->availableStructures($get('class_id') ? (int) $get('class_id') : null, $this->feeSessionYear($record))
            ->isNotEmpty();
    }

    /**
     * One action instance per request, so its per-class fee structure lookup
     * is reused by every form closure instead of being re-queried each time.
     */
    protected function collectPromotionFees(): CollectPromotionFeesAction
    {
        return $this->collectPromotionFees ??= app(CollectPromotionFeesAction::class);
    }

    /**
     * Cash, a discount or waived old dues make a receipt, so they need the payment details.
     */
    protected function isReceivingPayment(Get $get): bool
    {
        return self::hasFeeStructureSelected($get)
            && ((float) $get('amount_paid') > 0 || (float) $get('total_waiver') > 0 || ($get('waive_previous_dues') && self::canWaivePreviousFeeDues()));
    }

    /**
     * @return array{new_fees_due: float, previous_due: float, previous_taken: float, discount: float, payable: float}
     */
    protected function feeBill(Get $get, StudentProfile $record): array
    {
        return self::feePackageBill($this->feeContext($get, $record), $get);
    }

    /**
     * Fill the amount with what is left to pay - old dues being taken, the
     * selected fees and months, less any discount (empty when no fee is chosen).
     */
    protected function syncFeeAmount(Set $set, Get $get, StudentProfile $record): void
    {
        if (! self::hasFeeStructureSelected($get)) {
            $set('total_waiver', null);
            $set('amount_paid', null);

            return;
        }

        $set('amount_paid', number_format($this->feeBill($get, $record)['payable'], 2, '.', ''));
    }

    /**
     * The status Select casts its state to a PromotionStatus instance once touched, but holds
     * the plain string value straight after fillForm() - normalize before comparing either way.
     */
    protected function statusValue(Get $get): ?string
    {
        $status = $get('status');

        return $status instanceof PromotionStatus ? $status->value : $status;
    }

    /**
     * Null means there is no active class ahead of the student's current one - i.e. this
     * is the school's terminal class (e.g. Class 10) and the student is graduating, not
     * moving to another class. Callers must not fall back to the student's own class here.
     */
    protected function resolveNextClassId(StudentProfile $record): ?int
    {
        $current = $record->class;

        if (! $current) {
            return null;
        }

        return Classes::active()
            ->where('order', '>', $current->order)
            ->orderBy('order')
            ->value('id');
    }

    /**
     * Groups are shared across classes (via the class_groups pivot), so a student's current
     * group_id is the same row the target class would use - reuse it only if the target
     * class actually offers that group; otherwise the admin picks fresh.
     */
    protected function resolveDefaultGroupId(StudentProfile $record, ?int $targetClassId): ?int
    {
        if (! $targetClassId || ! $record->current_group_id) {
            return null;
        }

        $targetClass = Classes::find($targetClassId);

        if (! $targetClass?->has_group) {
            return null;
        }

        $hasSameGroup = $targetClass->groups()
            ->where('groups.id', $record->current_group_id)
            ->where('groups.is_active', true)
            ->exists();

        return $hasSameGroup ? $record->current_group_id : null;
    }

    /**
     * @return array{main_optional_subject_ids: list<int>, extra_optional_subject_id: ?int}
     */
    protected function resolveDefaultOptionalSubjects(StudentProfile $record, ?int $classId, ?int $groupId): array
    {
        return app(ResolveDefaultPromotionOptionalSubjects::class)->execute($record, $classId, $groupId);
    }

    /**
     * নির্বাচিত target class + group-এ কয়টা main optional subject বাছাই করতে হবে।
     */
    protected function mainOptionalCount(Get $get): int
    {
        return ClassGroup::mainOptionalCount(
            $get('class_id') ? (int) $get('class_id') : null,
            $get('group_id') ? (int) $get('group_id') : null,
        );
    }

    protected function promotionRolls(): ResolvePromotionRollAction
    {
        return $this->promotionRolls ??= app(ResolvePromotionRollAction::class);
    }

    /**
     * When rolls are booked and the new class numbers them per section, the
     * student goes to the same-named section of the new class by default.
     */
    protected function resolveDefaultSectionId(StudentProfile $record, ?int $targetClassId): ?int
    {
        $targetClass = $targetClassId ? Classes::find($targetClassId) : null;

        if (! $targetClass
            || ! $this->promotionRolls()->appliesTo($record)
            || $this->promotionRolls()->scopeFor($record, $targetClass) !== PromotionRollScope::Section
            || ! $record->section) {
            return null;
        }

        return Section::query()
            ->active()
            ->where('class_id', $targetClass->id)
            ->where('name', $record->section->name)
            ->value('id');
    }

    /**
     * Re-fill the roll after the status, class or section changed - only
     * when this class books rolls (otherwise a typed roll is left alone).
     */
    protected function refillBookedRoll(Set $set, Get $get, StudentProfile $record): void
    {
        if (! $this->promotionRolls()->appliesTo($record)) {
            return;
        }

        $status = $this->statusValue($get);

        if (! in_array($status, self::ADVANCING_STATUSES, true)) {
            return;
        }

        $targetClass = $get('class_id') ? Classes::find($get('class_id')) : null;

        if ($targetClass && blank($get('section_id')) && ($sectionId = $this->resolveDefaultSectionId($record, $targetClass->id))) {
            $set('section_id', $sectionId);
        }

        $set('roll_no', $this->promotionRolls()->suggestedRoll(
            $record,
            $status,
            $targetClass,
            $get('section_id') ? (int) $get('section_id') : null,
        ));
    }

    protected function isRollLocked(Get $get, StudentProfile $record): bool
    {
        return $this->promotionRolls()->isLocked(
            $record,
            (string) $this->statusValue($get),
            $get('class_id') ? Classes::find($get('class_id')) : null,
        );
    }

    protected function bookedRollConflict(Get $get, StudentProfile $record, mixed $roll): ?string
    {
        $targetClass = $get('class_id') ? Classes::find($get('class_id')) : null;

        if (! $targetClass || blank($roll) || ! in_array($this->statusValue($get), self::ADVANCING_STATUSES, true)) {
            return null;
        }

        return $this->promotionRolls()->conflict(
            $record,
            (string) $this->statusValue($get),
            $targetClass,
            $get('section_id') ? (int) $get('section_id') : null,
            (int) $roll,
        );
    }

    /**
     * e.g. "Fail (3 বিষয়ে) · GPA 0.00 · Class rank 24 · Section rank 11".
     */
    protected function previousResultText(StudentProfile $record): ?string
    {
        $result = $this->promotionRolls()->resultFor($record);

        if ($result === null) {
            return null;
        }

        $failedCount = $result['passed'] ? null : $this->promotionRolls()->failedSubjectCount($record);

        return collect([
            $result['passed'] ? 'Pass' : 'Fail'.($failedCount ? " ({$failedCount} বিষয়ে)" : ''),
            'GPA '.number_format($result['gpa'], 2),
            $result['class_rank'] !== null ? 'Class rank '.$result['class_rank'] : null,
            $result['section_rank'] !== null ? 'Section rank '.$result['section_rank'] : null,
        ])->filter()->implode(' · ');
    }

    protected function resolveMeritRoll(StudentProfile $record): ?int
    {
        $mainExamId = Exam::where('class_id', $record->current_class_id)
            ->where('session_year', $record->session_year)
            ->whereHas('examType.examTypeConfig', fn ($query) => $query->where('type', ExamConfigType::Main))
            ->value('id');

        if (! $mainExamId) {
            return null;
        }

        return StudentMeritRanking::where('exam_id', $mainExamId)
            ->where('student_id', $record->id)
            ->value('class_rank');
    }

    protected function resolveClass(): ?Classes
    {
        return $this->classId ? Classes::find($this->classId) : null;
    }

    /**
     * একই ক্লাস + section + session-এ একই রোল থাকলে promote আটকায় না -
     * শুধু সতর্ক করে, যাতে admin চাইলে রোল বদলাতে পারে।
     *
     * @param  array<int, int>  $studentIds
     */
    protected function warnAboutDuplicateRolls(array $studentIds): void
    {
        $duplicates = app(FindDuplicateRollsAction::class)->handle($studentIds);

        if ($duplicates->isEmpty()) {
            return;
        }

        Notification::make()
            ->warning()
            ->title('একই রোল একাধিক student-এর')
            ->body(new HtmlString(
                $duplicates->map(fn (string $line): string => e($line))->implode('<br>')
                .'<br><br>Promote হয়ে গেছে - চাইলে Student Profile থেকে রোল বদলাতে পারেন।'
            ))
            ->persistent()
            ->send();
    }
}
