<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Pages\StudentAttendanceDetail as AdminStudentAttendanceDetail;

class StudentAttendanceDetail extends AdminStudentAttendanceDetail
{
    protected static function attendancePanelId(): string
    {
        return 'teacher';
    }
}
