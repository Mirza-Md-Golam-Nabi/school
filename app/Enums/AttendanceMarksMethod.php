<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How a result rule turns a student's attendance into marks: in proportion
 * to the share of days present (85% of 10 marks = 8.5), or by a table of
 * steps the admin writes (90%+ = 10, 80%+ = 8...).
 */
enum AttendanceMarksMethod: string implements HasLabel
{
    case Proportional = 'proportional';
    case Slab = 'slab';

    public function getLabel(): string
    {
        return match ($this) {
            self::Proportional => __('Proportional - 85% present gets 85% of the marks'),
            self::Slab => __('Steps - marks from a table you write (e.g. 90%+ = 10)'),
        };
    }

    /**
     * The marks out of $fullMarks for $presentPercent attendance. A step
     * table gives the marks of the highest step reached, 0 below every step.
     *
     * @param  list<array{min_percent: mixed, marks: mixed}>  $slabs
     */
    public function marksFor(float $presentPercent, float $fullMarks, array $slabs = []): float
    {
        return match ($this) {
            self::Proportional => min($presentPercent, 100.0) / 100 * $fullMarks,
            self::Slab => min((float) (collect($slabs)
                ->filter(fn (array $slab): bool => round($presentPercent, 2) >= (float) $slab['min_percent'])
                ->max(fn (array $slab): float => (float) $slab['marks']) ?? 0.0), $fullMarks),
        };
    }
}
