<?php

namespace App\Actions\Salary;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveApplicationStatus;
use App\Enums\LeaveAttendanceStatus;
use App\Models\Attendance;
use App\Models\LeaveApplication;
use App\Models\LeaveType;
use Illuminate\Database\Eloquent\Model;

/**
 * The absence figures an admin needs before cutting pay for a month — only
 * shown as a hint; nothing is deducted automatically.
 */
class SummarizeSalaryMonthAbsenceAction
{
    /**
     * @return array{absent_days: int, over_limit_leave_days: int}
     */
    public function handle(Model $profile, int $month, int $year): array
    {
        $absentDays = Attendance::query()
            ->where('attendable_type', $profile->getMorphClass())
            ->where('attendable_id', $profile->getKey())
            ->whereNull('class_id')
            ->whereNull('subject_id')
            ->where('status', AttendanceStatus::Absent)
            ->inMonth($year, $month)
            ->count();

        return [
            'absent_days' => $absentDays,
            'over_limit_leave_days' => $this->overLimitLeaveDays($profile, $month, $year),
        ];
    }

    /**
     * Approved leave of each type is used up in date order through the year;
     * the days of this month's applications that fall past the type's yearly
     * limit are the ones beyond the allowance.
     */
    private function overLimitLeaveDays(Model $profile, int $month, int $year): int
    {
        $applications = LeaveApplication::query()
            ->where('applicant_type', $profile->getMorphClass())
            ->where('applicant_id', $profile->getKey())
            ->where('status', LeaveApplicationStatus::Approved)
            ->whereYear('from_date', $year)
            ->withCount(['attendanceLogs as joined_days' => fn ($query) => $query->where('status', LeaveAttendanceStatus::Joined)])
            ->orderBy('from_date')
            ->orderBy('id')
            ->get(['id', 'leave_type_id', 'from_date', 'total_days']);

        $allowedByType = LeaveType::query()
            ->whereKey($applications->pluck('leave_type_id')->unique())
            ->pluck('allowed_days_per_year', 'id');

        $overLimit = 0;

        foreach ($applications->groupBy('leave_type_id') as $leaveTypeId => $typeApplications) {
            $allowed = (int) ($allowedByType[$leaveTypeId] ?? 0);
            $usedBefore = 0;

            foreach ($typeApplications as $application) {
                $days = max(0, $application->total_days - $application->joined_days);
                $beyondLimit = max(0, $usedBefore + $days - max($allowed, $usedBefore));
                $usedBefore += $days;

                if ($application->from_date->month === $month) {
                    $overLimit += $beyondLimit;
                }
            }
        }

        return $overLimit;
    }
}
