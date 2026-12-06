<?php

namespace Database\Seeders\Exams;

use App\Actions\CalculateExamRankings;
use App\Actions\CopySubjectMergesToExamAction;
use App\Actions\ResolveEligibleStudentsForSubject;
use App\Enums\AttendanceMarksMethod;
use App\Enums\CountMethod;
use App\Enums\ExamConfigType;
use App\Enums\ResultComponentSource;
use App\Enums\ResultRounding;
use App\Enums\SubjectType;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\ExamTypeConfig;
use App\Models\ResultRule;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\Subject;
use App\Services\WorkingDaysCalculator;
use App\Support\SubjectDefinitions;
use Database\Seeders\Helpers\AttendanceSeedHelper;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One college class's Tutorial and the term exam it feeds (Half Yearly /
 * Pre-test), with the result rule Tutorial 15 + term exam 75 + Attendance
 * 10 = 100. Every syllabus subject is examined whole (Bangla, Physics - not
 * their papers). An exam that has ended gets marks, is published and has
 * its results calculated.
 */
abstract class CollegeExamSeeder extends Seeder
{
    public const TUTORIAL = 'Tutorial';

    public const TUTORIAL_TOTAL = 15;

    public const TUTORIAL_PASS_MARK = 5;

    /** Share of the class passing the Tutorial (every subject). */
    public const TUTORIAL_PASS_SHARE = 0.97;

    /** Share of the class passing every subject of the term exam. */
    public const TERM_PASS_SHARE = 0.90;

    /** Share of the class absent in one subject of the term exam. */
    public const TERM_ABSENT_SHARE = 0.02;

    /** Attendance part: "present at least %" => marks, out of 10; 4 to pass. */
    public const ATTENDANCE_SLABS = [
        ['min_percent' => 90, 'marks' => 10],
        ['min_percent' => 80, 'marks' => 9],
        ['min_percent' => 70, 'marks' => 8],
        ['min_percent' => 60, 'marks' => 7],
        ['min_percent' => 50, 'marks' => 6],
        ['min_percent' => 45, 'marks' => 5],
        ['min_percent' => 40, 'marks' => 4],
    ];

    public const ATTENDANCE_PASS_MARKS = 4;

    public function __construct(
        private readonly CopySubjectMergesToExamAction $copySubjectMergesToExam,
        private readonly ResolveEligibleStudentsForSubject $resolveEligibleStudents,
        private readonly CalculateExamRankings $calculateExamRankings,
    ) {}

    abstract protected function className(): string;

    abstract protected function sessionYear(): int;

    /**
     * The term exam the Tutorial feeds: "Half Yearly" or "Pre-test".
     */
    abstract protected function termExamType(): string;

    abstract protected function ruleName(): string;

    /**
     * The day each exam's routine starts from, keyed by exam type name.
     *
     * @return array<string, string>
     */
    abstract protected function startDates(): array;

    /**
     * The term exam's first counted attendance day; null = its session's first day.
     */
    protected function attendanceFrom(): ?string
    {
        return null;
    }

    public function run(): void
    {
        $class = Classes::where('name', $this->className())->first();

        if (! $class) {
            return;
        }

        AttendanceSeedHelper::ensureWeekendDaysConfigured();

        DB::transaction(function () use ($class): void {
            $tutorialType = $this->examType(self::TUTORIAL, CountMethod::BestN, 3);
            $termType = $this->examType($this->termExamType(), CountMethod::All, null);

            $this->seedResultRule($class, $tutorialType, $termType);

            $slots = $this->scheduleSlots($class);

            if ($slots === []) {
                return;
            }

            $tutorial = $this->seedExam($class, $tutorialType, $slots, isTutorial: true);
            $term = $this->seedExam($class, $termType, $slots, isTutorial: false);

            if ($this->attendanceFrom() !== null) {
                $term->update(['attendance_from' => $this->attendanceFrom()]);
            }

            foreach ([$tutorial, $term] as $exam) {
                if ($exam->is_published) {
                    $this->calculateExamRankings->execute($exam);
                }
            }
        });
    }

    private function examType(string $name, CountMethod $countMethod, ?int $bestNCount): ExamType
    {
        $examType = ExamType::firstOrCreate(['name' => $name], ['is_active' => true]);

        ExamTypeConfig::firstOrCreate(
            ['exam_type_id' => $examType->id],
            ['type' => ExamConfigType::General, 'count_method' => $countMethod, 'best_n_count' => $bestNCount],
        );

        return $examType;
    }

    /**
     * Tutorial 15% + term exam 75% + Attendance 10% (steps, 4 to pass) -
     * each part passed on its own.
     */
    private function seedResultRule(Classes $class, ExamType $tutorialType, ExamType $termType): void
    {
        $rule = ResultRule::firstOrCreate(
            ['name' => $this->ruleName()],
            [
                'target_exam_type_id' => $termType->id,
                'full_marks' => 100,
                'rounding' => ResultRounding::Nearest,
                'round_each_component' => false,
                'show_on_marksheet' => true,
                'show_on_tabulation_sheet' => true,
                'show_on_result_report' => true,
            ],
        );

        $rule->components()->updateOrCreate(
            ['source' => ResultComponentSource::Exam, 'exam_type_id' => $tutorialType->id],
            ['weight_percent' => 15, 'must_pass' => true, 'count_method' => CountMethod::All, 'sort_order' => 0],
        );

        $rule->components()->updateOrCreate(
            ['source' => ResultComponentSource::Exam, 'exam_type_id' => $termType->id],
            ['weight_percent' => 75, 'must_pass' => true, 'count_method' => CountMethod::All, 'sort_order' => 1],
        );

        $rule->components()->updateOrCreate(
            ['source' => ResultComponentSource::Attendance, 'exam_type_id' => null],
            [
                'weight_percent' => 10,
                'must_pass' => true,
                'attendance_method' => AttendanceMarksMethod::Slab,
                'attendance_slabs' => self::ATTENDANCE_SLABS,
                'count_late_as_present' => true,
                'count_leave_as_present' => true,
                'pass_marks' => self::ATTENDANCE_PASS_MARKS,
                'sort_order' => 2,
            ],
        );

        $rule->classes()->syncWithoutDetaching([$class->id]);
    }

    /**
     * The exam's subjects in routine order, one list per exam day: each
     * all-group compulsory subject on its own day, then the group subjects
     * side by side (Physics with Accounting and Economics), then the 4th-only
     * subjects.
     *
     * @return list<list<int>>
     */
    private function scheduleSlots(Classes $class): array
    {
        $records = ClassGroupSubject::query()
            ->where('class_id', $class->id)
            ->with('subject')
            ->get()
            ->filter(fn (ClassGroupSubject $record): bool => $record->subject !== null)
            ->sortBy(fn (ClassGroupSubject $record): int => (int) $record->subject->sort_order)
            ->values();

        // A syllabus set up before Bangla / English got "Paper Of" still lists their
        // papers next to the main subject - the exam takes the main subject only.
        $syllabusSubjectIds = $records->pluck('subject_id')->map(fn (mixed $id): int => (int) $id);
        $records = $records
            ->reject(fn (ClassGroupSubject $record): bool => $record->subject->parent_subject_id !== null
                && $syllabusSubjectIds->contains((int) $record->subject->parent_subject_id))
            ->values();

        $isCompulsory = fn (ClassGroupSubject $record): bool => $record->subject_type === SubjectType::Compulsory;
        $forAllGroups = $records->filter(fn (ClassGroupSubject $record): bool => $record->group_id === null);

        $groupLists = $records
            ->reject(fn (ClassGroupSubject $record): bool => $record->group_id === null)
            ->groupBy('group_id')
            ->map(fn (Collection $groupRecords): Collection => $groupRecords
                ->sortBy(fn (ClassGroupSubject $record): int => $isCompulsory($record) ? 0 : 1)
                ->pluck('subject_id')
                ->values());

        $slots = $forAllGroups->filter($isCompulsory)->map(fn (ClassGroupSubject $record): array => [$record->subject_id])->values()->all();

        for ($index = 0; $index < ($groupLists->max(fn (Collection $subjectIds): int => $subjectIds->count()) ?? 0); $index++) {
            $slots[] = $groupLists->map(fn (Collection $subjectIds): ?int => $subjectIds->get($index))->filter()->values()->all();
        }

        foreach ($forAllGroups->reject($isCompulsory) as $record) {
            $slots[] = [$record->subject_id];
        }

        $placed = [];

        return collect($slots)
            ->map(function (array $subjectIds) use (&$placed): array {
                $subjectIds = array_values(array_diff(array_map('intval', $subjectIds), $placed));
                $placed = [...$placed, ...$subjectIds];

                return $subjectIds;
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @param  list<list<int>>  $slots
     */
    private function seedExam(Classes $class, ExamType $examType, array $slots, bool $isTutorial): Exam
    {
        $startDate = $this->startDates()[$examType->name];

        $exam = Exam::firstOrCreate(
            ['exam_type_id' => $examType->id, 'class_id' => $class->id, 'session_year' => $this->sessionYear()],
            ['start_date' => $startDate, 'end_date' => $startDate, 'is_published' => false],
        );

        foreach (array_merge(...$slots) as $subjectId) {
            $this->seedSubjectConfig($exam, $subjectId, $isTutorial);
        }

        $this->copySubjectMergesToExam->handle($exam);
        $this->seedSchedule($exam, $slots, Carbon::parse($startDate));

        $exam->refresh();
        $hasEnded = $exam->end_date->lt(Carbon::today());

        if ($hasEnded) {
            $this->seedMarks($exam, $isTutorial);
        }

        if ($exam->is_published !== $hasEnded) {
            $exam->update(['is_published' => $hasEnded]);
        }

        return $exam;
    }

    /**
     * Tutorial: written 15, pass 5. Term exam, by the college subject list:
     * practical subjects 75 (written 50 / MCQ 25), others 100 (written 70 /
     * MCQ 30, or written 100 without MCQ) - every part passed on its own.
     */
    private function seedSubjectConfig(Exam $exam, int $subjectId, bool $isTutorial): void
    {
        $subject = Subject::find($subjectId);
        $definition = collect(SubjectDefinitions::college())->firstWhere('name', $subject->name);
        $hasMcq = (bool) ($definition['has_mcq'] ?? $subject->has_mcq);
        $hasPractical = (bool) ($definition['has_practical'] ?? $subject->has_practical);

        [$writtenTotal, $writtenPass, $mcqTotal, $mcqPass, $total, $pass] = match (true) {
            $isTutorial => [self::TUTORIAL_TOTAL, self::TUTORIAL_PASS_MARK, null, null, self::TUTORIAL_TOTAL, self::TUTORIAL_PASS_MARK],
            $hasPractical => [50, 17, 25, 8, 75, 25],
            $hasMcq => [70, 23, 30, 10, 100, 33],
            default => [100, 33, null, null, 100, 33],
        };

        ExamSubjectConfig::firstOrCreate(
            ['exam_id' => $exam->id, 'subject_id' => $subjectId],
            [
                'written_total' => $writtenTotal,
                'written_pass_mark' => $writtenPass,
                'mcq_total' => $mcqTotal,
                'mcq_pass_mark' => $mcqPass,
                'practical_total' => null,
                'practical_pass_mark' => null,
                'total_marks' => $total,
                'pass_mark' => $pass,
                'check_written_pass' => true,
                'check_mcq_pass' => $mcqTotal !== null,
                'check_practical_pass' => false,
            ],
        );
    }

    /**
     * One working day per slot from $start; the exam's dates follow the
     * routine. An exam that already has a routine keeps it.
     *
     * @param  list<list<int>>  $slots
     */
    private function seedSchedule(Exam $exam, array $slots, Carbon $start): void
    {
        if (! ExamSchedule::where('exam_id', $exam->id)->exists()) {
            $calculator = new WorkingDaysCalculator;
            $day = $start->copy();

            foreach ($slots as $subjectIds) {
                while (! $calculator->isWorkingDay($day)) {
                    $day->addDay();
                }

                foreach ($subjectIds as $subjectId) {
                    ExamSchedule::create(['exam_id' => $exam->id, 'subject_id' => $subjectId, 'exam_date' => $day->toDateString()]);
                }

                $day->addDay();
            }
        }

        $dates = ExamSchedule::where('exam_id', $exam->id)->pluck('exam_date');

        $exam->update(['start_date' => $dates->min(), 'end_date' => $dates->max()]);
    }

    /**
     * Marks for every student in each subject they take. Tutorial: all but
     * (1 - TUTORIAL_PASS_SHARE) of the class pass every subject. Term exam:
     * all but (1 - TERM_PASS_SHARE) pass every subject, and TERM_ABSENT_SHARE
     * miss one subject. An exam that already has marks keeps them.
     */
    private function seedMarks(Exam $exam, bool $isTutorial): void
    {
        if (StudentResult::where('exam_id', $exam->id)->exists()) {
            return;
        }

        $configs = ExamSubjectConfig::where('exam_id', $exam->id)->get();

        $studentsBySubject = $configs->mapWithKeys(fn (ExamSubjectConfig $config): array => [
            $config->subject_id => $this->resolveEligibleStudents->execute((int) $exam->class_id, (int) $config->subject_id, (int) $exam->session_year),
        ]);

        $subjectIdsByStudent = [];

        foreach ($studentsBySubject as $subjectId => $students) {
            foreach ($students as $student) {
                $subjectIdsByStudent[$student->id][] = (int) $subjectId;
            }
        }

        $studentIds = collect(array_keys($subjectIdsByStudent))->shuffle()->values();
        $studentCount = $studentIds->count();
        $passShare = $isTutorial ? self::TUTORIAL_PASS_SHARE : self::TERM_PASS_SHARE;
        $failCount = $studentCount - (int) ceil($studentCount * $passShare);
        $absentCount = $isTutorial ? 0 : (int) round($studentCount * self::TERM_ABSENT_SHARE);

        // student_id => the one subject they fail / are absent in
        $failingSubjects = $studentIds->take($failCount)
            ->mapWithKeys(fn (int $studentId): array => [$studentId => collect($subjectIdsByStudent[$studentId])->random()]);
        $absentSubjects = $studentIds->slice($failCount, $absentCount)
            ->mapWithKeys(fn (int $studentId): array => [$studentId => collect($subjectIdsByStudent[$studentId])->random()]);

        $rows = [];

        foreach ($configs as $config) {
            /** @var Collection<int, StudentProfile> $students */
            $students = $studentsBySubject->get($config->subject_id) ?? collect();

            foreach ($students as $student) {
                $isAbsent = $absentSubjects->get($student->id) === (int) $config->subject_id;
                $passes = $failingSubjects->get($student->id) !== (int) $config->subject_id;

                $rows[] = $this->resultRow($exam, $config, $student, $isAbsent, $passes);
            }
        }

        collect($rows)->chunk(500)->each(fn (Collection $chunk) => StudentResult::insert($chunk->all()));
    }

    /**
     * @return array<string, mixed>
     */
    private function resultRow(Exam $exam, ExamSubjectConfig $config, StudentProfile $student, bool $isAbsent, bool $passes): array
    {
        $writtenMarks = $isAbsent ? null : self::partMarks((int) $config->written_total, (int) $config->written_pass_mark, $passes);
        $mcqMarks = $isAbsent || $config->mcq_total === null ? null : self::partMarks((int) $config->mcq_total, (int) $config->mcq_pass_mark, true);

        return [
            'exam_id' => $exam->id,
            'subject_id' => $config->subject_id,
            'student_id' => $student->id,
            'class_id' => $exam->class_id,
            'mcq_marks' => $mcqMarks,
            'written_marks' => $writtenMarks,
            'practical_marks' => null,
            'total_marks' => (float) (($writtenMarks ?? 0) + ($mcqMarks ?? 0)),
            'is_absent' => $isAbsent,
            // Absent in the whole subject means absent in both parts too (as StudentResult's saving hook sets it).
            'is_theory_absent' => $isAbsent,
            'is_practical_absent' => $isAbsent,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * A part's marks: passing gets 40-95% (never below its pass mark), failing
     * stays below the pass mark - and a failed part fails the subject.
     */
    public static function partMarks(int $total, int $passMark, bool $passes): int
    {
        if (! $passes) {
            return fake()->numberBetween(0, max(0, $passMark - 1));
        }

        $lowest = max($passMark, (int) ceil($total * 0.40));

        return fake()->numberBetween($lowest, max($lowest, (int) floor($total * 0.95)));
    }
}
