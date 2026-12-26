<?php

namespace App\Actions;

use App\Enums\StudentIdCardTemplate;
use App\Models\TeacherProfile;
use App\Support\Concerns\BuildsEmployeeIdCards;
use App\Support\TeacherIdCardLayout;

class BuildTeacherIdCardsPdfAction
{
    use BuildsEmployeeIdCards;

    /**
     * Build an ID card PDF for one teacher, for the active ones among
     * $selectedIds, or for every active teacher when neither is given.
     *
     * @param  array<int, int>|null  $selectedIds
     */
    public function handle(?TeacherProfile $teacher = null, ?StudentIdCardTemplate $template = null, ?array $selectedIds = null): string
    {
        $employees = $teacher !== null
            ? collect([$teacher->loadMissing(['user', 'addresses'])])
            : $this->activeEmployees(TeacherProfile::class, $selectedIds);

        abort_if($employees->isEmpty(), 404, $selectedIds === null
            ? 'এখনো কোনো active teacher নেই।'
            : 'বেছে নেওয়া teacher-দের কেউ এখন active নেই।');

        return $this->buildEmployeeCardsPdf($employees, TeacherIdCardLayout::class, $template, 'TEACHER');
    }
}
