<?php

namespace App\Actions;

use App\Enums\AttendanceStatus;
use App\Enums\OptionalSubjectRole;
use App\Enums\ResultComponentSource;
use App\Models\Attendance;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectMerge;
use App\Models\GradeScale;
use App\Models\StudentAttendanceSummary;
use App\Models\StudentMeritRanking;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use App\Models\StudentSubjectExemption;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class BuildStudentMarksDetail
{
    /** @var array<string, array<string, mixed>> */
    private array $examContexts = [];

    /** @var array<int, bool> exam_id → whether its result-rule parts are shown */
    private array $showsBreakdown = [];

    /** @var array<int, Exam|null> */
    private array $exams = [];

    public function __construct(
        private readonly ResolveIsExtraOptionalSubject $resolveIsExtraOptionalSubject,
        private readonly ResolveSubjectOutcome $resolveSubjectOutcome,
        private readonly ResolveMergedSubjectOutcome $resolveMergedSubjectOutcome,
    ) {}

    /**
     * Build the per-subject marks rows (own marks, result-rule components, final, grade, top-scorer)
     * and the overall summary for a student's ranking in one exam. Shared between
     * the student-facing result view and the marksheet PDF generator so both
     * always show identical numbers.
     *
     * @return array{rows: Collection<int, array<string, mixed>>, summary: array<string, mixed>}
     */
    public function handle(StudentMeritRanking $ranking): array
    {
        $context = $this->examContext($ranking);
        [
            'topRanking' => $topRanking,
            'sessionYear' => $sessionYear,
            'workingDays' => $workingDays,
            'attendanceSummaries' => $attendanceSummaries,
        ] = $context;

        $gradeScales = GradeScale::cached();

        $placedRows = $this->placedRows($ranking, $context, $gradeScales);
        $obtained = $this->obtainedMarks($placedRows);

        // Subject order from the Subjects page, except the student's main
        // optional subject goes second-to-last and the additional one last.
        // full_marks stays: the marksheet prints it as its own column.
        $rows = $placedRows
            ->map(fn (array $row): array => collect($row)->except(['position_group', 'subject_order', 'obtained_marks'])->all())
            ->values();

        $additionalGradePoint = (float) ($placedRows->firstWhere('position_group', 2)['grade_point'] ?? 0);

        $overallGrade = GradeScale::fromGpa((float) $ranking->gpa, $gradeScales);

        // "1st position" means class_rank = 1 (the top exam performer), never roll_no = 1.
        $topRankGrade = $topRanking ? GradeScale::fromGpa((float) $topRanking->gpa, $gradeScales) : null;

        // A total written by the class teacher / admin for this exam replaces
        // the count of daily attendance rows.
        $attendanceSummary = $attendanceSummaries->get($ranking->student_id);

        if ($attendanceSummary) {
            $workingDays = $attendanceSummary->working_days;
            $presentDays = $attendanceSummary->present_days;
        } else {
            $presentDays = Attendance::where('attendable_type', StudentProfile::class)
                ->where('attendable_id', $ranking->student_id)
                ->where('class_id', $ranking->class_id)
                ->countedPresent(StudentProfile::class)
                ->inSession($sessionYear)
                ->count();
        }

        $summary = [
            'total_marks' => $ranking->total_marks,
            'class_rank' => $ranking->class_rank,
            // An overall fail (or a full absence) always ranks with GPA 0.
            'is_overall_fail' => (float) $ranking->gpa <= 0,
            'section_rank' => $ranking->section_rank,
            'gpa' => number_format((float) $ranking->gpa, 2),
            // Attendance the result rule adds to the grand total counts here
            // too, so the obtained marks match the total marks.
            'obtained_marks' => round($obtained['obtained_marks'] + (float) $ranking->attendance_marks, 2),
            'obtained_full_marks' => round($obtained['full_marks'] + (float) $ranking->attendance_full_marks, 2),
            'attendance_marks' => $ranking->attendance_full_marks !== null ? (float) $ranking->attendance_marks : null,
            'attendance_full_marks' => $ranking->attendance_full_marks !== null ? (float) $ranking->attendance_full_marks : null,
            // Every subject's grade point, less the additional subject's
            // first 2 points (all of it when it earned less than 2).
            'total_grade_point' => number_format(
                (float) $rows->sum(fn (array $row): float => (float) ($row['grade_point'] ?? 0))
                    - min($additionalGradePoint, CalculateExamRankings::ADDITIONAL_SUBJECT_GRADE_POINT_DEDUCTION),
                2,
            ),
            'overall_grade_label' => $overallGrade?->letter_grade,
            'overall_grade_color' => $overallGrade?->color,
            'top_rank_total_marks' => $topRanking?->total_marks,
            'top_rank_obtained_marks' => $topRanking ? round($this->topRankObtainedMarks($topRanking, $context, $gradeScales) + (float) $topRanking->attendance_marks, 2) : null,
            'top_rank_gpa' => $topRanking ? number_format((float) $topRanking->gpa, 2) : null,
            'top_rank_grade_label' => $topRankGrade?->letter_grade,
            'working_days' => $workingDays,
            'present_days' => $presentDays,
        ];

        return ['rows' => $rows, 'summary' => $summary];
    }

    /**
     * The student's subject rows in marksheet order, still carrying
     * position_group and obtained_marks for the summary.
     *
     * @param  array<string, mixed>  $context
     * @param  Collection<int, GradeScale>  $gradeScales
     * @return Collection<int, array<string, mixed>>
     */
    private function placedRows(StudentMeritRanking $ranking, array $context, Collection $gradeScales): Collection
    {
        $myResults = StudentResult::where('exam_id', $ranking->exam_id)
            ->inExamSubjects()
            ->where('student_id', $ranking->student_id)
            ->with('subject')
            ->orderedBySubject()
            ->get()
            ->keyBy('subject_id');

        $student = $ranking->student;
        $groupId = $student?->current_group_id ? (int) $student->current_group_id : null;

        $studentOptionalSelections = StudentOptionalSubject::where('class_id', $ranking->class_id)
            ->where('student_id', $ranking->student_id)
            ->get();

        // Only the merges whose papers the student's group both takes.
        $mergeBySubject = $this->mergeBySubject(ExamSubjectMerge::applyingToGroup($context['merges'], $context['subjectTypeRecords'], $groupId));

        $rows = collect();
        $emittedMergeIds = [];

        // In subject order; a merged subject takes the place of its first paper found.
        foreach ($myResults as $subjectId => $result) {
            $merge = $mergeBySubject->get((int) $subjectId);

            if (! $merge) {
                $rows->push($this->subjectRow($result, $context, $gradeScales, $studentOptionalSelections, $groupId));

                continue;
            }

            if (in_array($merge->id, $emittedMergeIds, true)) {
                continue;
            }

            $emittedMergeIds[] = $merge->id;
            $rows->push($this->mergedRow($merge, $myResults, $context, $gradeScales, $studentOptionalSelections, $groupId));
        }

        $rows = $rows->merge($this->exemptRows($ranking, $myResults, $mergeBySubject, $context, $studentOptionalSelections, $groupId));

        return $rows
            ->sortBy([['position_group', 'asc'], ['subject_order', 'asc']])
            ->values();
    }

    /**
     * A row saying "Exempted" for each of the exam's subjects the student is
     * exempted from and has no marks in - a merged subject once, under its
     * own name. It adds nothing to the obtained marks or full marks.
     *
     * @param  Collection<int, StudentResult>  $myResults
     * @param  Collection<int, ExamSubjectMerge>  $mergeBySubject
     * @param  array<string, mixed>  $context
     * @param  Collection<int, StudentOptionalSubject>  $studentOptionalSelections
     * @return Collection<int, array<string, mixed>>
     */
    private function exemptRows(StudentMeritRanking $ranking, Collection $myResults, Collection $mergeBySubject, array $context, Collection $studentOptionalSelections, ?int $groupId): Collection
    {
        $exemptClassSubjectIds = $context['exemptSubjectIdsByStudent']->get((int) $ranking->student_id);

        if ($exemptClassSubjectIds === null || $exemptClassSubjectIds->isEmpty()) {
            return collect();
        }

        $rows = collect();
        $emittedMergeIds = [];

        foreach ($context['subjectConfigs'] as $subjectId => $config) {
            $subjectId = (int) $subjectId;
            // A paper's exemption is its main subject's.
            $classSubjectId = $context['subjectTypeRecords']->get($subjectId)?->first()?->subject_id;

            if ($classSubjectId === null || ! $exemptClassSubjectIds->has((int) $classSubjectId) || $myResults->has($subjectId)) {
                continue;
            }

            $merge = $mergeBySubject->get($subjectId);

            if ($merge && in_array($merge->id, $emittedMergeIds, true)) {
                continue;
            }

            if ($merge) {
                $emittedMergeIds[] = $merge->id;
            }

            $rows->push([
                ...$this->subjectPlacement((int) $classSubjectId, $merge?->display_name ?? $config->subjectDisplayName($config->subject), $context, $studentOptionalSelections, $groupId),
                'subject_order' => self::subjectOrder($config->subject),
                'is_exempt' => true,
                'is_absent' => false,
                'is_theory_absent' => false,
                'is_practical_absent' => false,
                'mcq_marks' => null,
                'written_marks' => null,
                'practical_marks' => null,
                'total_marks' => null,
                'components' => [],
                'grade_label' => null,
                'grade_color' => null,
                'grade_point' => null,
                'is_top_scorer' => false,
                'best_marks' => null,
                'best_students' => null,
                'papers' => null,
                'obtained_marks' => 0.0,
                'full_marks' => null,
            ]);
        }

        return $rows;
    }

    /**
     * Sorts like the Subjects page (sort_order, then ID).
     */
    private static function subjectOrder(?Subject $subject): string
    {
        return sprintf('%010d-%010d', (int) ($subject?->sort_order ?? 0), (int) ($subject?->id ?? 0));
    }

    /**
     * "Obtained Marks": every paper's own marks added up (a merged subject's
     * papers count separately, never its merged marks), less the additional
     * subject's first 40% of its full marks - 40 of 100; all of it when it
     * earned less or failed. Full marks are every paper's full marks added up.
     * CalculateExamRankings saves the same number as the total marks.
     *
     * @param  Collection<int, array<string, mixed>>  $placedRows
     * @return array{obtained_marks: float, full_marks: float}
     */
    private function obtainedMarks(Collection $placedRows): array
    {
        $obtained = 0.0;

        foreach ($placedRows as $row) {
            $marks = (float) $row['obtained_marks'];

            if ($row['position_group'] === 2) {
                $marks = (float) $row['grade_point'] > 0.0
                    ? max(0.0, $marks - (float) $row['full_marks'] * CalculateExamRankings::ADDITIONAL_SUBJECT_MARKS_DEDUCTION_PERCENTAGE / 100)
                    : 0.0;
            }

            $obtained += $marks;
        }

        return [
            'obtained_marks' => round($obtained, 2),
            'full_marks' => round((float) $placedRows->sum('full_marks'), 2),
        ];
    }

    /**
     * The 1st position student's obtained marks - the same on every
     * marksheet of the exam + class, so it is cached for a minute.
     *
     * @param  array<string, mixed>  $context
     * @param  Collection<int, GradeScale>  $gradeScales
     */
    private function topRankObtainedMarks(StudentMeritRanking $topRanking, array $context, Collection $gradeScales): float
    {
        return (float) Cache::remember(
            "marksheet:top-rank-obtained-marks:{$topRanking->exam_id}:{$topRanking->class_id}",
            now()->addMinute(),
            fn (): float => $this->obtainedMarks($this->placedRows($topRanking, $context, $gradeScales))['obtained_marks'],
        );
    }

    /**
     * One subject that is not merged with another.
     *
     * @param  array<string, mixed>  $context
     * @param  Collection<int, GradeScale>  $gradeScales
     * @param  Collection<int, StudentOptionalSubject>  $studentOptionalSelections
     * @return array<string, mixed>
     */
    private function subjectRow(StudentResult $result, array $context, Collection $gradeScales, Collection $studentOptionalSelections, ?int $groupId): array
    {
        $subjectId = (int) $result->subject_id;
        $grade = $this->resolveSubjectOutcome->execute($result, $context['subjectConfigs']->get($subjectId), $gradeScales)['grade'];
        $best = $context['subjectBestMap'][$subjectId] ?? null;
        $paper = $this->paperColumns($result);

        return [
            ...$this->subjectPlacement($subjectId, $context['subjectConfigs']->get($subjectId)?->subjectDisplayName($result->subject) ?? $result->subject?->display_name ?? '-', $context, $studentOptionalSelections, $groupId),
            'subject_order' => self::subjectOrder($result->subject),
            'is_exempt' => false,
            ...collect($paper)->except('paper_label')->all(),
            'grade_label' => $grade?->letter_grade,
            'grade_color' => $grade?->color,
            'grade_point' => $grade?->grade_point,
            'is_top_scorer' => $best !== null
                && ! $paper['is_absent']
                && (float) $result->effective_marks === (float) $best['best_marks'],
            'best_marks' => $best['best_marks'] ?? null,
            'best_students' => $best['best_students'] ?? null,
            'papers' => null,
            'obtained_marks' => $result->effective_marks,
            'full_marks' => $this->paperFullMarks($result, $context),
        ];
    }

    /**
     * A merged subject (e.g. Bangla 1st + 2nd paper): one row with the
     * merged marks and grade, and each paper's own marks under `papers`.
     *
     * @param  Collection<int, StudentResult>  $myResults
     * @param  array<string, mixed>  $context
     * @param  Collection<int, GradeScale>  $gradeScales
     * @param  Collection<int, StudentOptionalSubject>  $studentOptionalSelections
     * @return array<string, mixed>
     */
    private function mergedRow(ExamSubjectMerge $merge, Collection $myResults, array $context, Collection $gradeScales, Collection $studentOptionalSelections, ?int $groupId): array
    {
        [$firstId, $secondId] = $merge->subjectIds();
        $first = $myResults->get($firstId);
        $second = $myResults->get($secondId);

        $outcome = $this->resolveMergedSubjectOutcome->execute(
            $merge,
            $first,
            $second,
            $context['subjectConfigs']->get($firstId),
            $context['subjectConfigs']->get($secondId),
            $gradeScales,
        );
        $best = $context['subjectBestMap']["merge:{$merge->id}"] ?? null;

        $papers = collect([[$first, __('1st')], [$second, __('2nd')]])
            ->map(fn (array $paper): array => $paper[0]
                ? ['paper_label' => $paper[1], 'full_marks' => $this->paperFullMarks($paper[0], $context), ...$this->paperColumns($paper[0])]
                : ['paper_label' => $paper[1], 'full_marks' => null, 'is_absent' => true, 'is_theory_absent' => true, 'is_practical_absent' => true, 'mcq_marks' => null, 'written_marks' => null, 'practical_marks' => null, 'total_marks' => null, 'components' => []])
            ->all();

        return [
            ...$this->subjectPlacement($first ? $firstId : $secondId, $merge->display_name, $context, $studentOptionalSelections, $groupId),
            'subject_order' => self::subjectOrder(($first ?? $second)?->subject),
            'is_exempt' => false,
            'is_absent' => $outcome['is_absent'],
            'is_theory_absent' => false,
            'is_practical_absent' => false,
            'mcq_marks' => null,
            'written_marks' => null,
            'practical_marks' => null,
            'total_marks' => $outcome['marks'],
            'components' => [],
            'grade_label' => $outcome['grade']?->letter_grade,
            'grade_color' => $outcome['grade']?->color,
            'grade_point' => $outcome['grade']?->grade_point,
            'is_top_scorer' => $best !== null
                && ! $outcome['is_absent']
                && (float) $outcome['marks'] === (float) $best['best_marks'],
            'best_marks' => $best['best_marks'] ?? null,
            'best_students' => $best['best_students'] ?? null,
            'papers' => $papers,
            'obtained_marks' => (float) ($first?->effective_marks ?? 0) + (float) ($second?->effective_marks ?? 0),
            'full_marks' => ($first ? $this->paperFullMarks($first, $context) : 0.0)
                + ($second ? $this->paperFullMarks($second, $context) : 0.0),
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function paperFullMarks(StudentResult $result, array $context): float
    {
        return $result->resolveFullMarks((float) ($context['subjectConfigs']->get((int) $result->subject_id)?->total_marks ?: 100));
    }

    /**
     * The subject's name (marked "Additional" for the student's extra
     * optional subject) and where it sorts.
     *
     * @param  array<string, mixed>  $context
     * @param  Collection<int, StudentOptionalSubject>  $studentOptionalSelections
     * @return array{position_group: int, subject_name: string}
     */
    private function subjectPlacement(int $subjectId, string $subjectName, array $context, Collection $studentOptionalSelections, ?int $groupId): array
    {
        $isExtraOptional = $this->resolveIsExtraOptionalSubject->execute(
            $context['subjectTypeRecords'],
            $studentOptionalSelections,
            $subjectId,
            $groupId
        );

        $isMainOptional = ! $isExtraOptional
            && $studentOptionalSelections->firstWhere('subject_id', $subjectId)?->role === OptionalSubjectRole::MainOptional;

        return [
            'position_group' => match (true) {
                $isExtraOptional => 2,
                $isMainOptional => 1,
                default => 0,
            },
            'subject_name' => $isExtraOptional ? "{$subjectName} (Additional)" : $subjectName,
        ];
    }

    /**
     * One paper's own marks as the marks table shows them.
     *
     * @return array{is_absent: bool, is_theory_absent: bool, is_practical_absent: bool, mcq_marks: ?float, written_marks: ?float, practical_marks: ?float, total_marks: float, components: list<array<string, mixed>>}
     */
    private function paperColumns(StudentResult $result): array
    {
        // A result-rule result has marks even when this exam itself was missed.
        $ownResult = ! $result->hasWeightedResult();

        return [
            'is_absent' => $result->is_absent && $ownResult,
            'is_theory_absent' => $result->is_theory_absent && $ownResult,
            'is_practical_absent' => $result->is_practical_absent && $ownResult,
            'mcq_marks' => $result->mcq_marks,
            'written_marks' => $result->written_marks,
            'practical_marks' => $result->practical_marks,
            'total_marks' => $result->effective_marks,
            'components' => $this->components($result),
        ];
    }

    /**
     * @param  Collection<int, ExamSubjectMerge>  $merges
     * @return Collection<int, ExamSubjectMerge> subject_id → its merge
     */
    private function mergeBySubject(Collection $merges): Collection
    {
        $map = collect();

        foreach ($merges as $merge) {
            foreach ($merge->subjectIds() as $subjectId) {
                $map->put($subjectId, $merge);
            }
        }

        return $map;
    }

    /**
     * The result-rule components of a weighted result - empty for an exam's
     * own result. Each carries what the student scored in it ("raw": marks
     * out of the exam's total, or the average percentage of several exams,
     * or days present for attendance) and what that converted to (marks out
     * of `out_of`, its share of the rule's full marks). The part made by this
     * exam itself (`is_own`) always comes; the others only where the rule
     * shows its parts on the marksheet. `at_rule_rate` is false where a part
     * the subject was not examined in (or was kept out of) gave its share to
     * the others, so none was converted at the percentage the rule says.
     *
     * @return list<array{name: string, is_own: bool, weight: float, marks: float, out_of: ?float, raw_marks: ?float, raw_total: ?float, raw_percent: ?float, at_rule_rate: bool, is_absent: bool, passed: ?bool}>
     */
    private function components(StudentResult $result): array
    {
        if (! $result->hasWeightedResult()) {
            return [];
        }

        $exam = $this->exams[$result->exam_id] ??= Exam::find($result->exam_id);

        // The rule may keep its parts off the marksheet.
        $this->showsBreakdown[$result->exam_id] ??= $exam?->showsResultBreakdownOn('marksheet') ?? true;

        $fullMarks = (float) $result->final_full_marks;
        $atRuleRate = collect($result->result_breakdown ?? [])
            ->doesntContain(fn (array $component): bool => ! $component['held'] && (float) $component['weight_percent'] > 0);

        return collect($result->result_breakdown ?? [])
            ->where('held', true)
            ->map(function (array $component) use ($exam, $fullMarks, $atRuleRate): array {
                $outOf = $fullMarks > 0 ? round((float) $component['effective_weight'] / 100 * $fullMarks, 2) : null;
                $rawScore = $this->rawScore($component);

                return [
                    'name' => __($component['name']),
                    'is_own' => ($component['source'] ?? ResultComponentSource::Exam->value) === ResultComponentSource::Exam->value
                        && $exam !== null
                        && (int) ($component['exam_type_id'] ?? 0) === (int) $exam->exam_type_id,
                    'weight' => (float) $component['effective_weight'],
                    'marks' => (float) $component['marks'],
                    'out_of' => $outOf,
                    ...$rawScore,
                    // An exam part whose marks were not changed (95/100 → 95/100):
                    // the student's result page shows them once.
                    'is_unconverted' => ($component['source'] ?? ResultComponentSource::Exam->value) === ResultComponentSource::Exam->value
                        && $rawScore['raw_marks'] !== null
                        && $rawScore['raw_total'] !== null
                        && round($rawScore['raw_marks'], 2) === round((float) $component['marks'], 2)
                        && round($rawScore['raw_total'], 2) === $outOf,
                    'at_rule_rate' => $atRuleRate,
                    'is_absent' => (bool) $component['is_absent'],
                    'passed' => $component['passed'],
                ];
            })
            ->filter(fn (array $component): bool => $component['is_own'] || $this->showsBreakdown[$result->exam_id])
            ->values()
            ->all();
    }

    /**
     * What the student scored in one result-rule part before it was
     * converted: one exam's marks out of its total, several exams' average
     * percentage, the days present out of working days, or attendance
     * marks written by hand.
     *
     * @param  array<string, mixed>  $component
     * @return array{raw_marks: ?float, raw_total: ?float, raw_percent: ?float}
     */
    private function rawScore(array $component): array
    {
        $exams = $component['exams'] ?? null;

        return match (true) {
            is_array($exams) && count($exams) === 1 => [
                'raw_marks' => (float) $exams[0]['marks'],
                'raw_total' => (float) $exams[0]['total_marks'],
                'raw_percent' => null,
            ],
            is_array($exams) && count($exams) > 1 => [
                'raw_marks' => null,
                'raw_total' => null,
                'raw_percent' => round((float) $component['percentage'], 2),
            ],
            isset($component['working_days']) && (int) $component['working_days'] > 0 => [
                'raw_marks' => (float) $component['present_days'],
                'raw_total' => (float) $component['working_days'],
                'raw_percent' => null,
            ],
            isset($component['written_marks']) => [
                'raw_marks' => (float) $component['written_marks'],
                'raw_total' => null,
                'raw_percent' => null,
            ],
            default => ['raw_marks' => null, 'raw_total' => null, 'raw_percent' => null],
        };
    }

    /**
     * Everything that is the same for every student of one exam + class
     * (subject configs, per-subject top scorers, the class topper, working
     * days). Kept on the instance so a whole-class marksheet PDF computes it
     * once instead of once per student.
     *
     * A merged subject's top scorer is keyed "merge:{id}", by its merged marks.
     *
     * @return array{subjectConfigs: Collection, subjectBestMap: array<int|string, array{best_marks: mixed, best_students: string}>, subjectTypeRecords: Collection, merges: Collection<int, ExamSubjectMerge>, exemptSubjectIdsByStudent: Collection<int, Collection<int, int>>, topRanking: ?StudentMeritRanking, sessionYear: ?int, workingDays: int, attendanceSummaries: Collection<int, StudentAttendanceSummary>}
     */
    private function examContext(StudentMeritRanking $ranking): array
    {
        return $this->examContexts["{$ranking->exam_id}-{$ranking->class_id}"] ??= (function () use ($ranking): array {
            $examResults = StudentResult::where('exam_id', $ranking->exam_id)
                ->inExamSubjects()
                ->with(['student:id,user_id,current_group_id', 'student.user:id,name'])
                ->get();
            $allResults = $examResults->groupBy('subject_id');

            $subjectConfigs = ExamSubjectConfig::where('exam_id', $ranking->exam_id)->with('subject')->orderedBySubject()->get()->keyBy('subject_id');
            $merges = ExamSubjectMerge::where('exam_id', $ranking->exam_id)->get();
            $subjectTypeRecords = ClassGroupSubject::recordsBySubjectForClass($ranking->class_id);

            $subjectBestMap = $this->mergedBestMap($merges, $examResults, $subjectConfigs, $subjectTypeRecords);
            foreach ($allResults as $subjectId => $results) {
                $bestMarks = $results->max(fn (StudentResult $r) => $r->effective_marks);
                $subjectBestMap[$subjectId] = [
                    'best_marks' => $bestMarks,
                    'best_students' => $results
                        ->filter(fn (StudentResult $r) => (float) $r->effective_marks === (float) $bestMarks && (! $r->is_absent || $r->hasWeightedResult()))
                        ->map(fn ($r) => $r->student?->user?->name)
                        ->filter()
                        ->implode(', '),
                ];
            }

            $sessionYear = $ranking->exam?->session_year;

            return [
                'subjectConfigs' => $subjectConfigs,
                'subjectBestMap' => $subjectBestMap,
                'subjectTypeRecords' => $subjectTypeRecords,
                'merges' => $merges,
                'exemptSubjectIdsByStudent' => $ranking->exam ? StudentSubjectExemption::subjectIdsByStudentForExam($ranking->exam) : collect(),
                'topRanking' => StudentMeritRanking::where('exam_id', $ranking->exam_id)
                    ->where('class_id', $ranking->class_id)
                    ->where('class_rank', 1)
                    ->first(),
                'sessionYear' => $sessionYear,
                'workingDays' => Attendance::where('attendable_type', StudentProfile::class)
                    ->where('class_id', $ranking->class_id)
                    ->inSession($sessionYear)
                    ->distinct('date')
                    ->count('date'),
                'attendanceSummaries' => StudentAttendanceSummary::where('exam_id', $ranking->exam_id)
                    ->get()
                    ->keyBy('student_id'),
            ];
        })();
    }

    /**
     * Each merged subject's best merged marks in the exam and who scored them,
     * keyed "merge:{id}".
     *
     * @param  Collection<int, ExamSubjectMerge>  $merges
     * @param  Collection<int, StudentResult>  $examResults
     * @param  Collection<int, ExamSubjectConfig>  $subjectConfigs
     * @param  Collection<int, Collection<int, ClassGroupSubject>>  $subjectTypeRecords
     * @return array<string, array{best_marks: float, best_students: string}>
     */
    private function mergedBestMap(Collection $merges, Collection $examResults, Collection $subjectConfigs, Collection $subjectTypeRecords): array
    {
        if ($merges->isEmpty()) {
            return [];
        }

        $gradeScales = GradeScale::cached();
        $resultsByStudent = $examResults->groupBy('student_id')->map(fn (Collection $results): Collection => $results->keyBy('subject_id'));
        $bestMap = [];

        foreach ($merges as $merge) {
            [$firstId, $secondId] = $merge->subjectIds();

            $scores = $resultsByStudent
                ->map(function (Collection $results) use ($merge, $firstId, $secondId, $subjectConfigs, $gradeScales, $subjectTypeRecords): ?array {
                    $first = $results->get($firstId);
                    $second = $results->get($secondId);

                    if (! $first && ! $second) {
                        return null;
                    }

                    // The merge does not apply to a student whose group takes only one paper.
                    $groupId = ($first ?? $second)->student?->current_group_id;

                    if (ExamSubjectMerge::applyingToGroup(collect([$merge]), $subjectTypeRecords, $groupId !== null ? (int) $groupId : null)->isEmpty()) {
                        return null;
                    }

                    $outcome = $this->resolveMergedSubjectOutcome->execute($merge, $first, $second, $subjectConfigs->get($firstId), $subjectConfigs->get($secondId), $gradeScales);

                    return $outcome['is_absent'] ? null : [
                        'marks' => $outcome['marks'],
                        'name' => ($first ?? $second)->student?->user?->name,
                    ];
                })
                ->filter();

            if ($scores->isEmpty()) {
                continue;
            }

            $bestMarks = (float) $scores->max('marks');

            $bestMap["merge:{$merge->id}"] = [
                'best_marks' => $bestMarks,
                'best_students' => $scores->filter(fn (array $score): bool => (float) $score['marks'] === $bestMarks)->pluck('name')->filter()->implode(', '),
            ];
        }

        return $bestMap;
    }
}
