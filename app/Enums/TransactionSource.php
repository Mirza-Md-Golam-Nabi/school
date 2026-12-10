<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TransactionSource: string implements HasLabel
{
    case FeePayment = 'fee_payment';
    case Salary = 'salary';
    case Other = 'other';
    case OpeningBalance = 'opening_balance';
    case Transfer = 'transfer';

    /**
     * Money moved inside the school (an account's opening balance, or a
     * transfer between two accounts) - never counted as income or expense.
     */
    public function isInternalMovement(): bool
    {
        return in_array($this, [self::OpeningBalance, self::Transfer], true);
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::FeePayment => 'Fee Payment',
            self::Salary => 'Salary',
            self::Other => 'Other',
            self::OpeningBalance => 'Opening Balance',
            self::Transfer => 'Transfer',
        };
    }
}
