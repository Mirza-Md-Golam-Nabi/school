<?php

namespace App\Actions\Attendance;

use App\Enums\AttendanceMode;
use App\Enums\AttendanceStatus;
use App\Models\Attendance;
use App\Models\AttendanceSetting;
use App\Models\Exam;
use App\Models\StudentAttendanceSummary;
use App\Models\StudentProfile;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Days present out of working days, per student, for a result rule's
 * attendance part of one exam.
 *
 * A total written on the Attendance Totals page for this exam comes first;
 * otherwise the daily attendance rows between the two dates are counted.
 * Working days are the dates the class took attendance; a student with no
 * row on such a date was absent. Present always counts; Late and Leave only
 * where the rule ticks them.
 *
 * With class-wise (per subject) attendance every subject counts its own
 * rows - a paper (Physics 1st Paper) also its main subject's and the other
 * way round; with daily attendance every subject gets the same days. A
 * written total is one number for all subjects.
 */
class ResolveResultAttendanceDays
{
    /**
     * Everything counted for the exam's class at once, for daysFor().
     *
     * @return array{is_class_wise: bool, summaries: Collection<int, StudentAttendanceSummary>, working_days: Collection<int, int>, present_days: Collection<string, int>}
     */
    public function tally(Exam $exam, CarbonInterface $from, CarbonInterface $to, bool $countLateAsPresent, bool $countLeaveAsPresent): array
    {
        $isClassWise = AttendanceSetting::current()->attendance_mode === AttendanceMode::ClassWise;

        $rows = fn () => Attendance::where('attendable_type', StudentProfile::class)
            ->where('class_id', $exam->class_id)
            ->where('date', '>=', $from->toDateString())
            ->where('date', '<=', $to->toDateString());

        $presentStatuses = collect([AttendanceStatus::Present])
            ->when($countLateAsPresent, fn (Collection $statuses) => $statuses->push(AttendanceStatus::Late))
            ->when($countLeaveAsPresent, fn (Collection $statuses) => $statuses->push(AttendanceStatus::Leave))
            ->map(fn (AttendanceStatus $status): string => $status->value)
            ->all();

        // Class-wise: keyed by subject (a row without one under 0). Daily:
        // one key for every subject, 0.
        if ($isClassWise) {
            $workingDays = $rows()
                ->selectRaw('coalesce(subject_id, 0) as subject_key, count(distinct date) as days')
                ->groupByRaw('coalesce(subject_id, 0)')
                ->get()
                ->mapWithKeys(fn (Attendance $row): array => [(int) $row->getAttribute('subject_key') => (int) $row->getAttribute('days')]);

            $presentDays = $rows()
                ->whereIn('status', $presentStatuses)
                ->selectRaw('attendable_id, coalesce(subject_id, 0) as subject_key, count(distinct date) as days')
                ->groupByRaw('attendable_id, coalesce(subject_id, 0)')
                ->get()
                ->mapWithKeys(fn (Attendance $row): array => [
                    "{$row->attendable_id}-".(int) $row->getAttribute('subject_key') => (int) $row->getAttribute('days'),
                ]);
        } else {
            $workingDays = collect([0 => $rows()->distinct()->count('date')]);

            $presentDays = $rows()
                ->whereIn('status', $presentStatuses)
                ->selectRaw('attendable_id, count(distinct date) as days')
                ->groupBy('attendable_id')
                ->get()
                ->mapWithKeys(fn (Attendance $row): array => ["{$row->attendable_id}-0" => (int) $row->getAttribute('days')]);
        }

        return [
            'is_class_wise' => $isClassWise,
            'summaries' => StudentAttendanceSummary::where('exam_id', $exam->id)->get()->keyBy('student_id'),
            'working_days' => $workingDays,
            'present_days' => $presentDays,
        ];
    }

    /**
     * One student's days in one subject - $subjectIds is the subject with
     * its main subject or papers, whose class-wise rows count together.
     *
     * @param  array{is_class_wise: bool, summaries: Collection<int, StudentAttendanceSummary>, working_days: Collection<int, int>, present_days: Collection<string, int>}  $tally
     * @param  list<int>  $subjectIds
     * @return array{working_days: int, present_days: int, is_written_total: bool}
     */
    public function daysFor(array $tally, int $studentId, array $subjectIds): array
    {
        $summary = $tally['summaries']->get($studentId);

        if ($summary) {
            return [
                'working_days' => (int) $summary->working_days,
                'present_days' => min((int) $summary->present_days, (int) $summary->working_days),
                'is_written_total' => true,
            ];
        }

        $keys = $tally['is_class_wise'] ? $subjectIds : [0];

        $workingDays = collect($keys)->sum(fn (int $key): int => $tally['working_days']->get($key, 0));
        $presentDays = collect($keys)->sum(fn (int $key): int => $tally['present_days']->get("{$studentId}-{$key}", 0));

        return [
            'working_days' => $workingDays,
            'present_days' => min($presentDays, $workingDays),
            'is_written_total' => false,
        ];
    }
}
