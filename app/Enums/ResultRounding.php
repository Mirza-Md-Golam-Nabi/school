<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * How a result rule rounds a subject's final (weighted) marks - and, where
 * the rule says so, each part's marks before they are added up.
 */
enum ResultRounding: string implements HasLabel
{
    case Decimal = 'decimal';
    case Nearest = 'nearest';
    case Up = 'up';
    case Down = 'down';

    public function getLabel(): string
    {
        return match ($this) {
            self::Decimal => __('Decimal - two decimal places (82.5)'),
            self::Nearest => __('Nearest - nearest whole number (82.5 → 83, 82.4 → 82)'),
            self::Up => __('Up - always up (82.1 → 83)'),
            self::Down => __('Down - always down (82.9 → 82)'),
        };
    }

    public function apply(float $marks): float
    {
        // Rounded to 2 places first, so float noise (82.0000001) never pushes "Up" one higher.
        $marks = round($marks, 2);

        return match ($this) {
            self::Decimal => $marks,
            self::Nearest => round($marks),
            self::Up => ceil($marks),
            self::Down => floor($marks),
        };
    }
}
