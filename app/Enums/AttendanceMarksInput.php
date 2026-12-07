<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a result rule's attendance part gets its marks: worked out from the
 * days present, or written by hand - one number a student gets in every
 * subject, or a number per subject.
 */
enum AttendanceMarksInput: string implements HasLabel
{
    case Calculated = 'calculated';
    case ManualForAll = 'manual_all';
    case ManualPerSubject = 'manual_per_subject';

    public function getLabel(): string
    {
        return match ($this) {
            self::Calculated => __('Worked out from the days present'),
            self::ManualForAll => __('Written by hand - one number for every subject'),
            self::ManualPerSubject => __('Written by hand - each subject separately'),
        };
    }

    public function isManual(): bool
    {
        return $this !== self::Calculated;
    }
}
