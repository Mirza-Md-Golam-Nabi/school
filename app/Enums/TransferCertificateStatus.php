<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum TransferCertificateStatus: string implements HasColor, HasLabel
{
    case Issued = 'issued';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Issued => 'বৈধ',
            self::Cancelled => 'বাতিল',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Issued => 'success',
            self::Cancelled => 'danger',
        };
    }
}
