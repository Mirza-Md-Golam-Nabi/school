<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Where a class sits in a two-year board stage (SSC: Class 9-10, HSC:
 * Class 11-12). Students of such a class carry a fixed batch session - the
 * session they entered the stage in - that never changes on promotion. A
 * class with no batch year (Class 1-8) just shows its academic year.
 */
enum BatchYear: string implements HasLabel
{
    case First = 'first';
    case Second = 'second';

    public function getLabel(): string
    {
        return match ($this) {
            self::First => '১ম বছর (যেমন Class 9, Class 11)',
            self::Second => '২য় বছর (যেমন Class 10, Class 12)',
        };
    }

    /**
     * How many years after the batch session this class's academic year is.
     */
    public function offset(): int
    {
        return match ($this) {
            self::First => 0,
            self::Second => 1,
        };
    }
}
