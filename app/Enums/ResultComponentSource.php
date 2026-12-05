<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where one part of a result rule takes its marks from: the student's marks
 * in exams of a type (Tutorial, Half Yearly...), or their attendance.
 */
enum ResultComponentSource: string implements HasLabel
{
    case Exam = 'exam';
    case Attendance = 'attendance';

    public function getLabel(): string
    {
        return match ($this) {
            self::Exam => __('Exam marks'),
            self::Attendance => __('Attendance'),
        };
    }
}
