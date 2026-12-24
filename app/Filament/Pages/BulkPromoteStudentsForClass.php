<?php

namespace App\Filament\Pages;

use App\Actions\CollectPromotionFeesAction;
use App\Actions\FindDuplicateRollsAction;
use App\Actions\PromoteStudentsAction;
use App\Actions\ResolveDefaultPromotionOptionalSubjects;
use App\Actions\ResolvePromotionRollAction;
use App\Enums\ExamConfigType;
use App\Enums\Permissions\ProfilePermission;
use App\Enums\PromotionRollScope;
use App\Enums\PromotionStatus;
use App\Filament\Concerns\DescribesPromotionSession;
use App\Filament\Concerns\RequiresPermission;
use App\Models\Classes;
use App\Models\ClassGroup;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\FeePackage;
use App\Models\FeeStructure;
use App\Models\Section;
use App\Models\StudentFeeInvoice;
use App\Models\StudentMeritRanking;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Livewire\Attributes\Url;

class BulkPromoteStudentsForClass extends Page
{
    use DescribesPromotionSession;
    use RequiresPermission;

    protected static function requiredPermission(): BackedEnum
    {
        return ProfilePermission::PROMOTE_STUDENTS;
    }

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament.pages.bulk-promote-students-for-class';

    #[Url(as: 'classId')]
    public int $classId = 0;

    #[Url(as: 'year')]
    public int $year = 0;

    /** @var array<int, array<string, mixed>> */
    public array $promotions = [];

    public bool $hasMainExamResults = false;

    /**
     * The class keeps each student's current roll on promotion (Class →
     * Roll On Promotion) instead of the Main exam merit rank.
     */
    public bool $keepsCurrentRoll = false;

    /** Class rank keyed by student_id - also read by the blade to show graduating students their final merit rank. */
    public Collection $meritRanks;

    /**
     * The class gives passed students their merit roll and failed students
     * the next free roll (Class → Roll On Promotion).
     */
    public bool $booksRolls = false;

    /**
     * Merit rolls that may not be changed, keyed by student_id - passed
     * students when the class locks their roll.
     *
     * @var array<int, int>
     */
    public array $lockedRolls = [];

    /**
     * A row with this status is left out of this promotion (offered to class
     * teachers, who may only promote, so they can pass over a student).
     */
    public const SKIP_STATUS = 'skip';

    /**
     * Optional: the new class's invoices made for every promoted student -
     * a package (its fees are ticked) and / or fees, and the months of the
     * monthly ones. No money is taken here.
     */
    public ?int $invoicePackageId = null;

    /** @var list<int|string> */
    public array $invoiceStructureIds = [];

    /** @var list<int|string> */
    public array $invoiceMonths = [1];

    /**
     * Per-request memo. The blade asks for the same class / section / group /
     * optional-subject options once per student row, so without this every
     * render ran several queries per student.
     *
     * @var array<string, mixed>
     */
    private array $memo = [];

    protected function memoize(string $key, Closure $resolver): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $resolver();
        }

        return $this->memo[$key];
    }

    protected function classById(?int $classId): ?Classes
    {
        return $classId ? $this->memoize("class.{$classId}", fn (): ?Classes => Classes::find($classId)) : null;
    }

    public function mount(): void
    {
        abort_unless($this->classId && $this->year, 404);

        $nextClass = $this->getNextClass();
        $defaultStatus = $nextClass ? PromotionStatus::Promoted : PromotionStatus::Graduated;
        $students = $this->getStudents();
        $this->meritRanks = $this->getMainExamMeritRanks($this->year);

        $this->hasMainExamResults = $this->meritRanks->isNotEmpty();
        $this->keepsCurrentRoll = (bool) $this->resolveClass()?->keepsRollOnPromotion();

        $currentSelections = StudentOptionalSubject::where('class_id', $this->classId)
            ->whereIn('student_id', $students->pluck('id'))
            ->get()
            ->groupBy('student_id');

        foreach ($students as $student) {
            $groupId = $this->resolveDefaultGroupId($student, $nextClass?->id);
            $optionalDefaults = $this->resolveDefaultOptionalSubjects(
                $student,
                $nextClass?->id,
                $groupId,
                $currentSelections->get($student->id, new EloquentCollection),
            );

            $this->promotions[$student->id] = [
                'status' => $defaultStatus->value,
                'class_id' => $nextClass?->id,
                'section_id' => $this->resolveDefaultSectionId($student, $nextClass),
                'group_id' => $groupId,
                'main_optional_subject_ids' => $optionalDefaults['main_optional_subject_ids'],
                'extra_optional_subject_id' => $optionalDefaults['extra_optional_subject_id'],
                'roll_no' => $defaultStatus === PromotionStatus::Promoted
                    ? ($this->keepsCurrentRoll ? $student->roll_no : $this->meritRanks->get($student->id))
                    : null,
                'remarks' => null,
            ];
        }

        $this->booksRolls = (bool) $this->resolveClass()?->booksRollsOnPromotion();

        if ($this->booksRolls && $defaultStatus === PromotionStatus::Promoted) {
            $this->fillBookedRolls($students, $nextClass);
        }

        $this->afterRowsFilled($students);

        if ($nextClass?->default_fee_package_id && $this->canCreateInvoices() && $this->getInvoiceStructures()->isNotEmpty()) {
            $this->invoicePackageId = $nextClass->default_fee_package_id;
            $this->updatedInvoicePackageId();
        }
    }

    /**
     * Called once every row has its defaults - a narrower page adjusts them here.
     *
     * @param  EloquentCollection<int, StudentProfile>  $students
     */
    protected function afterRowsFilled(EloquentCollection $students): void {}

    /**
     * @return array<string, string>
     */
    public function statusOptions(): array
    {
        return collect(PromotionStatus::cases())
            ->mapWithKeys(fn (PromotionStatus $status): array => [$status->value => $status->getLabel()])
            ->all();
    }

    /**
     * Whether the "create invoices" part is offered to this user.
     */
    public function canCreateInvoices(): bool
    {
        return true;
    }

    /**
     * The next class's active fee structures of the new session - what the
     * invoices can be made for.
     *
     * @return Collection<int, FeeStructure>
     */
    public function getInvoiceStructures(): Collection
    {
        $nextClass = $this->getNextClass();

        return $this->memoize('invoiceStructures', fn (): Collection => $nextClass
            ? app(CollectPromotionFeesAction::class)->availableStructures($nextClass->id, $this->year + 1)
            : collect());
    }

    /**
     * @return array<int, string>
     */
    public function getInvoicePackageOptions(): array
    {
        return $this->memoize('invoicePackages', fn (): array => FeePackage::active()->orderBy('name')->pluck('name', 'id')->all());
    }

    public function hasMonthlyInvoiceStructureSelected(): bool
    {
        $selected = array_map('intval', array_filter($this->invoiceStructureIds));

        return $this->getInvoiceStructures()
            ->contains(fn (FeeStructure $structure): bool => in_array($structure->id, $selected, true) && $structure->feeType?->is_monthly);
    }

    /**
     * Ticking a package ticks its fees that the new class has a structure for.
     */
    public function updatedInvoicePackageId(): void
    {
        $package = $this->invoicePackageId ? FeePackage::find($this->invoicePackageId) : null;

        $this->invoiceStructureIds = $package
            ? array_map('strval', $package->structuresFor($this->getInvoiceStructures())['structure_ids'])
            : [];
    }

    /**
     * Fees of the chosen package the new class has no structure for.
     */
    public function getInvoicePackageMissingText(): ?string
    {
        $package = $this->invoicePackageId ? FeePackage::find($this->invoicePackageId) : null;

        if (! $package) {
            return null;
        }

        $missing = $package->structuresFor($this->getInvoiceStructures())['missing_fee_types'];

        return $missing === [] ? null : 'নতুন সেশনের Fee Structure-এ নেই, তাই বাদ পড়বে: '.implode(', ', $missing);
    }

    /**
     * Makes the chosen fees' invoices (no payment) for every student
     * promoted into the next class. Students repeating, leaving or sent to
     * another class are left out. Returns how many students got invoices.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function createInvoicesFor(array $rows): int
    {
        $nextClass = $this->getNextClass();
        $structureIds = array_values(array_filter($this->invoiceStructureIds));

        if (! $nextClass || $structureIds === [] || ! $this->canCreateInvoices()) {
            return 0;
        }

        $months = $this->hasMonthlyInvoiceStructureSelected() ? array_values(array_filter($this->invoiceMonths)) : [];
        $studentIds = collect($rows)
            ->filter(fn (array $row): bool => $row['status'] === PromotionStatus::Promoted->value && (int) ($row['class_id'] ?? 0) === $nextClass->id)
            ->keys();

        $collectFees = app(CollectPromotionFeesAction::class);
        $count = 0;

        StudentProfile::with('user')->whereIn('id', $studentIds)->get()->each(function (StudentProfile $student) use ($collectFees, $nextClass, $structureIds, $months, &$count): void {
            $collectFees->handle($student, $nextClass->id, $this->year + 1, $structureIds, $months, ['amount_paid' => 0, 'received_by' => Auth::id()]);
            $count++;
        });

        return $count;
    }

    /**
     * Passed students get their merit roll (locked unless the class lets it
     * be changed); the others, best result first, each get the next free
     * roll of their new class (or section).
     *
     * @param  EloquentCollection<int, StudentProfile>  $students
     */
    protected function fillBookedRolls(EloquentCollection $students, ?Classes $nextClass): void
    {
        $rolls = $this->promotionRolls();
        $nextFree = [];

        $ordered = $students->sortBy(fn (StudentProfile $student): array => [
            $rolls->resultFor($student)['class_rank'] ?? PHP_INT_MAX,
            $student->roll_no ?? PHP_INT_MAX,
            $student->id,
        ]);

        foreach ($ordered as $student) {
            $status = PromotionStatus::Promoted->value;
            $sectionId = $this->promotions[$student->id]['section_id'] ?? null;
            $meritRoll = $rolls->meritRoll($student, $status, $nextClass);

            if ($meritRoll !== null) {
                $this->promotions[$student->id]['roll_no'] = $meritRoll;

                if ($rolls->isLocked($student, $status, $nextClass)) {
                    $this->lockedRolls[$student->id] = $meritRoll;
                }

                continue;
            }

            if (! $nextClass) {
                continue;
            }

            $bucket = $this->rollBucketKey($student, $nextClass, $sectionId);
            $nextFree[$bucket] ??= $rolls->bookedUpTo($student, $nextClass, $sectionId) + 1;
            $this->promotions[$student->id]['roll_no'] = $nextFree[$bucket]++;
        }
    }

    /**
     * When rolls are booked per section, the student goes to the same-named
     * section of the new class by default.
     */
    protected function resolveDefaultSectionId(StudentProfile $student, ?Classes $targetClass): ?int
    {
        if (! $targetClass
            || ! $this->resolveClass()?->booksRollsOnPromotion()
            || $this->promotionRolls()->scopeFor($student, $targetClass) !== PromotionRollScope::Section
            || ! $student->current_section_id) {
            return null;
        }

        $sectionName = Section::whereKey($student->current_section_id)->value('name');

        return $this->getSectionOptions($targetClass->id)->search($sectionName) ?: null;
    }

    /**
     * Students sharing a roll list: same new class, and same section when
     * rolls go per section.
     */
    protected function rollBucketKey(StudentProfile $student, Classes $targetClass, ?int $sectionId): string
    {
        return $targetClass->id.'|'.($this->promotionRolls()->scopeFor($student, $targetClass) === PromotionRollScope::Section ? (int) $sectionId : 'all');
    }

    protected function promotionRolls(): ResolvePromotionRollAction
    {
        return $this->memoize('promotionRolls', fn (): ResolvePromotionRollAction => app(ResolvePromotionRollAction::class));
    }

    /**
     * Groups are shared across classes (via the class_groups pivot), so a student's current
     * group_id is the same row the target class would use - reuse it only if the target
     * class actually offers that group; otherwise the admin picks fresh.
     */
    protected function resolveDefaultGroupId(StudentProfile $student, ?int $targetClassId): ?int
    {
        if (! $targetClassId || ! $student->current_group_id) {
            return null;
        }

        return $this->getGroupOptions($targetClassId)->has($student->current_group_id)
            ? $student->current_group_id
            : null;
    }

    /**
     * @param  EloquentCollection<int, StudentOptionalSubject>|null  $currentSelections  preloaded current-class selections of this student
     * @return array{main_optional_subject_ids: list<int>, extra_optional_subject_id: ?int}
     */
    protected function resolveDefaultOptionalSubjects(StudentProfile $student, ?int $classId, ?int $groupId, ?EloquentCollection $currentSelections = null): array
    {
        return $this->memoize('optionalSubjectsResolver', fn () => app(ResolveDefaultPromotionOptionalSubjects::class))
            ->execute($student, $classId, $groupId, $currentSelections);
    }

    /**
     * New roll = the student's class rank in this class's Main exam for the
     * given session year. Empty when no Main exam (or no ranking) exists -
     * the old roll number is never used as a fallback.
     */
    protected function getMainExamMeritRanks(int $sessionYear): Collection
    {
        $mainExamId = Exam::where('class_id', $this->classId)
            ->where('session_year', $sessionYear)
            ->whereHas('examType.examTypeConfig', fn ($query) => $query->where('type', ExamConfigType::Main))
            ->value('id');

        if (! $mainExamId) {
            return collect();
        }

        return StudentMeritRanking::where('exam_id', $mainExamId)->pluck('class_rank', 'student_id');
    }

    public function updated(string $name): void
    {
        if (Str::is('promotions.*.class_id', $name)) {
            $studentId = (int) explode('.', $name)[1];
            $classId = $this->promotions[$studentId]['class_id'] ?? null;
            $student = StudentProfile::find($studentId);
            $groupId = $student ? $this->resolveDefaultGroupId($student, $classId) : null;

            $this->promotions[$studentId]['section_id'] = null;
            $this->promotions[$studentId]['group_id'] = $groupId;

            $optionalDefaults = $student ? $this->resolveDefaultOptionalSubjects($student, $classId, $groupId) : ['main_optional_subject_ids' => [], 'extra_optional_subject_id' => null];
            $this->promotions[$studentId]['main_optional_subject_ids'] = $optionalDefaults['main_optional_subject_ids'];
            $this->promotions[$studentId]['extra_optional_subject_id'] = $optionalDefaults['extra_optional_subject_id'];

            return;
        }

        // Group ম্যানুয়ালি বদলালে আগের main/extra optional choice আর প্রযোজ্য নয়
        // (ভিন্ন group-এর ভিন্ন optional subject pool) - নতুন করে বেছে নিতে হবে।
        if (Str::is('promotions.*.group_id', $name)) {
            $studentId = (int) explode('.', $name)[1];
            $classId = $this->promotions[$studentId]['class_id'] ?? null;
            $groupId = $this->promotions[$studentId]['group_id'] ?? null;
            $student = StudentProfile::find($studentId);

            $optionalDefaults = $student ? $this->resolveDefaultOptionalSubjects($student, $classId, $groupId) : ['main_optional_subject_ids' => [], 'extra_optional_subject_id' => null];
            $this->promotions[$studentId]['main_optional_subject_ids'] = $optionalDefaults['main_optional_subject_ids'];
            $this->promotions[$studentId]['extra_optional_subject_id'] = $optionalDefaults['extra_optional_subject_id'];
        }
    }

    public function getTitle(): string|Htmlable
    {
        return 'Bulk Promote - '.($this->resolveClass()?->name ?? 'Class');
    }

    public function getBreadcrumbs(): array
    {
        return [
            PromoteStudents::getUrl() => 'Promote',
            PromoteStudentsForClass::getUrl(['classId' => $this->classId, 'year' => $this->year]) => $this->resolveClass()?->name ?? 'Class',
            '' => 'Bulk Promote',
        ];
    }

    public function getBackUrl(): string
    {
        return PromoteStudentsForClass::getUrl(['classId' => $this->classId, 'year' => $this->year]);
    }

    public function getStudents(): EloquentCollection
    {
        return $this->memoize('students', fn (): EloquentCollection => StudentProfile::with('user')
            ->where('current_class_id', $this->classId)
            ->where('session_year', $this->year)
            ->active()
            ->orderBy('roll_no')
            ->get());
    }

    public function resolveClass(): ?Classes
    {
        return $this->classById($this->classId);
    }

    public function getNextClass(): ?Classes
    {
        $current = $this->resolveClass();

        if (! $current) {
            return null;
        }

        return $this->memoize('nextClass', fn (): ?Classes => Classes::active()
            ->where('order', '>', $current->order)
            ->orderBy('order')
            ->first());
    }

    public function getTargetClassOptions(): Collection
    {
        return $this->memoize('targetClassOptions', fn (): Collection => Classes::active()->orderBy('order')->pluck('name', 'id'));
    }

    public function getSectionOptions(?int $classId): Collection
    {
        return $classId
            ? $this->memoize("sections.{$classId}", fn (): Collection => Section::dropdownOptionsByClass($classId))
            : collect();
    }

    public function getGroupOptions(?int $classId): Collection
    {
        if (! $classId) {
            return collect();
        }

        return $this->memoize("groups.{$classId}", function () use ($classId): Collection {
            $class = $this->classById($classId);

            if (! $class?->has_group) {
                return collect();
            }

            return $class->groups()->where('groups.is_active', true)->pluck('groups.name', 'groups.id');
        });
    }

    /**
     * main_optional শুধু নির্বাচিত group-এর নিজস্ব optional subject থেকে বাছা যায়।
     */
    public function getMainOptionalSubjectOptions(?int $classId, ?int $groupId): Collection
    {
        return $this->memoize("mainOptional.{$classId}.{$groupId}", fn (): Collection => ClassGroupSubject::mainOptionalSubjectOptions($classId, $groupId));
    }

    /**
     * নির্বাচিত target class + group-এ কয়টা main optional subject বাছাই করতে হবে -
     * row-এ ততগুলো dropdown দেখানো হয়।
     */
    public function getMainOptionalCount(?int $classId, ?int $groupId): int
    {
        return $this->memoize("mainOptionalCount.{$classId}.{$groupId}", fn (): int => ClassGroup::mainOptionalCount($classId, $groupId));
    }

    /**
     * extra_optional-এর জন্য group-এর optional subject + "All Groups" optional subject।
     */
    public function getExtraOptionalSubjectOptions(?int $classId, ?int $groupId): Collection
    {
        return $this->memoize("extraOptional.{$classId}.{$groupId}", fn (): Collection => ClassGroupSubject::extraOptionalSubjectOptions($classId, $groupId));
    }

    /**
     * Promoted/Repeated কতজন student-এর main optional subject সংখ্যা target
     * class + group-এর নির্ধারিত সংখ্যার সাথে মেলে না - শুধু সতর্ক করার জন্য।
     */
    protected function countMainOptionalMismatches(): int
    {
        return collect($this->promotions)
            ->filter(fn (array $row): bool => in_array($row['status'], [PromotionStatus::Promoted->value, PromotionStatus::Repeated->value], true))
            ->filter(fn (array $row): bool => ClassGroup::mainOptionalCountWarning(
                filled($row['class_id'] ?? null) ? (int) $row['class_id'] : null,
                filled($row['group_id'] ?? null) ? (int) $row['group_id'] : null,
                count(array_filter((array) ($row['main_optional_subject_ids'] ?? []), fn (mixed $subjectId): bool => filled($subjectId))),
            ) !== null)
            ->count();
    }

    /**
     * Whether to show the Section column at all - based on the default target
     * class every student in this bulk batch promotes into, not each row's
     * individually-edited target, so the column doesn't flicker in and out
     * as an admin tweaks one student's target class.
     */
    public function nextClassHasSections(): bool
    {
        $nextClass = $this->getNextClass();

        return $nextClass && $this->getSectionOptions($nextClass->id)->isNotEmpty();
    }

    public function nextClassHasGroups(): bool
    {
        return (bool) $this->getNextClass()?->has_group;
    }

    /**
     * The rows taking part in this promotion - skipped rows left out.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function rowsToPromote(): array
    {
        return array_filter($this->promotions, fn (array $row): bool => ($row['status'] ?? null) !== self::SKIP_STATUS);
    }

    /**
     * Last check before promoting - a page for a narrower user returns a
     * message here when a row asks for something the form would not offer.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    protected function promotionRowsProblem(array $rows): ?string
    {
        return null;
    }

    public function promote(): void
    {
        $rows = $this->rowsToPromote();

        if ($rows === []) {
            Notification::make()
                ->warning()
                ->title('কোনো student বাছাই করা হয়নি')
                ->send();

            return;
        }

        if (($problem = $this->promotionRowsProblem($rows)) !== null) {
            Notification::make()
                ->danger()
                ->title($problem)
                ->send();

            return;
        }

        if ($this->hasMonthlyInvoiceStructureSelected() && array_filter($this->invoiceMonths) === []) {
            Notification::make()
                ->danger()
                ->title('মাসিক ফি-র ইনভয়েসের জন্য অন্তত একটা মাস বাছাই করুন')
                ->send();

            return;
        }

        foreach ($rows as $row) {
            $status = PromotionStatus::from($row['status']);

            if (! in_array($status, [PromotionStatus::Promoted, PromotionStatus::Repeated], true)) {
                continue;
            }

            if (blank($row['class_id']) || blank($row['roll_no'])) {
                Notification::make()
                    ->danger()
                    ->title('Promoted/Repeated সব student-এর জন্য Target Class ও New Roll পূরণ করা আবশ্যক')
                    ->send();

                return;
            }

            $mainSubjectIds = array_values(array_filter((array) ($row['main_optional_subject_ids'] ?? []), fn (mixed $subjectId): bool => filled($subjectId)));

            if (count($mainSubjectIds) !== count(array_unique($mainSubjectIds))) {
                Notification::make()
                    ->danger()
                    ->title('একই Main Optional Subject দুইবার বাছাই করা যাবে না')
                    ->send();

                return;
            }

            if (filled($row['extra_optional_subject_id'] ?? null)
                && in_array((string) $row['extra_optional_subject_id'], array_map('strval', $mainSubjectIds), true)) {
                Notification::make()
                    ->danger()
                    ->title('Main Optional ও Extra Optional Subject একই হতে পারবে না')
                    ->send();

                return;
            }
        }

        $bookedRollWarnings = $this->checkBookedRolls();

        if ($bookedRollWarnings === null) {
            return;
        }

        // Locked merit rolls were put back on the rows.
        $rows = $this->rowsToPromote();

        $mainOptionalCountMismatches = $this->countMainOptionalMismatches();

        $invoicedCount = DB::transaction(function () use ($rows): int {
            app(PromoteStudentsAction::class)->handle($rows, Auth::id());

            return $this->createInvoicesFor($rows);
        });

        Notification::make()
            ->success()
            ->title('Students promoted successfully')
            ->body($invoicedCount > 0 ? "{$invoicedCount} জন student-এর নতুন ক্লাসের ইনভয়েস তৈরি হয়েছে - টাকা Collect Fee থেকে নিন।" : null)
            ->send();

        if ($mainOptionalCountMismatches > 0) {
            Notification::make()
                ->warning()
                ->title("{$mainOptionalCountMismatches} জন student-এর main optional subject নির্ধারিত সংখ্যার সাথে মেলেনি")
                ->body('Student profile থেকে বাকি subject বাছাই করে নিন।')
                ->persistent()
                ->send();
        }

        if ($bookedRollWarnings !== []) {
            Notification::make()
                ->warning()
                ->title('বুক করা রোল দেওয়া হয়েছে')
                ->body(new HtmlString(collect($bookedRollWarnings)->map(fn (string $line): string => e($line))->implode('<br>')))
                ->persistent()
                ->send();
        }

        $this->warnAboutDuplicateRolls(array_keys(array_filter(
            $rows,
            fn (array $row): bool => in_array($row['status'], [PromotionStatus::Promoted->value, PromotionStatus::Repeated->value], true),
        )));

        $this->redirect($this->getBackUrl());
    }

    /**
     * For a class that books rolls: puts locked merit rolls back, then checks
     * every promoted / repeating student's roll against the rolls kept for
     * passed students, the new class and the other rows of this submit.
     * Null when a booked roll stops the promotion (the reasons are shown);
     * otherwise the warnings to show after promoting.
     *
     * @return list<string>|null
     */
    protected function checkBookedRolls(): ?array
    {
        if (! $this->booksRolls) {
            return [];
        }

        $rolls = $this->promotionRolls();
        $students = $this->getStudents()->keyBy('id');
        $takenInBatch = [];
        $conflicts = [];
        $blocks = false;

        foreach ($this->promotions as $studentId => $row) {
            $student = $students->get($studentId);
            $targetClass = $this->classById(filled($row['class_id'] ?? null) ? (int) $row['class_id'] : null);

            if (! $student || ! $targetClass || ! in_array($row['status'], [PromotionStatus::Promoted->value, PromotionStatus::Repeated->value], true)) {
                continue;
            }

            if ($rolls->isLocked($student, $row['status'], $targetClass)) {
                $this->promotions[$studentId]['roll_no'] = $rolls->meritRoll($student, $row['status'], $targetClass);
            }

            $sectionId = filled($row['section_id'] ?? null) ? (int) $row['section_id'] : null;
            $roll = (int) $this->promotions[$studentId]['roll_no'];
            $bucket = $this->rollBucketKey($student, $targetClass, $sectionId);

            $conflict = $rolls->conflict($student, $row['status'], $targetClass, $sectionId, $roll, $takenInBatch[$bucket] ?? []);

            if ($conflict !== null) {
                $conflicts[] = ($student->user?->name ?? "#{$studentId}").': '.$conflict;
                $blocks = $blocks || $rolls->blocksBookedRoll($student);
            }

            $takenInBatch[$bucket][$roll] ??= $student->user?->name ?? "#{$studentId}";
        }

        if ($blocks) {
            Notification::make()
                ->danger()
                ->title('বুক করা রোল দেওয়া যাবে না')
                ->body(new HtmlString(collect($conflicts)->map(fn (string $line): string => e($line))->implode('<br>')))
                ->persistent()
                ->send();

            return null;
        }

        return $conflicts;
    }

    /**
     * Default বকেয়া থাকা student-দের promote আটকায় না - শুধু confirmation-এ জানায়।
     */
    protected function defaultedDuesNotice(): string
    {
        $studentIds = $this->getStudents()->modelKeys();

        $defaulted = StudentFeeInvoice::query()
            ->defaulted()
            ->whereIn('student_id', $studentIds)
            ->selectRaw('COUNT(DISTINCT student_id) as student_count, COALESCE(SUM(default_amount), 0) as total')
            ->first();

        if (! $defaulted || (int) $defaulted->student_count === 0) {
            return '';
        }

        return ' ⚠ এদের মধ্যে '.$defaulted->student_count.' জনের মোট ৳'.number_format((float) $defaulted->total, 2).' default (অনাদায়ী) বকেয়া আছে।';
    }

    public function promoteAction(): Action
    {
        return Action::make('promote')
            ->label('Promote Students')
            ->icon('heroicon-o-check')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Students Promote করবেন?')
            ->modalDescription(fn (): string => 'আপনি কি নিশ্চিত এই '.count($this->rowsToPromote()).' জন student-কে promote করতে চান?'
                .$this->defaultedDuesNotice())
            ->modalSubmitActionLabel('হ্যাঁ, Promote করো')
            ->action(fn () => $this->promote());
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
