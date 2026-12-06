<?php

namespace Database\Seeders;

use App\Actions\CopySubjectMergesToExamAction;
use App\Enums\ClassLevel;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\ExamSubjectConfig;
use App\Models\ExamType;
use App\Models\Subject;
use App\Services\WorkingDaysCalculator;
use Database\Seeders\Helpers\AttendanceSeedHelper;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ExamSeeder extends Seeder
{
    public function __construct(
        private readonly CopySubjectMergesToExamAction $copySubjectMergesToExam,
    ) {}

    /**
     * Date ranges for each exam type in the given session year — the
     * anchor each exam's subject schedule starts walking from. The actual
     * start_date/end_date stored on the exam are derived from where the
     * per-subject schedule actually lands (see seedExamSchedule()), since
     * Friday/Saturday are skipped and a subject-heavy class may need more
     * days than this range allows — no subject is ever dropped to fit it.
     *
     * @return array<string, array<int, array{start: string, end: string}>>
     */
    private function examSchedule(int $year): array
    {
        return [
            'Half Yearly' => [
                ['start' => "{$year}-06-01", 'end' => "{$year}-06-15"],
            ],
            'Annual' => [
                ['start' => "{$year}-11-01", 'end' => "{$year}-11-15"],
            ],
            'Tutorial' => [
                ['start' => "{$year}-02-10", 'end' => "{$year}-02-15"],
                ['start' => "{$year}-04-20", 'end' => "{$year}-04-25"],
                ['start' => "{$year}-07-15", 'end' => "{$year}-07-20"],
                ['start' => "{$year}-09-20", 'end' => "{$year}-09-25"],
            ],
        ];
    }

    public function run(): void
    {
        AttendanceSeedHelper::ensureWeekendDaysConfigured();

        DB::transaction(function () {
            $examTypes = ExamType::pluck('id', 'name');
            // College (Class 11-12) exams are seeded by their own seeder - their session
            // runs July-June, so this January-December schedule does not fit them.
            $classes = Classes::where('level', '!=', ClassLevel::College)->get();
            $calculator = new WorkingDaysCalculator;

            foreach ($classes as $class) {
                $sessionYear = $class->currentSessionYear();
                $schedule = $this->examSchedule($sessionYear);

                // Half Yearly itself, and every Tutorial round held before it, are treated as
                // already conducted and published; Annual and the later Tutorial rounds are
                // still upcoming, so they stay unpublished.
                $halfYearlyStart = $schedule['Half Yearly'][0]['start'] ?? null;

                // Every subject offered to this class — compulsory or optional, for a
                // specific group or for all groups — must get its own exam schedule, so a
                // Science-only subject like Physics is never left out of Class 9-10's exam.
                $subjectIds = ClassGroupSubject::where('class_id', $class->id)
                    ->pluck('subject_id')
                    ->unique();

                $subjects = Subject::whereIn('id', $subjectIds)->orderBy('name')->get();

                if ($subjects->isEmpty()) {
                    continue;
                }

                foreach ($schedule as $examTypeName => $dateRanges) {
                    $examTypeId = $examTypes->get($examTypeName);

                    if (! $examTypeId) {
                        continue;
                    }

                    // Existing exams for this type/class/year, oldest first, matched to
                    // $dateRanges by position — not by start_date value, since
                    // seedExamSchedule() below may move start_date away from the
                    // configured anchor (weekend skip, or extra days for many subjects).
                    $existingExams = Exam::where('exam_type_id', $examTypeId)
                        ->where('class_id', $class->id)
                        ->where('session_year', $sessionYear)
                        ->orderBy('start_date')
                        ->get();

                    foreach ($dateRanges as $index => $dateRange) {
                        $isPublished = $halfYearlyStart !== null && $dateRange['start'] <= $halfYearlyStart;

                        $exam = $existingExams->get($index)
                            ?? Exam::create([
                                'exam_type_id' => $examTypeId,
                                'class_id' => $class->id,
                                'session_year' => $sessionYear,
                                'start_date' => $dateRange['start'],
                                'end_date' => $dateRange['end'],
                                'is_published' => $isPublished,
                            ]);

                        if ($exam->is_published !== $isPublished) {
                            $exam->update(['is_published' => $isPublished]);
                        }

                        $this->seedSubjectConfigs($exam, $subjects, $examTypeName);

                        // Same as creating an exam in the app (CreateExamAction): the class's
                        // default subject merges, plus paper merges, are copied onto the exam.
                        $this->copySubjectMergesToExam->handle($exam);

                        $this->seedExamSchedule($exam, $subjects, Carbon::parse($dateRange['start']), $calculator);
                    }
                }
            }
        });
    }

    /**
     * Assigns each subject its own exam date, walking forward one working day
     * (per WorkingDaysCalculator — Friday/Saturday and public holidays) at a
     * time from $preferredStart, then sets the exam's start_date/end_date to
     * the actual first/last assigned date. Idempotent: a subject that
     * already has a schedule keeps its date; a newly-added subject is
     * appended right after the latest existing date, extending the exam
     * period rather than dropping it.
     *
     * @param  Collection<int, Subject>  $subjects
     */
    private function seedExamSchedule(Exam $exam, Collection $subjects, Carbon $preferredStart, WorkingDaysCalculator $calculator): void
    {
        $existingDates = ExamSchedule::where('exam_id', $exam->id)->pluck('exam_date', 'subject_id')
            ->map(fn (mixed $date): string => Carbon::parse($date)->toDateString());

        $cursor = $existingDates->isNotEmpty()
            ? Carbon::parse($existingDates->max())->addDay()
            : $preferredStart->copy();

        $now = now();
        $rows = [];

        foreach ($subjects as $subject) {
            if ($existingDates->has($subject->id)) {
                continue;
            }

            while (! $calculator->isWorkingDay($cursor)) {
                $cursor->addDay();
            }

            $rows[] = [
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                'exam_date' => $cursor->toDateString(),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $cursor->addDay();
        }

        ExamSchedule::insert($rows);

        $allDates = $existingDates->values()->concat(array_column($rows, 'exam_date'));

        if ($allDates->isNotEmpty()) {
            $exam->update([
                'start_date' => $allDates->min(),
                'end_date' => $allDates->max(),
            ]);
        }
    }

    /**
     * The exam's mark setup for every subject it does not have yet, in one
     * insert. ExamSubjectConfig's `created` hook (paper merges) is not needed:
     * CopySubjectMergesToExamAction runs right after and adds those merges.
     *
     * @param  Collection<int, Subject>  $subjects
     */
    private function seedSubjectConfigs(Exam $exam, Collection $subjects, string $examTypeName): void
    {
        $existingSubjectIds = ExamSubjectConfig::where('exam_id', $exam->id)->pluck('subject_id')->flip();
        $now = now();

        $rows = $subjects
            ->reject(fn (Subject $subject): bool => $existingSubjectIds->has($subject->id))
            ->map(fn (Subject $subject): array => [
                'exam_id' => $exam->id,
                'subject_id' => $subject->id,
                ...$this->subjectConfigMarks($subject, $examTypeName),
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->values()
            ->all();

        ExamSubjectConfig::insert($rows);
    }

    /**
     * @return array<string, int|bool|null>
     */
    private function subjectConfigMarks(Subject $subject, string $examTypeName): array
    {
        $isTutorial = $examTypeName === 'Tutorial';

        if ($subject->has_mcq) {
            $mcqTotal = $isTutorial ? 15 : 30;
            $mcqPassMark = $isTutorial ? 6 : 12;
            $writtenTotal = $isTutorial ? 35 : 70;
            $writtenPass = $isTutorial ? 14 : 28;
        } else {
            $mcqTotal = null;
            $mcqPassMark = null;
            $writtenTotal = $isTutorial ? 50 : 100;
            $writtenPass = $isTutorial ? 20 : 40;
        }

        return [
            'mcq_total' => $mcqTotal,
            'mcq_pass_mark' => $mcqPassMark,
            'written_total' => $writtenTotal,
            'written_pass_mark' => $writtenPass,
            'practical_total' => null,
            'practical_pass_mark' => null,
            'total_marks' => ($mcqTotal ?? 0) + $writtenTotal,
            'pass_mark' => $isTutorial ? 20 : 40,
            'check_mcq_pass' => (bool) $subject->has_mcq,
            'check_written_pass' => true,
            'check_practical_pass' => false,
        ];
    }
}
