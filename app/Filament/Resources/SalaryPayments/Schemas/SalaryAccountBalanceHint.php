<?php

namespace App\Filament\Resources\SalaryPayments\Schemas;

use App\Models\SchoolAccount;
use Illuminate\Support\HtmlString;

/**
 * Helper text under a salary payment's Account field: how much the account
 * holds, and a warning when the payment would take it below zero. Salary is
 * only warned about, never blocked - staff must be paid even when an
 * account is short.
 */
class SalaryAccountBalanceHint
{
    /**
     * @param  float  $returning  what this account gets back from the payment being edited
     */
    public static function text(int|string|null $accountId, float $amount, float $returning = 0): ?HtmlString
    {
        $account = filled($accountId) ? SchoolAccount::find($accountId) : null;

        if (! $account) {
            return null;
        }

        $available = round((float) $account->current_balance + $returning, 2);
        $after = round($available - $amount, 2);

        if ($after >= 0) {
            return new HtmlString(e('এই account-এ আছে ৳'.number_format($available, 2)));
        }

        return new HtmlString(
            '<span class="font-medium text-danger-600 dark:text-danger-400">'
            .e('সতর্কতা: এই account-এ আছে ৳'.number_format($available, 2).' - বেতন দিলে balance মাইনাস (৳'.number_format($after, 2).') হবে।')
            .'</span>'
        );
    }
}
