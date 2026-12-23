<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * What happens on promotion when a roll that is already booked - kept for
 * the passed students, or given to someone else - is given again.
 */
enum BookedRollAction: string implements HasLabel
{
    case Block = 'block';
    case Warn = 'warn';

    public function getLabel(): string
    {
        return match ($this) {
            self::Block => 'আটকাবে',
            self::Warn => 'শুধু সতর্ক করবে',
        };
    }
}
