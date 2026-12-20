<?php

namespace App\Actions;

use App\Actions\Attendance\ResolveGrandTotalAttendanceMarks;
use App\Enums\ClassLevel;
use App\Enums\ResultComponentSource;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectMerge;
use App\Models\GradeScale;
use App\Models\Section;
use App\Models\StudentMeritRanking;
use App\Models\StudentResult;
use App\Models\StudentSubjectExemption;
use App\Models\Subject;
use App\Support\MarksheetLayout;
use Illuminate\Support\Collection;

class BuildExamTabulationSheetDetail
{
    /**
     * What an absent student's mark cell (and an absent result part) shows on
     * the tabulation sheet - one letter, so the cell stays as narrow as a mark.
     */
    public const ABSENT_MARK = 'A';

    /**
     * The marks parts of an exam in the order their columns print under a
     * subject, with the letter that heads each.
     *
     * @var array<string, string>
     */
    public const MARK_PART_LETTERS = ['written' => 'C', 'mcq' => 'M', 'practical' => 'P'];

    public function __construct(private readonly ResolveMergedSubjectOutcome $resolveMergedSubjectOutcome) {}

    /**
     * Build the print-ready data for an exam's tabulation sheet from the
     * already-calculated StudentMeritRanking rows: one row per student, one
     * column per subject's marks part (C / M / P), with the result rule's other
     * parts and the subject's total under them. The column set - and whether the
     * sheet is split into group sections - depends on the exam's class:
     * Primary and Class 6-8 get one flat table, Class 9-10 (grouped) gets
     * one table per group, since each group takes different subjects.
     *
     * A sheet of one section passes it as $section, with that section's own
     * rankings; without $rankings the sheet holds the whole class.
     *
     * @param  ?Collection<int, StudentMeritRanking>  $rankings  from rankings()
     * @return array<string, mixed>
     */
    public function handle(Exam $exam, ?Collection $rankings = null, ?Section $section = null): array
    {
        $exam->loadMissing(['examType', 'class']);

        $hasSections = $exam->class?->sections()->exists() ?? false;

        $rankings = ($rankings ?? $this->rankings($exam))->values();

        if ($rankings->isEmpty()) {
            return [
                'exam' => $exam,
                'section' => $section,
                'hasSections' => $hasSections,
                'view' => null,
                'orientation' => 'P',
                'isEmpty' => true,
            ];
        }

        // In the school-wide subject order (sort_order, then id), so the
        // tabulation sheet lists subjects like the marksheet.
        $subjectConfigs = $exam->subjectConfigs()->orderedBySubject()->with('subject')->get()->keyBy('subject_id');

        $resultsByStudent = StudentResult::where('exam_id', $exam->id)
            ->inExamSubjects()
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $results): Collection => $results->keyBy('subject_id'));

        $gradeScales = GradeScale::cached();

        $merges = $exam->subjectMerges()->get();
        $mergeContext = [
            'merges' => $merges,
            'subjectConfigs' => $subjectConfigs,
            'gradeScales' => $gradeScales,
            'subjectTypeRecords' => ClassGroupSubject::recordsBySubjectForClass($exam->class_id),
            // part name → short label, where the result rule's parts print under each subject
            'partLabels' => $exam->showsResultBreakdownOn('tabulation_sheet') ? self::partLabels($exam) : [],
            // student_id → class subject IDs they are exempted from
            'exemptSubjectIds' => StudentSubjectExemption::subjectIdsByStudentForExam($exam),
        ];
        // Attendance the result rule adds to the grand total: its own column before Total.
        $attendanceFullMarks = $rankings->max('attendance_full_marks');
        $partLegend = collect([...self::markPartNames($exam, $subjectConfigs), ...$mergeContext['partLabels']])
            ->map(fn (string $short, string $name): string => $short === __($name) ? $short : "{$short} = ".__($name))
            ->implode(', ');

        $class = $exam->class;

        if ($class?->has_group) {
            return [
                'exam' => $exam,
                'section' => $section,
                'hasSections' => $hasSections,
                'view' => 'documents.tabulation-sheet-secondary-grouped',
                'orientation' => 'L',
                'isEmpty' => false,
                'hasMerges' => $merges->isNotEmpty(),
                'partLegend' => $partLegend,
                'attendanceFullMarks' => $attendanceFullMarks,
                'blocks' => $this->buildGroupBlocks($exam, $rankings, $resultsByStudent, $gradeScales, $hasSections, $mergeContext),
            ];
        }

        $subjects = $subjectConfigs->pluck('subject')->filter()->values();

        return [
            'exam' => $exam,
            'section' => $section,
            'hasSections' => $hasSections,
            'view' => $class?->level === ClassLevel::Primary
                ? 'documents.tabulation-sheet-primary'
                : 'documents.tabulation-sheet-secondary',
            'orientation' => $class?->level === ClassLevel::Primary ? 'P' : 'L',
            'isEmpty' => false,
            'subjects' => $subjects,
            'hasMerges' => $merges->isNotEmpty(),
            'partLegend' => $partLegend,
            'attendanceFullMarks' => $attendanceFullMarks,
            'columns' => $this->columnGroups($subjects, $merges, $subjectConfigs),
            'rows' => $rankings->map(
                fn (StudentMeritRanking $ranking): array => $this->buildRow($ranking, $subjects, $resultsByStudent, $gradeScales, $hasSections, $mergeContext)
            )->values(),
        ];
    }

    /**
     * The exam's students as the sheet lists them, by roll.
     *
     * @return Collection<int, StudentMeritRanking>
     */
    public function rankings(Exam $exam): Collection
    {
        return $exam->meritRankings()
            ->with(['student.user', 'student.group', 'section'])
            ->orderedByStudentRoll()
            ->get();
    }

    /**
     * @param  Collection<int, StudentMeritRanking>  $rankings
     * @param  Collection<int, Collection<int, StudentResult>>  $resultsByStudent
     * @param  Collection<int, GradeScale>  $gradeScales
     * @param  array{merges: Collection<int, ExamSubjectMerge>, subjectConfigs: Collection, gradeScales: Collection, subjectTypeRecords: Collection, partLabels: array<string, string>, exemptSubjectIds: Collection<int, Collection<int, int>>}  $mergeContext
     * @return array<int, array<string, mixed>>
     */
    private function buildGroupBlocks(
        Exam $exam,
        Collection $rankings,
        Collection $resultsByStudent,
        Collection $gradeScales,
        bool $hasSections,
        array $mergeContext
    ): array {
        $groups = $exam->class->groups()->inSecondaryGroupOrder()->get();

        $blocks = [];

        foreach ($groups as $group) {
            $groupRankings = $rankings
                ->filter(fn (StudentMeritRanking $ranking): bool => $ranking->student?->current_group_id === $group->id)
                ->values();

            if ($groupRankings->isEmpty()) {
                continue;
            }

            // The exam's subjects this group takes - a paper (Biology 1st
            // Paper) by its main subject's syllabus record.
            $groupSubjects = $mergeContext['subjectConfigs']
                ->pluck('subject')
                ->filter()
                ->filter(fn (Subject $subject): bool => ClassGroupSubject::isTakenByGroup($mergeContext['subjectTypeRecords']->get((int) $subject->id), (int) $group->id))
                ->filter(fn (Subject $subject): bool => $groupRankings->contains(
                    fn (StudentMeritRanking $ranking): bool => $resultsByStudent->get($ranking->student_id)?->has($subject->id) ?? false
                ))
                ->values();

            $blocks[] = [
                'group' => $group,
                'subjects' => $groupSubjects,
                'columns' => $this->columnGroups(
                    $groupSubjects,
                    ExamSubjectMerge::applyingToGroup($mergeContext['merges'], $mergeContext['subjectTypeRecords'], (int) $group->id),
                    $mergeContext['subjectConfigs'],
                ),
                'rows' => $groupRankings->map(
                    fn (StudentMeritRanking $ranking): array => $this->buildRow($ranking, $groupSubjects, $resultsByStudent, $gradeScales, $hasSections, $mergeContext)
                )->values(),
            ];
        }

        return $blocks;
    }

    /**
     * @param  Collection<int, Subject>  $subjects
     * @param  Collection<int, Collection<int, StudentResult>>  $resultsByStudent
     * @param  Collection<int, GradeScale>  $gradeScales
     * @param  array{merges: Collection<int, ExamSubjectMerge>, subjectConfigs: Collection, gradeScales: Collection, subjectTypeRecords: Collection, partLabels: array<string, string>, exemptSubjectIds: Collection<int, Collection<int, int>>}  $mergeContext
     * @return array<string, mixed>
     */
    private function buildRow(
        StudentMeritRanking $ranking,
        Collection $subjects,
        Collection $resultsByStudent,
        Collection $gradeScales,
        bool $hasSections,
        array $mergeContext
    ): array {
        $studentResults = $resultsByStudent->get($ranking->student_id) ?? collect();
        $exemptSubjectIds = $mergeContext['exemptSubjectIds']->get((int) $ranking->student_id) ?? collect();
        // A subject without marks that the student is exempted from (a paper by its main subject).
        $isExempt = fn (int $subjectId): bool => ! $studentResults->has($subjectId)
            && $exemptSubjectIds->has((int) ($mergeContext['subjectTypeRecords']->get($subjectId)?->first()?->subject_id ?? 0));

        $marks = $subjects->mapWithKeys(function (Subject $subject) use ($studentResults, $mergeContext, $isExempt): array {
            $result = $studentResults->get($subject->id);
            // A result-rule result has marks even when this exam itself was missed.
            $isAbsent = $result !== null && $result->is_absent && ! $result->hasWeightedResult();

            return [$subject->id => [
                'value' => ($result && ! $isAbsent) ? $result->effective_marks : null,
                'is_absent' => $isAbsent,
                'is_exempt' => $isExempt((int) $subject->id),
                'mark_parts' => $result ? self::markParts($result) : [],
                'parts' => $result ? self::partLines($result, $mergeContext['partLabels']) : [],
            ]];
        });

        // Each merged subject's marks, keyed "merge:{id}" - only the merges
        // whose papers the student's group both takes.
        $groupId = $ranking->student?->current_group_id;
        $studentMerges = ExamSubjectMerge::applyingToGroup($mergeContext['merges'], $mergeContext['subjectTypeRecords'], $groupId !== null ? (int) $groupId : null);

        foreach ($studentMerges as $merge) {
            [$firstId, $secondId] = $merge->subjectIds();
            $first = $studentResults->get($firstId);
            $second = $studentResults->get($secondId);

            if (! $first && ! $second) {
                if ($isExempt($firstId)) {
                    $marks->put("merge:{$merge->id}", ['value' => null, 'is_absent' => false, 'is_exempt' => true]);
                }

                continue;
            }

            $outcome = $this->resolveMergedSubjectOutcome->execute(
                $merge,
                $first,
                $second,
                $mergeContext['subjectConfigs']->get($firstId),
                $mergeContext['subjectConfigs']->get($secondId),
                $mergeContext['gradeScales'],
            );

            $marks->put("merge:{$merge->id}", [
                'value' => $outcome['is_absent'] ? null : $outcome['marks'],
                'is_absent' => $outcome['is_absent'],
            ]);
        }

        return [
            'roll_no' => $ranking->student?->roll_no,
            'name' => $ranking->student?->user?->name ?? '-',
            'section_name' => $hasSections ? $ranking->section?->name : null,
            'marks' => $marks,
            'total_marks' => $ranking->total_marks,
            'attendance_marks' => $ranking->attendance_marks,
            'gpa' => $ranking->gpa,
            'grade_label' => GradeScale::fromGpa((float) $ranking->gpa, $gradeScales)?->letter_grade,
            'class_rank' => $ranking->class_rank,
            'section_rank' => $ranking->section_rank,
        ];
    }

    /**
     * The sheet's subject columns in order: an unmerged subject is one paper;
     * a merged subject is three (1st paper | 2nd paper | merged marks) under
     * its own name, placed where its first paper would be. Each paper has a
     * column per marks part it is examined in (mark_parts). A merge shows only
     * when one of its papers is among the subjects.
     *
     * @param  Collection<int, Subject>  $subjects
     * @param  Collection<int, ExamSubjectMerge>  $merges
     * @param  Collection<int, ExamSubjectConfig>  $subjectConfigs  subject_id → config, for the subject's name in this exam
     * @return Collection<int, array{key: int|string, label: string, papers: list<int>, mark_parts: array<int, list<string>>}>
     */
    private function columnGroups(Collection $subjects, Collection $merges, Collection $subjectConfigs): Collection
    {
        $columns = collect();
        $emittedMergeIds = [];

        foreach ($subjects as $subject) {
            $merge = $merges->first(fn (ExamSubjectMerge $merge): bool => in_array((int) $subject->id, $merge->subjectIds(), true));

            if (! $merge) {
                $columns->push(['key' => (int) $subject->id, 'label' => $subjectConfigs->get($subject->id)?->subjectDisplayName($subject) ?? $subject->display_name, 'papers' => [(int) $subject->id], 'mark_parts' => [(int) $subject->id => self::examinedParts($subjectConfigs->get($subject->id))]]);

                continue;
            }

            if (in_array($merge->id, $emittedMergeIds, true)) {
                continue;
            }

            $emittedMergeIds[] = $merge->id;
            [$firstId, $secondId] = $merge->subjectIds();

            $columns->push([
                'key' => "merge:{$merge->id}",
                'label' => $merge->display_name,
                'papers' => [$firstId, $secondId],
                'mark_parts' => [
                    $firstId => self::examinedParts($subjectConfigs->get($firstId)),
                    $secondId => self::examinedParts($subjectConfigs->get($secondId)),
                ],
            ]);
        }

        return $columns;
    }

    /**
     * The marks parts a subject is examined in (those with full marks), in
     * column order - the written part alone where none is set.
     *
     * @return list<string>
     */
    private static function examinedParts(?ExamSubjectConfig $config): array
    {
        return array_values(array_filter(
            array_keys(self::MARK_PART_LETTERS),
            fn (string $part): bool => (float) $config?->{"{$part}_total"} > 0,
        )) ?: ['written'];
    }

    /**
     * What each marks part's letter on this sheet stands for, for the legend:
     * the part's name as set for the class's marksheet → its letter.
     *
     * @param  Collection<int, ExamSubjectConfig>  $subjectConfigs
     * @return array<string, string>
     */
    private static function markPartNames(Exam $exam, Collection $subjectConfigs): array
    {
        return collect(self::MARK_PART_LETTERS)
            ->only($subjectConfigs->flatMap(fn (ExamSubjectConfig $config): array => self::examinedParts($config))->unique()->all())
            ->mapWithKeys(fn (string $letter, string $part): array => [MarksheetLayout::markPartLabel($part, $exam->class) => $letter])
            ->all();
    }

    /**
     * The marks a student got in each part of this exam itself - the absent
     * letter for a part they missed, null where no marks were entered.
     *
     * @return array<string, float|string|null>
     */
    private static function markParts(StudentResult $result): array
    {
        $isTheoryAbsent = $result->is_absent || $result->is_theory_absent;
        $isPracticalAbsent = $result->is_absent || $result->is_practical_absent;

        return [
            'written' => $isTheoryAbsent ? self::ABSENT_MARK : $result->written_marks,
            'mcq' => $isTheoryAbsent ? self::ABSENT_MARK : $result->mcq_marks,
            'practical' => $isPracticalAbsent ? self::ABSENT_MARK : $result->practical_marks,
        ];
    }

    /**
     * Whether a result rule's part is this exam itself - its marks print in
     * the C / M / P columns, not as a part under them.
     *
     * @param  array<string, mixed>  $component
     */
    private static function isOwnPart(array $component, Exam $exam): bool
    {
        return ($component['source'] ?? ResultComponentSource::Exam->value) === ResultComponentSource::Exam->value
            && (int) ($component['exam_type_id'] ?? 0) === (int) $exam->exam_type_id;
    }

    /**
     * A short label for each of the result rule's other parts - the first
     * letter of each word (Class Test → CT, Tutorial → T); a part whose short
     * label another part or a marks part (C / M / P) shares keeps its full name.
     *
     * @return array<string, string> part name → short label
     */
    private static function partLabels(Exam $exam): array
    {
        // Attendance on the grand total is under no subject - it has its own column.
        $names = collect($exam->result_rule_snapshot['components'] ?? [])
            ->reject(fn (array $component): bool => ResolveGrandTotalAttendanceMarks::isGrandTotal($component) || self::isOwnPart($component, $exam))
            ->pluck('name')
            ->filter()
            ->unique()
            ->values();

        $shortLabels = $names->mapWithKeys(fn (string $name): array => [
            $name => collect(preg_split('/\s+/u', trim(__($name))) ?: [])
                ->filter()
                ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
                ->implode(''),
        ]);

        $shared = $shortLabels->duplicates()->values()->merge(self::MARK_PART_LETTERS);

        return $shortLabels
            ->map(fn (string $short, string $name): string => $short === '' || $shared->contains($short) ? __($name) : $short)
            ->all();
    }

    /**
     * "T 12", "A 9" - what each of the rule's other parts gave a result, for
     * the cell under its C / M / P marks.
     *
     * @param  array<string, string>  $partLabels
     * @return list<string>
     */
    private static function partLines(StudentResult $result, array $partLabels): array
    {
        if ($partLabels === [] || ! $result->hasWeightedResult()) {
            return [];
        }

        return collect($result->result_breakdown ?? [])
            ->where('held', true)
            ->filter(fn (array $part): bool => isset($partLabels[$part['name']]))
            ->map(fn (array $part): string => $partLabels[$part['name']].' '.($part['is_absent'] ? self::ABSENT_MARK : rtrim(rtrim(number_format((float) $part['marks'], 2), '0'), '.')))
            ->values()
            ->all();
    }
}
