<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What a result rule's result is out of: the same full marks for every
 * subject (a 30-mark Drawing becomes out of 100), or each subject's own
 * Total Marks in the rule's own exam (Drawing stays out of 30). With the
 * subject's own, attendance steps and hand-written attendance numbers stay
 * written for the rule's full marks and are scaled to each subject.
 */
enum ResultFullMarksMode: string implements HasLabel
{
    case Fixed = 'fixed';
    case SubjectOwn = 'subject';

    public function getLabel(): string
    {
        return match ($this) {
            self::Fixed => __('The same for every subject'),
            self::SubjectOwn => __("Each subject's own full marks"),
        };
    }

    public function usesSubjectFullMarks(): bool
    {
        return $this === self::SubjectOwn;
    }
}
