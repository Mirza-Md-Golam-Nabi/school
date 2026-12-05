<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Why a one-off amount was cut from one month's salary invoice. Recurring
 * cuts (provident fund, tax, loan instalments) are salary-structure
 * Deduction components instead.
 */
enum SalaryDeductionReason: string implements HasColor, HasLabel
{
    case AdvanceRecovery = 'advance_recovery';
    case UnpaidLeave = 'unpaid_leave';
    case UnauthorizedAbsence = 'unauthorized_absence';
    case Fine = 'fine';
    case Damage = 'damage';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::AdvanceRecovery => 'অগ্রিম বেতন ফেরত',
            self::UnpaidLeave => 'বিনা বেতনে ছুটি',
            self::UnauthorizedAbsence => 'অননুমোদিত অনুপস্থিতি',
            self::Fine => 'জরিমানা',
            self::Damage => 'ক্ষতিপূরণ',
            self::Other => 'অন্যান্য',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::AdvanceRecovery => 'info',
            self::UnpaidLeave, self::UnauthorizedAbsence => 'warning',
            self::Fine, self::Damage => 'danger',
            self::Other => 'gray',
        };
    }
}
