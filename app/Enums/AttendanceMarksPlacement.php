<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a result rule's attendance part adds its marks: inside every
 * subject as a share of the subject's full marks, or once to the student's
 * grand total only - out of its own maximum marks, never in a subject's
 * marks, grade or GPA.
 */
enum AttendanceMarksPlacement: string implements HasLabel
{
    case EachSubject = 'each_subject';
    case GrandTotal = 'grand_total';

    public function getLabel(): string
    {
        return match ($this) {
            self::EachSubject => __('As a share of every subject'),
            self::GrandTotal => __('Only to the grand total'),
        };
    }

    public function isGrandTotal(): bool
    {
        return $this === self::GrandTotal;
    }
}
