<?php

namespace App\Actions;

use App\Enums\StudentIdCardTemplate;
use App\Models\StaffProfile;
use App\Support\Concerns\BuildsEmployeeIdCards;
use App\Support\StaffIdCardLayout;

class BuildStaffIdCardsPdfAction
{
    use BuildsEmployeeIdCards;

    /**
     * Build an ID card PDF for one staff member, for the active ones among
     * $selectedIds, or for every active staff member when neither is given.
     *
     * @param  array<int, int>|null  $selectedIds
     */
    public function handle(?StaffProfile $staff = null, ?StudentIdCardTemplate $template = null, ?array $selectedIds = null): string
    {
        $employees = $staff !== null
            ? collect([$staff->loadMissing(['user', 'addresses'])])
            : $this->activeEmployees(StaffProfile::class, $selectedIds);

        abort_if($employees->isEmpty(), 404, $selectedIds === null
            ? 'এখনো কোনো active staff নেই।'
            : 'বেছে নেওয়া staff-দের কেউ এখন active নেই।');

        return $this->buildEmployeeCardsPdf($employees, StaffIdCardLayout::class, $template, 'STAFF');
    }
}
