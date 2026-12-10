<?php

namespace App\Actions;

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\SchoolAccount;
use Illuminate\Support\Facades\DB;

/**
 * Keeps a transfer's two ledger entries - an expense on the account the
 * money left, an income on the account it reached - and both balances in
 * step with the transfer.
 */
class SyncAccountTransferAccountTransactionAction
{
    /**
     * Undo the transfer's current entries, then post them again from what the
     * transfer says now.
     */
    public function sync(AccountTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer): void {
            $this->reverse($transfer);

            $transfer->loadMissing(['fromAccount', 'toAccount']);
            $note = filled($transfer->note) ? " - {$transfer->note}" : '';

            AccountTransaction::create([
                'account_id' => $transfer->from_account_id,
                'transaction_type' => TransactionType::Expense,
                'source_type' => TransactionSource::Transfer,
                'source_id' => $transfer->id,
                'amount' => $transfer->amount,
                'description' => "Transfer to {$transfer->toAccount?->name}{$note}",
                'transaction_date' => $transfer->transfer_date,
                'created_by' => $transfer->created_by,
            ]);

            AccountTransaction::create([
                'account_id' => $transfer->to_account_id,
                'transaction_type' => TransactionType::Income,
                'source_type' => TransactionSource::Transfer,
                'source_id' => $transfer->id,
                'amount' => $transfer->amount,
                'description' => "Transfer from {$transfer->fromAccount?->name}{$note}",
                'transaction_date' => $transfer->transfer_date,
                'created_by' => $transfer->created_by,
            ]);

            SchoolAccount::whereKey($transfer->from_account_id)->decrement('current_balance', $transfer->amount);
            SchoolAccount::whereKey($transfer->to_account_id)->increment('current_balance', $transfer->amount);
        });
    }

    /**
     * Remove the transfer's ledger entries and undo their effect on both balances.
     */
    public function reverse(AccountTransfer $transfer): void
    {
        AccountTransaction::query()
            ->where('source_type', TransactionSource::Transfer)
            ->where('source_id', $transfer->id)
            ->get()
            ->each(function (AccountTransaction $entry): void {
                if ($entry->transaction_type === TransactionType::Income) {
                    SchoolAccount::whereKey($entry->account_id)->decrement('current_balance', $entry->amount);
                } else {
                    SchoolAccount::whereKey($entry->account_id)->increment('current_balance', $entry->amount);
                }

                $entry->delete();
            });
    }
}
