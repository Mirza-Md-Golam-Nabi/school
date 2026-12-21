<?php

namespace App\Actions;

use App\Actions\Attendance\ResolveGrandTotalAttendanceMarks;
use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\Attendance\ResolveResultAttendanceDays;
use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\CountMethod;
use App\Enums\ResultComponentSource;
use App\Enums\ResultFullMarksMode;
use App\Enums\ResultRounding;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ResultRule;
use App\Models\StudentResult;
use App\Models\Subject;
use Illuminate\Support\Collection;

class CalculateWeightedResults
{
    public function __construct(
        private readonly ResolveExamResultSources $resolveExamResultSources,
        private readonly ResolveResultAttendanceDays $resolveResultAttendanceDays,
        private readonly ResolveManualAttendanceMarks $resolveManualAttendanceMarks,
    ) {}

    /**
     * Builds this exam's result from several parts wherever a ResultRule
     * makes the exam's type its target for the exam's class - e.g. "Tutorial
     * 15% + Half Yearly 75% + Attendance 10%, out of 100". The only place
     * that does this arithmetic.
     *
     * Per student and subject, an exam part is the student's percentage in
     * the exams of that type chosen on this exam (several - CT-1, CT-2… -
     * averaged, or the best few, as the part says; absent counts as 0), so a
     * 100-mark and a 75-mark Half Yearly both scale to the part's share. An
     * exam held on the main subject (Physics) counts for each of its papers
     * (Physics 1st / 2nd Paper) and the other way round. The attendance part
     * turns the days present into marks, or takes the marks written by hand
     * (a main subject's number shared out among its papers; none = 0). A part the subject was not examined
     * in at all (or switched off with `contributes_to_target`) gives its
     * share to the others in proportion. The weighted sum, out of the rule's
     * full marks - or the subject's own Total Marks in this exam, where the
     * rule says so - is saved as the result's `final_marks`, with every part
     * in `result_breakdown`.
     *
     * Every run starts from scratch, so marks or rules changed since the last
     * run never leave an old weighted result behind. Once the exam is
     * published it keeps the copy of the rule it was calculated with.
     */
    public function execute(Exam $exam): void
    {
        activity()->withoutLogs(function () use ($exam): void {
            StudentResult::where('exam_id', $exam->id)->update([
                'result_breakdown' => null,
                'final_marks' => null,
                'final_full_marks' => null,
            ]);

            $snapshot = $this->resolveSnapshot($exam);

            if ($snapshot) {
                $this->apply($exam, $snapshot);
            }
        });
    }

    /**
     * The rule this exam is calculated with: the copy kept on it once it is
     * published, otherwise the rule as it is now (saved as the new copy).
     *
     * @return array<string, mixed>|null
     */
    private function resolveSnapshot(Exam $exam): ?array
    {
        if ($exam->is_published && $exam->result_rule_snapshot) {
            return $exam->result_rule_snapshot;
        }

        $snapshot = ResultRule::forExam($exam)?->snapshot();

        $exam->update(['result_rule_snapshot' => $snapshot]);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function apply(Exam $exam, array $snapshot): void
    {
        // A copy saved before attendance parts existed has only exam parts.
        // An attendance part on the grand total is no part of any subject -
        // CalculateExamRankings adds it to the student's total.
        $components = collect($snapshot['components'])
            ->map(fn (array $component): array => $component + ['source' => ResultComponentSource::Exam->value])
            ->reject(fn (array $component): bool => ResolveGrandTotalAttendanceMarks::isGrandTotal($component))
            ->values();

        $examTypeIds = $components->where('source', ResultComponentSource::Exam->value)->pluck('exam_type_id')->all();

        // exam_type_id → the exams of that type this result draws on. The
        // target's own share always comes from this exam alone.
        $examIdsByType = $this->resolveExamResultSources
            ->selectedExamIdsByType($exam, $examTypeIds)
            ->put($exam->exam_type_id, [$exam->id]);

        $examIds = $examIdsByType->flatten()->unique()->values();

        // exam_id → subject_id → config
        $configs = ExamSubjectConfig::whereIn('exam_id', $examIds)
            ->get()
            ->groupBy('exam_id')
            ->map(fn (Collection $examConfigs): Collection => $examConfigs->keyBy('subject_id'));

        // "exam_id-student_id-subject_id" → the other exams' results
        $otherResults = StudentResult::whereIn('exam_id', $examIds->reject(fn (int $id): bool => $id === $exam->id))
            ->get()
            ->keyBy(fn (StudentResult $result): string => "{$result->exam_id}-{$result->student_id}-{$result->subject_id}");

        $targetResults = StudentResult::where('exam_id', $exam->id)->get();

        $parentOf = $this->parentSubjectIds($configs->flatten(1)->pluck('subject_id')->merge($targetResults->pluck('subject_id')));

        $attendanceComponent = $components->firstWhere('source', ResultComponentSource::Attendance->value);
        $attendanceInput = AttendanceMarksInput::tryFrom((string) ($attendanceComponent['attendance_input'] ?? '')) ?? AttendanceMarksInput::Calculated;
        $manualAttendanceMarks = $attendanceComponent && $attendanceInput->isManual()
            ? $this->resolveManualAttendanceMarks->marksFor($exam)
            : null;
        $attendanceTally = $attendanceComponent && ! $attendanceInput->isManual()
            ? $this->resolveResultAttendanceDays->tally(
                $exam,
                $this->resolveExamResultSources->attendanceFrom($exam),
                $this->resolveExamResultSources->attendanceTo($exam),
                (bool) ($attendanceComponent['count_late_as_present'] ?? true),
                (bool) ($attendanceComponent['count_leave_as_present'] ?? false),
            )
            : null;

        $fullMarks = (float) $snapshot['full_marks'];
        $usesSubjectFullMarks = (ResultFullMarksMode::tryFrom((string) ($snapshot['full_marks_mode'] ?? '')) ?? ResultFullMarksMode::Fixed)->usesSubjectFullMarks();
        $rounding = ResultRounding::tryFrom($snapshot['rounding']) ?? ResultRounding::Decimal;
        $roundEachComponent = (bool) ($snapshot['round_each_component'] ?? false);

        foreach ($targetResults as $targetResult) {
            if (! $configs->get($exam->id)?->has($targetResult->subject_id)) {
                continue;
            }

            // The result is out of the rule's full marks, or out of the
            // subject's own Total Marks in this exam where the rule says so -
            // what was written for the rule's full marks (attendance steps,
            // hand-written numbers) is then scaled to it.
            $subjectFullMarks = $usesSubjectFullMarks
                ? $this->ownFullMarks($configs->get($exam->id)->get($targetResult->subject_id), $fullMarks)
                : $fullMarks;
            $scale = $fullMarks > 0 ? $subjectFullMarks / $fullMarks : 1.0;

            $parts = $components->map(fn (array $component): array => $component['source'] === ResultComponentSource::Attendance->value
                ? ($manualAttendanceMarks !== null
                    ? $this->manualAttendancePart($component, $attendanceInput, $targetResult, $manualAttendanceMarks, $configs->get($exam->id), $parentOf, $subjectFullMarks, $scale, $usesSubjectFullMarks, $fullMarks)
                    : $this->attendancePart($component, $targetResult, $attendanceTally, $parentOf, $subjectFullMarks, $scale))
                : $this->examPart(
                    $component,
                    $examIdsByType->get($component['exam_type_id'], []),
                    $exam,
                    $targetResult,
                    $configs,
                    $otherResults,
                    $parentOf,
                ));

            $heldWeight = $parts->where('held', true)->sum('weight_percent');

            if ($heldWeight <= 0) {
                continue;
            }

            $parts = $parts->map(function (array $part) use ($heldWeight, $subjectFullMarks, $rounding, $roundEachComponent): array {
                if (! $part['held']) {
                    return $part + ['effective_weight' => 0.0, 'marks' => 0.0];
                }

                $effectiveWeight = $part['weight_percent'] / $heldWeight * 100;
                $marks = $part['percentage'] / 100 * $effectiveWeight / 100 * $subjectFullMarks;

                return $part + [
                    'effective_weight' => round($effectiveWeight, 2),
                    'marks' => $roundEachComponent ? $rounding->apply($marks) : $marks,
                ];
            });

            $finalMarks = $rounding->apply($parts->sum('marks'));

            $targetResult->update([
                'result_breakdown' => $parts->map(fn (array $part): array => [
                    ...$part,
                    'percentage' => round($part['percentage'], 2),
                    'marks' => round($part['marks'], 2),
                ])->values()->all(),
                'final_marks' => $finalMarks,
                'final_full_marks' => $subjectFullMarks,
            ]);
        }
    }

    /**
     * A subject's own Total Marks in the rule's exam, or the rule's full
     * marks when it has none.
     */
    private function ownFullMarks(?ExamSubjectConfig $config, float $ruleFullMarks): float
    {
        $ownFullMarks = (float) ($config?->total_marks ?? 0);

        return $ownFullMarks > 0 ? $ownFullMarks : $ruleFullMarks;
    }

    /**
     * subject_id → its main subject's id, for every paper among the
     * subjects (and the papers of every main subject among them).
     *
     * @param  Collection<int, mixed>  $subjectIds
     * @return Collection<int, int>
     */
    private function parentSubjectIds(Collection $subjectIds): Collection
    {
        $subjectIds = $subjectIds->map(fn (mixed $id): int => (int) $id)->unique()->values();

        return Subject::withTrashed()
            ->where(fn ($query) => $query->whereIn('id', $subjectIds)->orWhereIn('parent_subject_id', $subjectIds))
            ->whereNotNull('parent_subject_id')
            ->pluck('parent_subject_id', 'id')
            ->map(fn (mixed $parentId): int => (int) $parentId);
    }

    /**
     * One exam part of one student's subject: the percentage the student
     * scored in it, and - where it must be passed on its own - whether they did.
     *
     * @param  array<string, mixed>  $component
     * @param  array<int, int>  $examIds
     * @param  Collection<int, Collection<int, ExamSubjectConfig>>  $configs
     * @param  Collection<string, StudentResult>  $otherResults
     * @param  Collection<int, int>  $parentOf
     * @return array<string, mixed>
     */
    private function examPart(
        array $component,
        array $examIds,
        Exam $targetExam,
        StudentResult $targetResult,
        Collection $configs,
        Collection $otherResults,
        Collection $parentOf,
    ): array {
        $part = [
            'source' => ResultComponentSource::Exam->value,
            'exam_type_id' => $component['exam_type_id'],
            'name' => $component['name'],
            'weight_percent' => (float) $component['weight_percent'],
            'must_pass' => (bool) $component['must_pass'],
        ];

        $scored = collect($examIds)
            ->map(fn (int $examId): ?array => $examId === $targetExam->id
                ? $this->scoredInTarget($targetResult, $configs->get($examId)?->get($targetResult->subject_id))
                : $this->scoredInOtherExam($examId, $targetResult, $configs->get($examId) ?? collect(), $otherResults, $parentOf))
            ->filter()
            ->values();

        if ($scored->isEmpty()) {
            return $part + ['held' => false, 'percentage' => 0.0, 'is_absent' => false, 'passed' => null, 'exams' => []];
        }

        $counted = $scored->sortByDesc('percentage')->values();

        if ($component['count_method'] === CountMethod::BestN->value && $component['best_n_count']) {
            $counted = $counted->take((int) $component['best_n_count']);
        }

        $percentage = (float) $counted->avg('percentage');

        // One exam: its own pass marks (MCQ / written / practical included).
        // Several: the combined percentage against their pass percentage.
        $passed = match (true) {
            ! $component['must_pass'] => null,
            $counted->count() === 1 => $counted->first()['passed'],
            default => $percentage >= (float) $counted->avg('pass_percentage'),
        };

        return $part + [
            'held' => true,
            'percentage' => $percentage,
            'pass_percentage' => round((float) $counted->avg('pass_percentage'), 2),
            'is_absent' => $counted->every(fn (array $exam): bool => $exam['is_absent']),
            'passed' => $passed,
            'exams' => $counted->map(fn (array $exam): array => [
                'exam_id' => $exam['exam_id'],
                'marks' => $exam['marks'],
                'total_marks' => $exam['total_marks'],
                'pass_marks' => $exam['pass_marks'],
                'is_absent' => $exam['is_absent'],
                'is_partly_absent' => $exam['is_partly_absent'],
                'part_marks' => $exam['part_marks'],
                'parts_passed' => $exam['parts_passed'],
            ])->all(),
        ];
    }

    /**
     * The result's own exam, in its own subject.
     *
     * @return array<string, mixed>|null
     */
    private function scoredInTarget(StudentResult $result, ?ExamSubjectConfig $config): ?array
    {
        if (! $config || (float) $config->total_marks <= 0) {
            return null;
        }

        return $this->scored($result->exam_id, [[$config, $result]]);
    }

    /**
     * Another exam of the part, in the same subject - else, for a paper, in
     * its main subject; for a main subject, in its papers taken together.
     *
     * @param  Collection<int, ExamSubjectConfig>  $examConfigs
     * @param  Collection<string, StudentResult>  $otherResults
     * @param  Collection<int, int>  $parentOf
     * @return array<string, mixed>|null
     */
    private function scoredInOtherExam(int $examId, StudentResult $targetResult, Collection $examConfigs, Collection $otherResults, Collection $parentOf): ?array
    {
        $subjectId = (int) $targetResult->subject_id;
        $parentId = $parentOf->get($subjectId);

        $subjectIds = match (true) {
            $examConfigs->has($subjectId) => [$subjectId],
            $parentId !== null && $examConfigs->has($parentId) => [$parentId],
            default => $examConfigs->keys()
                ->filter(fn (int|string $configSubjectId): bool => $parentOf->get((int) $configSubjectId) === $subjectId)
                ->map(fn (int|string $configSubjectId): int => (int) $configSubjectId)
                ->values()
                ->all(),
        };

        // Not examined in this subject, or kept out of the result on purpose.
        $papers = collect($subjectIds)
            ->map(fn (int $id): ExamSubjectConfig => $examConfigs->get($id))
            ->filter(fn (ExamSubjectConfig $config): bool => (float) $config->total_marks > 0 && $config->contributes_to_target)
            ->map(fn (ExamSubjectConfig $config): array => [$config, $otherResults->get("{$examId}-{$targetResult->student_id}-{$config->subject_id}")])
            ->values()
            ->all();

        return $papers === [] ? null : $this->scored($examId, $papers);
    }

    /**
     * What a student scored in one exam - several papers added together.
     *
     * part_marks holds, per MCQ / written / practical part whose pass mark
     * is checked, the marks obtained and the pass marks required (added up
     * over the papers that check it); parts_passed says whether every paper
     * meets its own part (and joint) pass marks. A merged subject passed on
     * combined marks uses them to check a must-pass part across its papers.
     *
     * @param  list<array{0: ExamSubjectConfig, 1: ?StudentResult}>  $papers
     * @return array<string, mixed>
     */
    private function scored(int $examId, array $papers): array
    {
        $papers = collect($papers);

        $totalMarks = (float) $papers->sum(fn (array $paper): float => (float) $paper[0]->total_marks);
        $marks = (float) $papers->sum(fn (array $paper): float => ! $paper[1] || $paper[1]->is_absent ? 0.0 : (float) $paper[1]->total_marks);
        $passMarks = (float) $papers->sum(fn (array $paper): float => (float) $paper[0]->pass_mark);

        $partMarks = [];

        foreach ($papers as [$config, $result]) {
            foreach ($config->checkedPartPassMarks() as $partName => $partPassMark) {
                $partMarks[$partName]['obtained'] = ($partMarks[$partName]['obtained'] ?? 0.0)
                    + (! $result || $result->is_absent ? 0.0 : (float) $result->{"{$partName}_marks"});
                $partMarks[$partName]['required'] = ($partMarks[$partName]['required'] ?? 0.0) + $partPassMark;
            }
        }

        return [
            'exam_id' => $examId,
            'marks' => $marks,
            'total_marks' => $totalMarks,
            'pass_marks' => $passMarks,
            'is_absent' => $papers->every(fn (array $paper): bool => ! $paper[1] || $paper[1]->is_absent),
            'is_partly_absent' => $papers->contains(fn (array $paper): bool => $paper[1] !== null && $paper[1]->isPartlyAbsent()),
            'percentage' => $marks / $totalMarks * 100,
            'pass_percentage' => $passMarks / $totalMarks * 100,
            'passed' => $papers->every(fn (array $paper): bool => $paper[1] !== null && $paper[0]->isPassedBy($paper[1])),
            'part_marks' => $partMarks,
            'parts_passed' => $papers->every(fn (array $paper): bool => $paper[1] === null || $paper[1]->is_absent
                ? ! $paper[0]->checksPartPassMarks()
                : $paper[0]->passesPartMarks($paper[1])),
        ];
    }

    /**
     * The attendance part of one student's subject: days present out of
     * working days, turned into marks out of the part's share of the
     * subject's full marks - in proportion or by the step table. Steps and
     * pass marks are written for the rule's full marks, so $scale fits them
     * to a subject out of its own full marks.
     *
     * @param  array<string, mixed>  $component
     * @param  array<string, mixed>|null  $tally
     * @param  Collection<int, int>  $parentOf
     * @return array<string, mixed>
     */
    private function attendancePart(array $component, StudentResult $targetResult, ?array $tally, Collection $parentOf, float $fullMarks, float $scale): array
    {
        $part = [
            'source' => ResultComponentSource::Attendance->value,
            'exam_type_id' => null,
            'name' => $component['name'],
            'weight_percent' => (float) $component['weight_percent'],
            'must_pass' => (bool) $component['must_pass'],
        ];

        $subjectId = (int) $targetResult->subject_id;
        $subjectIds = $parentOf
            ->filter(fn (int $parentId, int $paperId): bool => $paperId === $subjectId || $parentId === $subjectId)
            ->flatMap(fn (int $parentId, int $paperId): array => [$paperId, $parentId])
            ->push($subjectId)
            ->unique()
            ->values()
            ->all();

        $days = $tally ? $this->resolveResultAttendanceDays->daysFor($tally, (int) $targetResult->student_id, $subjectIds) : null;

        if (! $days || $days['working_days'] <= 0) {
            return $part + ['held' => false, 'percentage' => 0.0, 'is_absent' => false, 'passed' => null, 'working_days' => 0, 'present_days' => 0];
        }

        $partMarks = (float) $component['weight_percent'] / 100 * $fullMarks;
        $presentPercent = $days['present_days'] / $days['working_days'] * 100;
        $method = AttendanceMarksMethod::tryFrom((string) ($component['attendance_method'] ?? '')) ?? AttendanceMarksMethod::Proportional;
        $slabs = collect($component['attendance_slabs'] ?? [])
            ->map(fn (array $slab): array => [...$slab, 'marks' => (float) $slab['marks'] * $scale])
            ->all();
        $marks = $method->marksFor($presentPercent, $partMarks, $slabs);

        return $part + [
            'held' => true,
            'percentage' => $partMarks > 0 ? $marks / $partMarks * 100 : 0.0,
            'is_absent' => false,
            'passed' => $component['must_pass'] ? round($marks, 2) >= round((float) ($component['pass_marks'] ?? 0) * $scale, 2) : null,
            'working_days' => $days['working_days'],
            'present_days' => $days['present_days'],
            'present_percent' => round($presentPercent, 2),
        ];
    }

    /**
     * The attendance part of one student's subject from marks written by
     * hand: one number for every subject, or the subject's own - a paper
     * gets an equal share of its main subject's number (by each paper's own
     * full marks, where results are out of them). Not written = 0, flagged
     * as missing. One number for every subject and the pass marks are
     * written for the rule's full marks and scaled by $scale.
     *
     * @param  array<string, mixed>  $component
     * @param  Collection<string, float>  $marks  keyed "student_id-subject_id" (0 = every subject)
     * @param  Collection<int, ExamSubjectConfig>|null  $targetConfigs
     * @param  Collection<int, int>  $parentOf
     * @return array<string, mixed>
     */
    private function manualAttendancePart(
        array $component,
        AttendanceMarksInput $input,
        StudentResult $targetResult,
        Collection $marks,
        ?Collection $targetConfigs,
        Collection $parentOf,
        float $fullMarks,
        float $scale,
        bool $usesSubjectFullMarks,
        float $ruleFullMarks,
    ): array {
        $studentId = (int) $targetResult->student_id;
        $subjectId = (int) $targetResult->subject_id;
        $partMarks = (float) $component['weight_percent'] / 100 * $fullMarks;

        if ($input === AttendanceMarksInput::ManualForAll) {
            $written = $marks->get("{$studentId}-0");
            $portion = $scale;
        } else {
            $storageId = $parentOf->get($subjectId, $subjectId);
            $written = $marks->get("{$studentId}-{$storageId}");
            // Each paper's weight in the shared number: its own full marks, or the same for all.
            $paperWeight = fn (int $id): float => $usesSubjectFullMarks
                ? $this->ownFullMarks($targetConfigs?->get($id), $ruleFullMarks)
                : 1.0;
            $sharingWeight = ($targetConfigs ?? collect())->keys()
                ->map(fn (int|string $id): int => (int) $id)
                ->filter(fn (int $id): bool => $id === $storageId || $parentOf->get($id) === $storageId)
                ->sum($paperWeight);
            $portion = $sharingWeight > 0 ? $paperWeight($subjectId) / $sharingWeight : 1.0;
        }

        $partScored = $written === null ? 0.0 : min($written * $portion, $partMarks);

        return [
            'source' => ResultComponentSource::Attendance->value,
            'exam_type_id' => null,
            'name' => $component['name'],
            'weight_percent' => (float) $component['weight_percent'],
            'must_pass' => (bool) $component['must_pass'],
            'held' => $partMarks > 0,
            'percentage' => $partMarks > 0 ? $partScored / $partMarks * 100 : 0.0,
            'is_absent' => false,
            'passed' => $component['must_pass'] ? round($partScored, 2) >= round((float) ($component['pass_marks'] ?? 0) * $scale, 2) : null,
            'attendance_input' => $input->value,
            'written_marks' => $written,
            'is_missing' => $written === null,
        ];
    }
}
