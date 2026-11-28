<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * The conduct line printed on a transfer certificate.
 */
enum StudentConduct: string implements HasLabel
{
    case Excellent = 'excellent';
    case Good = 'good';
    case Satisfactory = 'satisfactory';

    public function getLabel(): string
    {
        return match ($this) {
            self::Excellent => 'অত্যন্ত ভালো',
            self::Good => 'ভালো',
            self::Satisfactory => 'সন্তোষজনক',
        };
    }
}
