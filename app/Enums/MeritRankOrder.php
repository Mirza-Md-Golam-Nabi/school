<?php

namespace App\Enums;

use App\Models\Classes;
use App\Models\SchoolSetting;
use Filament\Support\Contracts\HasLabel;

/**
 * Which measure decides a student's merit position first - the other one
 * breaks ties. Set for the whole school in Institute Settings and overridden
 * per class (Classes → Edit).
 */
enum MeritRankOrder: string implements HasLabel
{
    case GpaFirst = 'gpa_first';
    case TotalMarksFirst = 'total_marks_first';

    /**
     * School setting holding the default order.
     */
    public const SETTING = 'merit_rank_order';

    public function getLabel(): string
    {
        return match ($this) {
            self::GpaFirst => 'GPA আগে, সমান হলে মোট নম্বর',
            self::TotalMarksFirst => 'মোট নম্বর আগে, সমান হলে GPA',
        };
    }

    /**
     * The class's own order, else the school's, else GPA first.
     */
    public static function forClass(?Classes $class): self
    {
        return $class?->merit_rank_order
            ?? self::tryFrom((string) SchoolSetting::get(self::SETTING, ''))
            ?? self::GpaFirst;
    }

    /**
     * Compare two students for ranking: a negative result puts $a above $b.
     *
     * @param  array{gpa: float, total_marks: float}  $a
     * @param  array{gpa: float, total_marks: float}  $b
     */
    public function compare(array $a, array $b): int
    {
        $byGpa = $b['gpa'] <=> $a['gpa'];
        $byTotalMarks = $b['total_marks'] <=> $a['total_marks'];

        return $this === self::GpaFirst
            ? ($byGpa ?: $byTotalMarks)
            : ($byTotalMarks ?: $byGpa);
    }
}
