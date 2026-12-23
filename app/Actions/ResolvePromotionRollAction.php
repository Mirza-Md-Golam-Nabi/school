<?php

namespace App\Actions;

use App\Enums\BookedRollAction;
use App\Enums\ExamConfigType;
use App\Enums\PromotionRollScope;
use App\Enums\PromotionStatus;
use App\Models\Classes;
use App\Models\Exam;
use App\Models\Section;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Rolls for the "passed students keep their merit roll, failed students get
 * the next free roll" promotion policy (Class → Roll On Promotion). The
 * passed students of the class feeding the new class have rolls 1..n kept
 * for them (their class rank, or section rank when the new class numbers
 * rolls per section) even before they are promoted; everyone else gets the
 * roll after the highest one booked so far, in the order they come.
 *
 * Every setting is read from the class the student is promoted from. One
 * instance remembers the exam results it reads, so a page keeps it for a request.
 */
class ResolvePromotionRollAction
{
    /** @var array<string, Collection<int, array{passed: bool, gpa: float, class_rank: ?int, section_rank: ?int, section_id: ?int}>> */
    private array $results = [];

    /** @var array<string, Collection<int, int>> */
    private array $failedSubjectCounts = [];

    /** @var array<int, ?Classes> */
    private array $classes = [];

    public function __construct(private CalculateExamRankings $calculateExamRankings) {}

    /**
     * Whether the student's class uses this policy.
     */
    public function appliesTo(StudentProfile $student): bool
    {
        return (bool) $this->classById($student->current_class_id)?->booksRollsOnPromotion();
    }

    /**
     * The student's result in their class's Main exam this session, or null
     * when it has none.
     *
     * @return array{passed: bool, gpa: float, class_rank: ?int, section_rank: ?int, section_id: ?int}|null
     */
    public function resultFor(StudentProfile $student): ?array
    {
        return $this->classResults($student->current_class_id, (int) $student->session_year)->get($student->id);
    }

    /**
     * How the new class numbers its rolls: the source class's setting, as far
     * as the new class has that split.
     */
    public function scopeFor(StudentProfile $student, ?Classes $targetClass): PromotionRollScope
    {
        $scope = $this->classById($student->current_class_id)?->promotion_roll_scope ?? PromotionRollScope::WholeClass;

        return match (true) {
            $targetClass === null => PromotionRollScope::WholeClass,
            $scope === PromotionRollScope::Section && Section::dropdownOptionsByClass($targetClass->id)->isNotEmpty() => PromotionRollScope::Section,
            $scope === PromotionRollScope::Group && $targetClass->has_group => PromotionRollScope::Group,
            default => PromotionRollScope::WholeClass,
        };
    }

    /**
     * A passed student promoted keeps the merit roll: their rank in the
     * whole class, or in their section when the new class numbers rolls per section.
     */
    public function meritRoll(StudentProfile $student, string $status, ?Classes $targetClass): ?int
    {
        $result = $this->resultFor($student);

        if ($status !== PromotionStatus::Promoted->value || ! ($result['passed'] ?? false)) {
            return null;
        }

        return $this->scopeFor($student, $targetClass) === PromotionRollScope::Section
            ? $result['section_rank']
            : $result['class_rank'];
    }

    /**
     * Whether the roll box is locked to the merit roll.
     */
    public function isLocked(StudentProfile $student, string $status, ?Classes $targetClass): bool
    {
        $class = $this->classById($student->current_class_id);

        return (bool) $class?->booksRollsOnPromotion()
            && ! $class->promotion_passed_roll_editable
            && $this->meritRoll($student, $status, $targetClass) !== null;
    }

    /**
     * The roll to fill in: the merit roll for a passed student, the next
     * free roll for anyone else - none for a repeating student when the
     * class leaves their roll to be typed.
     */
    public function suggestedRoll(StudentProfile $student, string $status, ?Classes $targetClass, ?int $targetSectionId): ?int
    {
        $class = $this->classById($student->current_class_id);

        if (! $class?->booksRollsOnPromotion() || ! $targetClass) {
            return null;
        }

        if ($status === PromotionStatus::Repeated->value && ! $class->promotion_repeat_next_roll) {
            return null;
        }

        return $this->meritRoll($student, $status, $targetClass)
            ?? $this->bookedUpTo($student, $targetClass, $targetSectionId) + 1;
    }

    /**
     * The highest roll booked in the new class (or section): the rolls kept
     * for the passed students, or a higher one already given.
     */
    public function bookedUpTo(StudentProfile $student, Classes $targetClass, ?int $targetSectionId): int
    {
        return max(
            $this->reservedCount($student, $targetClass, $targetSectionId),
            (int) $this->bucket($student, $targetClass, $targetSectionId)->max('roll_no'),
        );
    }

    /**
     * How many rolls are kept for the passed students of the class feeding
     * the new class - in the given section only when rolls go per section
     * (its passed students are those of the same-named section below).
     */
    public function reservedCount(StudentProfile $student, Classes $targetClass, ?int $targetSectionId): int
    {
        $feeder = Classes::active()
            ->where('order', '<', $targetClass->order)
            ->orderByDesc('order')
            ->first();

        if (! $feeder) {
            return 0;
        }

        $passed = $this->classResults($feeder->id, $this->targetSession($student) - 1)->where('passed', true);

        if ($this->scopeFor($student, $targetClass) !== PromotionRollScope::Section) {
            return $passed->count();
        }

        $sectionName = $targetSectionId ? Section::whereKey($targetSectionId)->value('name') : null;

        if ($sectionName === null) {
            return 0;
        }

        $feederSectionIds = Section::where('class_id', $feeder->id)->where('name', $sectionName)->pluck('id');

        return $passed->whereIn('section_id', $feederSectionIds->all())->count();
    }

    /**
     * Why the roll may not be given, or null when it may: it is kept for the
     * passed students, or someone in the new class (or section) has it.
     * A passed student's own merit roll is always allowed - two students
     * tied on rank share it and are only warned.
     *
     * @param  array<int, string>  $takenInBatch  rolls already given to others on the same submit, keyed by roll
     */
    public function conflict(StudentProfile $student, string $status, Classes $targetClass, ?int $targetSectionId, int $roll, array $takenInBatch = []): ?string
    {
        if (! $this->classById($student->current_class_id)?->booksRollsOnPromotion()) {
            return null;
        }

        if ($roll === $this->meritRoll($student, $status, $targetClass)) {
            return null;
        }

        $reserved = $this->reservedCount($student, $targetClass, $targetSectionId);

        if ($roll <= $reserved) {
            return "রোল {$roll} পাস করা ছাত্রদের জন্য সংরক্ষিত (1-{$reserved})। পরের ফাঁকা রোল: ".($this->bookedUpTo($student, $targetClass, $targetSectionId) + 1);
        }

        $holder = $takenInBatch[$roll] ?? $this->bucket($student, $targetClass, $targetSectionId)
            ->where('roll_no', $roll)
            ->with('user:id,name')
            ->first()?->user?->name;

        return $holder === null ? null : "রোল {$roll} ইতিমধ্যে {$holder}-কে দেওয়া হয়েছে। পরের ফাঁকা রোল: ".($this->bookedUpTo($student, $targetClass, $targetSectionId) + 1);
    }

    /**
     * Whether a booked roll stops the promotion (or only warns).
     */
    public function blocksBookedRoll(StudentProfile $student): bool
    {
        $class = $this->classById($student->current_class_id);

        return (bool) $class?->booksRollsOnPromotion() && $class->promotion_booked_roll_action !== BookedRollAction::Warn;
    }

    /**
     * Number each group of the class after $sourceClass afresh, for the
     * session after $sessionYear: first the students who passed
     * $sourceClass by their class rank, then everyone else in their current
     * roll order (the order they were given the next free roll).
     *
     * @return int how many students got a new roll
     */
    public function renumberByGroup(Classes $sourceClass, int $sessionYear): int
    {
        $targetClass = Classes::active()
            ->where('order', '>', $sourceClass->order)
            ->orderBy('order')
            ->first();

        if (! $targetClass) {
            return 0;
        }

        $passed = $this->classResults($sourceClass->id, $sessionYear)->where('passed', true);
        $changed = 0;

        StudentProfile::query()
            ->with('user:id,name')
            ->where('current_class_id', $targetClass->id)
            ->where('session_year', $sessionYear + 1)
            ->active()
            ->get()
            ->groupBy(fn (StudentProfile $student): string => (string) $student->current_group_id)
            ->each(function (Collection $students) use ($passed, &$changed): void {
                $ordered = $students->sortBy(fn (StudentProfile $student): array => $passed->has($student->id)
                    ? [0, $passed->get($student->id)['class_rank'] ?? PHP_INT_MAX, $student->id]
                    : [1, $student->roll_no ?? PHP_INT_MAX, $student->id])->values();

                foreach ($ordered as $index => $student) {
                    if ((int) $student->roll_no !== $index + 1) {
                        $student->update(['roll_no' => $index + 1]);
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    /**
     * Active students already in the new class and session - in the given
     * section when rolls go per section - other than this student.
     *
     * @return Builder<StudentProfile>
     */
    private function bucket(StudentProfile $student, Classes $targetClass, ?int $targetSectionId): Builder
    {
        return StudentProfile::query()
            ->where('current_class_id', $targetClass->id)
            ->where('session_year', $this->targetSession($student))
            ->whereKeyNot($student->id)
            ->active()
            ->when(
                $this->scopeFor($student, $targetClass) === PromotionRollScope::Section,
                fn (Builder $query) => $query->where('current_section_id', $targetSectionId),
            );
    }

    /**
     * Promoted or repeating, the student goes to the next session.
     */
    private function targetSession(StudentProfile $student): int
    {
        return (int) $student->session_year + 1;
    }

    /**
     * Each student's result in a class's Main exam of a session, keyed by
     * student id - read from the saved merit ranking, so it stays as it was
     * after the students have moved on: a student with a rank and a GPA
     * above 0 passed (a failed student's GPA is 0). The failed subject
     * count is worked out from the marks only for the students asked about.
     *
     * @return Collection<int, array{passed: bool, gpa: float, class_rank: ?int, section_rank: ?int, section_id: ?int}>
     */
    private function classResults(?int $classId, int $sessionYear): Collection
    {
        $key = "{$classId}-{$sessionYear}";

        if (array_key_exists($key, $this->results)) {
            return $this->results[$key];
        }

        $examId = $this->mainExam($classId, $sessionYear)?->id;

        if (! $examId) {
            return $this->results[$key] = collect();
        }

        return $this->results[$key] = StudentMeritRanking::where('exam_id', $examId)
            ->get(['student_id', 'gpa', 'class_rank', 'section_rank', 'section_id'])
            ->mapWithKeys(fn (StudentMeritRanking $ranking): array => [(int) $ranking->student_id => [
                'passed' => $ranking->class_rank !== null && (float) $ranking->gpa > 0,
                'gpa' => (float) $ranking->gpa,
                'class_rank' => $ranking->class_rank !== null ? (int) $ranking->class_rank : null,
                'section_rank' => $ranking->section_rank !== null ? (int) $ranking->section_rank : null,
                'section_id' => $ranking->section_id !== null ? (int) $ranking->section_id : null,
            ]]);
    }

    /**
     * In how many subjects the student failed their class's Main exam this session.
     */
    public function failedSubjectCount(StudentProfile $student): ?int
    {
        $key = "{$student->current_class_id}-{$student->session_year}";

        if (! array_key_exists($key, $this->failedSubjectCounts)) {
            $exam = $this->mainExam($student->current_class_id, (int) $student->session_year);

            $this->failedSubjectCounts[$key] = $exam
                ? collect($this->calculateExamRankings->summarizeStudents($exam))->pluck('failed_subject_count', 'student_id')
                : collect();
        }

        $count = $this->failedSubjectCounts[$key]->get($student->id);

        return $count === null ? null : (int) $count;
    }

    private function mainExam(?int $classId, int $sessionYear): ?Exam
    {
        return $classId
            ? Exam::where('class_id', $classId)
                ->where('session_year', $sessionYear)
                ->whereHas('examType.examTypeConfig', fn ($query) => $query->where('type', ExamConfigType::Main))
                ->first()
            : null;
    }

    private function classById(?int $classId): ?Classes
    {
        if (! $classId) {
            return null;
        }

        return array_key_exists($classId, $this->classes)
            ? $this->classes[$classId]
            : $this->classes[$classId] = Classes::find($classId);
    }
}
