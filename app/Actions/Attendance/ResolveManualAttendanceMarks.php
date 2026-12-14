<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksPlacement;
use App\Enums\ResultComponentSource;
use App\Enums\ResultFullMarksMode;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ResultRule;
use App\Models\StudentAttendanceMark;
use App\Models\StudentResult;
use App\Models\Subject;
use Illuminate\Support\Collection;

/**
 * Attendance marks written by hand for an exam whose result rule says so,
 * instead of being worked out from the days present.
 *
 * One number for every subject is stored without a subject. Per subject, a
 * paper's number is stored on its main subject (Bangla, not Bangla 1st
 * Paper) and shared out equally among the main subject's papers in the exam
 * - every paper's attendance part is the same size, since a rule scales all
 * subjects to its full marks. The limit for the main subject is therefore
 * the part's marks times the number of papers.
 */
class ResolveManualAttendanceMarks
{
    /**
     * The exam's hand-written attendance setting, or null when its result
     * has no attendance part or works it out from the days present. A
     * published exam keeps the copy of the rule it was calculated with.
     *
     * part_marks is for a subject out of the rule's full marks; where
     * results are out of each subject's own full marks, a subject's number
     * is the share of its own (see maxMarks()).
     *
     * @return array{input: AttendanceMarksInput, part_marks: float, weight_percent: float, uses_subject_full_marks: bool}|null
     */
    public function settingsFor(Exam $exam): ?array
    {
        $snapshot = $exam->is_published && $exam->result_rule_snapshot
            ? $exam->result_rule_snapshot
            : ResultRule::forExam($exam)?->snapshot();

        $component = collect($snapshot['components'] ?? [])
            ->firstWhere('source', ResultComponentSource::Attendance->value);

        $input = AttendanceMarksInput::tryFrom((string) ($component['attendance_input'] ?? '')) ?? AttendanceMarksInput::Calculated;

        if (! $component || ! $input->isManual()) {
            return null;
        }

        return [
            'input' => $input,
            // On the grand total the part is worth its own maximum marks.
            'part_marks' => round(($component['attendance_placement'] ?? null) === AttendanceMarksPlacement::GrandTotal->value
                ? (float) ($component['max_marks'] ?? 0)
                : (float) $component['weight_percent'] / 100 * (float) $snapshot['full_marks'], 2),
            'weight_percent' => (float) $component['weight_percent'],
            'uses_subject_full_marks' => ($component['attendance_placement'] ?? null) !== AttendanceMarksPlacement::GrandTotal->value
                && (ResultFullMarksMode::tryFrom((string) ($snapshot['full_marks_mode'] ?? '')) ?? ResultFullMarksMode::Fixed)->usesSubjectFullMarks(),
        ];
    }

    /**
     * The subject a number for $subjectId is stored on: its main subject
     * for a paper, else itself.
     */
    public function storageSubjectId(int $subjectId): int
    {
        return (int) (Subject::withTrashed()->whereKey($subjectId)->value('parent_subject_id') ?? $subjectId);
    }

    /**
     * How many of the exam's subjects share the number stored on
     * $storageSubjectId: its papers in the exam (or the subject itself).
     */
    public function sharingCount(Exam $exam, int $storageSubjectId): int
    {
        $count = ExamSubjectConfig::where('exam_id', $exam->id)
            ->whereIn('subject_id', Subject::withTrashed()
                ->where(fn ($query) => $query->whereKey($storageSubjectId)->orWhere('parent_subject_id', $storageSubjectId))
                ->select('id'))
            ->count();

        return max(1, $count);
    }

    /**
     * The most a hand-written number may be: the part's marks, times the
     * number of papers for a main subject's number. Where results are out of
     * each subject's own full marks, a subject's number is its share of its
     * papers' own Total Marks added up.
     *
     * @param  array{input: AttendanceMarksInput, part_marks: float, weight_percent?: float, uses_subject_full_marks?: bool}  $settings
     */
    public function maxMarks(Exam $exam, array $settings, ?int $storageSubjectId): float
    {
        if ($settings['input'] === AttendanceMarksInput::ManualForAll || $storageSubjectId === null) {
            return $settings['part_marks'];
        }

        if ($settings['uses_subject_full_marks'] ?? false) {
            $ownFullMarks = (float) ExamSubjectConfig::where('exam_id', $exam->id)
                ->whereIn('subject_id', Subject::withTrashed()
                    ->where(fn ($query) => $query->whereKey($storageSubjectId)->orWhere('parent_subject_id', $storageSubjectId))
                    ->select('id'))
                ->sum('total_marks');

            return round(($settings['weight_percent'] ?? 0) / 100 * $ownFullMarks, 2);
        }

        return round($settings['part_marks'] * $this->sharingCount($exam, $storageSubjectId), 2);
    }

    /**
     * Every hand-written number of the exam, keyed "student_id-subject_id"
     * (subject 0 = every subject).
     *
     * @return Collection<string, float>
     */
    public function marksFor(Exam $exam): Collection
    {
        return StudentAttendanceMark::where('exam_id', $exam->id)
            ->get()
            ->mapWithKeys(fn (StudentAttendanceMark $mark): array => [
                "{$mark->student_id}-".(int) $mark->subject_id => (float) $mark->marks,
            ]);
    }

    /**
     * Students in the result who still have no hand-written number - they
     * get 0 when the result is calculated. Per subject, counted by the
     * subject the number is written on.
     *
     * @return array{count: int, subjects: array<string, int>}
     */
    public function missing(Exam $exam): array
    {
        $settings = $this->settingsFor($exam);

        if (! $settings) {
            return ['count' => 0, 'subjects' => []];
        }

        $entered = $this->marksFor($exam);

        $results = StudentResult::where('exam_id', $exam->id)
            ->whereIn('subject_id', ExamSubjectConfig::where('exam_id', $exam->id)->select('subject_id'))
            ->get(['student_id', 'subject_id']);

        if ($settings['input'] === AttendanceMarksInput::ManualForAll) {
            $count = $results->pluck('student_id')
                ->unique()
                ->reject(fn (int $studentId): bool => $entered->has("{$studentId}-0"))
                ->count();

            return ['count' => $count, 'subjects' => []];
        }

        $storageOf = Subject::withTrashed()
            ->whereIn('id', $results->pluck('subject_id')->unique())
            ->get(['id', 'parent_subject_id'])
            ->mapWithKeys(fn (Subject $subject): array => [$subject->id => (int) ($subject->parent_subject_id ?? $subject->id)]);

        $missingPairs = $results
            ->map(fn (StudentResult $result): array => [(int) $result->student_id, $storageOf->get($result->subject_id, (int) $result->subject_id)])
            ->unique(fn (array $pair): string => "{$pair[0]}-{$pair[1]}")
            ->reject(fn (array $pair): bool => $entered->has("{$pair[0]}-{$pair[1]}"));

        $names = Subject::withTrashed()->whereIn('id', $missingPairs->pluck(1)->unique())->pluck('name', 'id');

        $subjects = $missingPairs
            ->countBy(fn (array $pair): string => (string) ($names->get($pair[1]) ?? "#{$pair[1]}"))
            ->sortKeys()
            ->all();

        return ['count' => $missingPairs->count(), 'subjects' => $subjects];
    }
}
