<?php

namespace App\Actions\Attendance;

use App\Actions\ResolveExamResultSources;
use App\Enums\AttendanceMarksInput;
use App\Enums\AttendanceMarksMethod;
use App\Enums\AttendanceMarksPlacement;
use App\Enums\ResultComponentSource;
use App\Enums\ResultRounding;
use App\Models\Exam;
use Illuminate\Support\Collection;

/**
 * The attendance marks a result rule adds to each student's grand total
 * once - not to any subject - when its attendance part is placed there.
 *
 * The marks are out of the part's own maximum marks: worked out from the
 * days present (in proportion or by the step table, every subject's days
 * together under class-wise attendance), or the one number written by hand
 * on the Attendance Totals page (none = 0). They are rounded like the
 * rule's results. Read from the rule copy kept on the exam, which the
 * result calculation refreshes until the exam is published.
 */
class ResolveGrandTotalAttendanceMarks
{
    public function __construct(
        private readonly ResolveExamResultSources $resolveExamResultSources,
        private readonly ResolveResultAttendanceDays $resolveResultAttendanceDays,
        private readonly ResolveManualAttendanceMarks $resolveManualAttendanceMarks,
    ) {}

    /**
     * The rule copy's attendance part when it adds to the grand total, else null.
     *
     * @param  array<string, mixed>|null  $snapshot
     * @return array<string, mixed>|null
     */
    public static function componentOf(?array $snapshot): ?array
    {
        $component = collect($snapshot['components'] ?? [])->first(fn (array $component): bool => self::isGrandTotal($component));

        return $component && (float) ($component['max_marks'] ?? 0) > 0 ? $component : null;
    }

    /**
     * Whether a part of a rule copy is attendance added to the grand total.
     *
     * @param  array<string, mixed>  $component
     */
    public static function isGrandTotal(array $component): bool
    {
        return ($component['source'] ?? null) === ResultComponentSource::Attendance->value
            && ($component['attendance_placement'] ?? null) === AttendanceMarksPlacement::GrandTotal->value;
    }

    /**
     * student_id → the student's attendance marks for the grand total.
     * `passed` is null where the part need not be passed on its own, or
     * where no attendance was taken at all.
     *
     * @param  iterable<int>  $studentIds
     * @return Collection<int, array{marks: float, full_marks: float, passed: ?bool, is_missing: bool}>
     */
    public function marksFor(Exam $exam, iterable $studentIds): Collection
    {
        $snapshot = $exam->result_rule_snapshot;
        $component = self::componentOf($snapshot);

        if (! $component) {
            return collect();
        }

        $fullMarks = (float) $component['max_marks'];
        $rounding = ResultRounding::tryFrom((string) ($snapshot['rounding'] ?? '')) ?? ResultRounding::Decimal;
        $mustPass = (bool) ($component['must_pass'] ?? false);
        $passMarks = (float) ($component['pass_marks'] ?? 0);
        $input = AttendanceMarksInput::tryFrom((string) ($component['attendance_input'] ?? '')) ?? AttendanceMarksInput::Calculated;

        $written = $input->isManual() ? $this->resolveManualAttendanceMarks->marksFor($exam) : null;
        $tally = $input->isManual() ? null : $this->resolveResultAttendanceDays->tally(
            $exam,
            $this->resolveExamResultSources->attendanceFrom($exam),
            $this->resolveExamResultSources->attendanceTo($exam),
            (bool) ($component['count_late_as_present'] ?? true),
            (bool) ($component['count_leave_as_present'] ?? false),
        );
        // Class-wise attendance: every subject's days count together.
        $subjectKeys = $tally ? $tally['working_days']->keys()->map(fn (mixed $key): int => (int) $key)->all() : [];
        $method = AttendanceMarksMethod::tryFrom((string) ($component['attendance_method'] ?? '')) ?? AttendanceMarksMethod::Proportional;

        return collect($studentIds)
            ->mapWithKeys(function (int $studentId) use ($written, $tally, $subjectKeys, $method, $component, $fullMarks, $rounding, $mustPass, $passMarks): array {
                if ($written !== null) {
                    $writtenMarks = $written->get("{$studentId}-0");
                    $marks = $rounding->apply(min((float) ($writtenMarks ?? 0), $fullMarks));

                    return [$studentId => [
                        'marks' => $marks,
                        'full_marks' => $fullMarks,
                        'passed' => $mustPass ? $marks >= $passMarks : null,
                        'is_missing' => $writtenMarks === null,
                    ]];
                }

                $days = $this->resolveResultAttendanceDays->daysFor($tally, $studentId, $subjectKeys);
                $isHeld = $days['working_days'] > 0;
                $marks = $isHeld
                    ? $rounding->apply($method->marksFor($days['present_days'] / $days['working_days'] * 100, $fullMarks, $component['attendance_slabs'] ?? []))
                    : 0.0;

                return [$studentId => [
                    'marks' => $marks,
                    'full_marks' => $fullMarks,
                    'passed' => $mustPass && $isHeld ? $marks >= $passMarks : null,
                    'is_missing' => false,
                ]];
            });
    }
}
