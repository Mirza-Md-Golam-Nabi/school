<?php

namespace App\Actions;

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Models\AccountTransaction;
use App\Models\SchoolAccount;
use Illuminate\Support\Carbon;

/**
 * Records an account's opening balance as its own ledger entry, so the
 * ledger always adds up to the account's current balance. The balance
 * itself is not touched: it already holds the opening amount.
 *
 * Opening balance entries are not income - income/expense totals skip
 * them (see AccountTransaction::scopeExcludingOpeningBalance()).
 */
class PostSchoolAccountOpeningBalanceAction
{
    public const DESCRIPTION = 'Opening Balance';

    public function handle(SchoolAccount $account, float $amount, ?Carbon $date = null): ?AccountTransaction
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            return null;
        }

        return AccountTransaction::create([
            'account_id' => $account->id,
            'transaction_type' => TransactionType::Income,
            'source_type' => TransactionSource::OpeningBalance,
            'source_id' => $account->id,
            'amount' => $amount,
            'description' => self::DESCRIPTION,
            'transaction_date' => ($date ?? $account->created_at ?? now())->toDateString(),
            'created_by' => auth()->id(),
        ]);
    }
}
