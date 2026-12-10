<?php

namespace App\Actions;

use App\Models\SchoolAccount;
use Illuminate\Validation\ValidationException;

/**
 * Stops a fund transaction or transfer from taking an account's balance
 * below zero. Callers pass what the save would do to each account: the new
 * entry's effect, minus the old entry's effect when editing.
 *
 * Only an account whose balance this save lowers is checked - an account
 * that is already short but gets money in is never blocked.
 */
class EnsureAccountsStayInCreditAction
{
    /**
     * @param  array<int, float>  $balanceChanges  account ID => how much its balance would change
     *
     * @throws ValidationException
     */
    public function handle(array $balanceChanges, string $errorKey = 'data.amount'): void
    {
        $shortAccount = $this->findShortAccount($balanceChanges);

        if (! $shortAccount) {
            return;
        }

        ['account' => $account, 'after' => $after] = $shortAccount;

        throw ValidationException::withMessages([
            $errorKey => "\"{$account->name}\"-এ আছে ৳".number_format((float) $account->current_balance, 2)
                .' - এই এন্ট্রির পর balance মাইনাস (৳'.number_format($after, 2).') হয়ে যাবে।',
        ]);
    }

    /**
     * @param  array<int, float>  $balanceChanges
     * @return array{account: SchoolAccount, after: float}|null
     */
    public function findShortAccount(array $balanceChanges): ?array
    {
        $lowered = array_filter($balanceChanges, fn (float $change): bool => round($change, 2) < 0);

        if ($lowered === []) {
            return null;
        }

        foreach (SchoolAccount::whereKey(array_keys($lowered))->get() as $account) {
            $after = round((float) $account->current_balance + $lowered[$account->id], 2);

            if ($after < 0) {
                return ['account' => $account, 'after' => $after];
            }
        }

        return null;
    }

    /**
     * Add one entry's effect to a change list.
     *
     * @param  array<int, float>  $balanceChanges
     * @return array<int, float>
     */
    public static function addChange(array $balanceChanges, int|string|null $accountId, float $change): array
    {
        if (blank($accountId)) {
            return $balanceChanges;
        }

        $balanceChanges[(int) $accountId] = round(($balanceChanges[(int) $accountId] ?? 0) + $change, 2);

        return $balanceChanges;
    }
}
