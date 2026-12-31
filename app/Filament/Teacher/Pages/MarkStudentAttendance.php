<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Pages\MarkStudentAttendance as AdminMarkStudentAttendance;

class MarkStudentAttendance extends AdminMarkStudentAttendance
{
    protected static function attendancePanelId(): string
    {
        return 'teacher';
    }
}
