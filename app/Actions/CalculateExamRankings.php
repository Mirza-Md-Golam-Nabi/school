<?php

namespace App\Actions;

use App\Actions\Attendance\ResolveGrandTotalAttendanceMarks;
use App\Enums\MeritRankOrder;
use App\Models\ClassGroupSubject;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectMerge;
use App\Models\GradeScale;
use App\Models\StudentMeritRanking;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use Illuminate\Support\Collection;

class CalculateExamRankings
{
    /**
     * Grade points of the additional (4th) subject that do not count - only
     * what it earns above this is added to the GPA.
     */
    public const ADDITIONAL_SUBJECT_GRADE_POINT_DEDUCTION = 2.0;

    /**
     * Share of the additional (4th) subject's full marks that does not count
     * towards the total - 40 marks of a 100-mark subject.
     */
    public const ADDITIONAL_SUBJECT_MARKS_DEDUCTION_PERCENTAGE = 40.0;

    public const MAX_GPA = 5.0;

    public function __construct(
        private readonly CalculateWeightedResults $calculateWeightedResults,
        private readonly ResolveIsExtraOptionalSubject $resolveIsExtraOptionalSubject,
        private readonly ResolveSubjectOutcome $resolveSubjectOutcome,
        private readonly ResolveMergedSubjectOutcome $resolveMergedSubjectOutcome,
        private readonly ResolveGrandTotalAttendanceMarks $resolveGrandTotalAttendanceMarks,
    ) {}

    public function execute(Exam $exam): int
    {
        if (! ExamSubjectConfig::where('exam_id', $exam->id)->exists()) {
            return 0;
        }

        $this->calculateWeightedResults->execute($exam);

        $studentData = $this->summarizeStudents($exam);

        if ($studentData === []) {
            return 0;
        }

        $studentIds = collect($studentData)->pluck('student_id');

        $rankOrder = MeritRankOrder::forClass($exam->class()->first());
        $classRankMap = $this->calculateTieredRanks(collect($studentData), $rankOrder);
        $sectionRankMap = $this->calculateSectionRanks($studentData, $rankOrder);

        $existingRankings = StudentMeritRanking::where('exam_id', $exam->id)
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy('student_id');

        foreach ($studentData as $data) {
            $ranking = $existingRankings->get($data['student_id'])
                ?? new StudentMeritRanking(['exam_id' => $exam->id, 'student_id' => $data['student_id']]);

            $ranking->fill([
                'class_id' => $data['class_id'],
                'section_id' => $data['section_id'],
                'total_marks' => $data['total_marks'],
                'attendance_marks' => $data['attendance_marks'],
                'attendance_full_marks' => $data['attendance_full_marks'],
                'gpa' => $data['gpa'],
                'class_rank' => $classRankMap[$data['student_id']] ?? null,
                'section_rank' => $sectionRankMap[$data['student_id']] ?? null,
            ])->save();
        }

        $this->logCalculation($exam, count($studentData));

        return count($studentData);
    }

    /**
     * Per-student result summary for this exam, read straight from the saved
     * StudentResult rows without writing anything: total marks, GPA, whether
     * the student failed overall and in how many GPA-counting subjects (a
     * merged subject counts once; an extra optional subject never counts).
     * failed_subject_keys names those subjects: "subject:{id}" or "merge:{id}".
     * is_fully_absent marks a student absent in every subject they have a
     * result for - they did not sit the exam, so they get no rank and the
     * exam report leaves them out of its examinee counts.
     *
     * Where the result rule adds attendance to the grand total, its marks are
     * in total_marks (and attendance_marks); failing it where it must be
     * passed fails the student overall (is_attendance_fail) without counting
     * as a failed subject.
     *
     * Used by execute() to save rankings and by the exam result report.
     *
     * @return list<array{student_id: int, class_id: int, section_id: ?int, group_id: ?int, total_marks: float, attendance_marks: ?float, attendance_full_marks: ?float, gpa: float, is_overall_fail: bool, is_attendance_fail: bool, is_fully_absent: bool, failed_subject_count: int, failed_subject_keys: list<string>}>
     */
    public function summarizeStudents(Exam $exam): array
    {
        $subjectConfigs = ExamSubjectConfig::where('exam_id', $exam->id)
            ->get()
            ->keyBy('subject_id');

        if ($subjectConfigs->isEmpty()) {
            return [];
        }

        // A subject removed from the exam counts nowhere, though its marks stay.
        $results = StudentResult::where('exam_id', $exam->id)
            ->inExamSubjects()
            ->get()
            ->groupBy('student_id');

        if ($results->isEmpty()) {
            return [];
        }

        $studentIds = $results->keys()->map(fn ($id) => (int) $id);

        $profiles = StudentProfile::whereIn('id', $studentIds)
            ->get(['id', 'current_group_id', 'current_section_id'])
            ->keyBy('id');

        // subject_id → Collection of ClassGroupSubject records (a paper gets its main subject's)
        $subjectTypeRecords = ClassGroupSubject::recordsBySubjectForClass($exam->class_id);

        // student_id → Collection of the student's chosen optional-subject roles for this class
        $optionalSelections = StudentOptionalSubject::where('class_id', $exam->class_id)
            ->whereIn('student_id', $studentIds)
            ->get()
            ->groupBy('student_id');

        return $this->buildStudentData(
            $results,
            $profiles,
            $subjectConfigs,
            $subjectTypeRecords,
            $optionalSelections,
            $exam->subjectMerges()->get(),
            $exam->class_id,
            GradeScale::cached(),
            $this->resolveGrandTotalAttendanceMarks->marksFor($exam, $studentIds),
        );
    }

    private function logCalculation(Exam $exam, int $studentCount): void
    {
        activity('merit_ranking')
            ->performedOn($exam)
            ->event('calculated')
            ->withProperties([
                'attributes' => [
                    'exam_id' => $exam->id,
                    'exam_id_label' => $exam->displayLabel(),
                    'class_id' => $exam->class_id,
                    'class_id_label' => $exam->class?->name,
                    'session_year' => $exam->session_year,
                    'ranked_student_count' => $studentCount,
                ],
            ])
            ->log("Merit ranking calculated for {$exam->displayLabel()} - {$studentCount} students ranked.");
    }

    /**
     * Per student: total marks and GPA. Each merged subject (two papers) counts
     * as one subject in the GPA, by its single grade point, but its papers' own
     * marks go into the total - the same total the marksheet's Obtained Marks
     * prints; every other subject counts on its own, and so
     * does a merged paper whose other paper the student's group does not take.
     *
     * GPA = (grade points of the compulsory + main optional subjects
     * + the additional subject's grade point above 2) ÷ the number of
     * compulsory + main optional subjects, at most 5.00. The additional
     * subject adds only its marks above 40% of its full marks to the total.
     *
     * @param  Collection<int, Collection<int, StudentResult>>  $results
     * @param  Collection<int, ExamSubjectConfig>  $subjectConfigs
     * @param  Collection<int, Collection<int, ClassGroupSubject>>  $subjectTypeRecords
     * @param  Collection<int, Collection<int, StudentOptionalSubject>>  $optionalSelections
     * @param  Collection<int, ExamSubjectMerge>  $merges
     * @param  Collection<int, array{marks: float, full_marks: float, passed: ?bool, is_missing: bool}>  $grandTotalAttendance
     */
    private function buildStudentData(
        Collection $results,
        Collection $profiles,
        Collection $subjectConfigs,
        Collection $subjectTypeRecords,
        Collection $optionalSelections,
        Collection $merges,
        int $classId,
        Collection $gradeScales,
        Collection $grandTotalAttendance,
    ): array {
        $studentData = [];

        foreach ($results as $studentId => $studentResults) {
            $profile = $profiles->get((int) $studentId);
            $studentGroupId = $profile?->current_group_id
                ? (int) $profile->current_group_id
                : null;
            // A merge whose papers the student's group does not both take
            // leaves the paper it does take as a subject of its own.
            $studentMerges = ExamSubjectMerge::applyingToGroup($merges, $subjectTypeRecords, $studentGroupId);
            $mergedSubjectIds = $studentMerges->flatMap(fn (ExamSubjectMerge $merge): array => $merge->subjectIds());
            $studentOptionalSelections = $optionalSelections->get((int) $studentId);
            $studentResults = $studentResults->keyBy('subject_id');
            $isFullyAbsent = $studentResults->every(fn (StudentResult $result): bool => (bool) $result->is_absent);

            $units = [];

            foreach ($studentResults as $subjectId => $result) {
                if ($mergedSubjectIds->contains((int) $subjectId)) {
                    continue;
                }

                $config = $subjectConfigs->get($subjectId);
                $outcome = $this->resolveSubjectOutcome->execute($result, $config, $gradeScales);
                $units[] = [
                    'key' => "subject:{$subjectId}",
                    'subject_id' => (int) $subjectId,
                    'marks' => $result->effective_marks,
                    'full_marks' => $result->resolveFullMarks((float) ($config?->total_marks ?: 100)),
                ] + $outcome;
            }

            foreach ($studentMerges as $merge) {
                [$firstId, $secondId] = $merge->subjectIds();
                $first = $studentResults->get($firstId);
                $second = $studentResults->get($secondId);

                // The student takes neither paper.
                if (! $first && ! $second) {
                    continue;
                }

                $outcome = $this->resolveMergedSubjectOutcome->execute(
                    $merge,
                    $first,
                    $second,
                    $subjectConfigs->get($firstId),
                    $subjectConfigs->get($secondId),
                    $gradeScales,
                );
                $units[] = [
                    'key' => "merge:{$merge->id}",
                    'subject_id' => $first ? $firstId : $secondId,
                    'marks' => $outcome['papers_marks'],
                    'full_marks' => $outcome['papers_full_marks'],
                ] + $outcome;
            }

            $totalMarks = 0.0;
            $isOverallFail = false;
            $failedSubjectKeys = [];
            $gradePoints = [];
            $additionalBonus = 0.0;

            foreach ($units as $unit) {
                $isExtraOptional = $this->resolveIsExtraOptionalSubject->execute(
                    $subjectTypeRecords,
                    $studentOptionalSelections,
                    $unit['subject_id'],
                    $studentGroupId
                );

                if ($isExtraOptional) {
                    // Additional (4th) subject: a fail or absence adds nothing and
                    // costs nothing; a pass adds only what is above 2 grade points
                    // and above 40% of its full marks.
                    if (! $unit['is_fail']) {
                        $additionalBonus += max(0.0, (float) $unit['grade']->grade_point - self::ADDITIONAL_SUBJECT_GRADE_POINT_DEDUCTION);
                        $totalMarks += max(0.0, (float) $unit['marks'] - (float) $unit['full_marks'] * self::ADDITIONAL_SUBJECT_MARKS_DEDUCTION_PERCENTAGE / 100);
                    }

                    continue;
                }

                $totalMarks += (float) $unit['marks'];

                if ($unit['is_fail']) {
                    // Compulsory or main_optional fail (or absence) → overall fail
                    $isOverallFail = true;
                    $failedSubjectKeys[] = $unit['key'];
                }

                $gradePoints[] = $unit['is_fail'] ? 0.0 : (float) $unit['grade']->grade_point;
            }

            // Attendance on the grand total: its marks once, never in the GPA.
            $attendance = $grandTotalAttendance->get((int) $studentId);
            $isAttendanceFail = ($attendance['passed'] ?? null) === false;

            if ($attendance) {
                $totalMarks += $attendance['marks'];
                $isOverallFail = $isOverallFail || $isAttendanceFail;
            }

            if ($isOverallFail || empty($gradePoints)) {
                $gpa = 0.0;
            } else {
                // Divided by the compulsory + main optional subjects only, capped at 5.00.
                $gpa = round(min(self::MAX_GPA, (array_sum($gradePoints) + $additionalBonus) / count($gradePoints)), 2);
            }

            $studentData[] = [
                'student_id' => (int) $studentId,
                'class_id' => $classId,
                'section_id' => $profile?->current_section_id,
                'group_id' => $studentGroupId,
                'total_marks' => round($totalMarks, 2),
                'attendance_marks' => $attendance['marks'] ?? null,
                'attendance_full_marks' => $attendance['full_marks'] ?? null,
                'gpa' => $gpa,
                'is_overall_fail' => $isOverallFail,
                'is_attendance_fail' => $isAttendanceFail,
                'is_fully_absent' => $isFullyAbsent,
                'failed_subject_count' => count($failedSubjectKeys),
                'failed_subject_keys' => $failedSubjectKeys,
            ];
        }

        return $studentData;
    }

    /**
     * Two-tier ranking:
     *  - Tier 1: students who passed overall → ranked by GPA and total_marks,
     *    in the class's merit rank order
     *  - Tier 2: students who failed overall (or were absent in a compulsory/main
     *    optional subject) → ranked among themselves the same way, after tier 1
     *
     * Students absent in every subject are left unranked.
     *
     * @param  Collection<int, array<string, mixed>>  $studentData
     */
    private function calculateTieredRanks(Collection $studentData, MeritRankOrder $rankOrder): array
    {
        $studentData = $studentData->where('is_fully_absent', false);
        $passed = $this->sortForRanking($studentData->where('is_overall_fail', false), $rankOrder);
        $failed = $this->sortForRanking($studentData->where('is_overall_fail', true), $rankOrder);

        return $this->calculateRanks($passed, 0) + $this->calculateRanks($failed, $passed->count());
    }

    /**
     * Ranks by GPA then total_marks, or total_marks then GPA - the first one
     * decides and the second breaks ties.
     *
     * @param  Collection<int, array<string, mixed>>  $students
     */
    private function sortForRanking(Collection $students, MeritRankOrder $rankOrder): Collection
    {
        return $students
            ->sort(fn (array $a, array $b): int => $rankOrder->compare($a, $b))
            ->values();
    }

    /**
     * RANK() style: students tied on both GPA and total_marks share the same
     * rank, and the next rank skips accordingly (1,2,2,4).
     *
     * @param  Collection<int, array<string, mixed>>  $sorted
     */
    private function calculateRanks(Collection $sorted, int $offset = 0): array
    {
        $rankMap = [];
        $prevKey = null;
        $rank = 0;

        foreach ($sorted as $index => $data) {
            $key = [(float) $data['gpa'], (float) $data['total_marks']];

            if ($key !== $prevKey) {
                $rank = $index + 1 + $offset;
                $prevKey = $key;
            }

            $rankMap[$data['student_id']] = $rank;
        }

        return $rankMap;
    }

    /** @param array<int, array<string, mixed>> $studentData */
    private function calculateSectionRanks(array $studentData, MeritRankOrder $rankOrder): array
    {
        $sectionRankMap = [];

        foreach (collect($studentData)->where('is_fully_absent', false)->groupBy('section_id') as $sectionStudents) {
            $passed = $this->sortForRanking($sectionStudents->where('is_overall_fail', false), $rankOrder);
            $failed = $this->sortForRanking($sectionStudents->where('is_overall_fail', true), $rankOrder);

            $sectionRankMap += $this->calculateRanks($passed, 0) + $this->calculateRanks($failed, $passed->count());
        }

        return $sectionRankMap;
    }
}
