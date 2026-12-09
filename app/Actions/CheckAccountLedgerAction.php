<?php

namespace App\Actions;

use App\Enums\TransactionSource;
use App\Models\AccountTransaction;
use App\Models\FundTransaction;
use App\Models\SchoolAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Finds the places where the account ledger and the records behind it have
 * drifted apart, and fixes the ones that can be fixed safely:
 *
 * - an account whose balance is not what its ledger adds up to - usually an
 *   account opened before opening balances went into the ledger. A positive
 *   gap on an account with no opening balance entry is posted as that entry;
 *   anything else is only listed, for someone to look at by hand.
 * - a fund transaction whose ledger entry still shows an old title.
 * - a fund transaction whose type no longer matches its category's type
 *   (the category's type was changed after it was used) - listed only.
 */
class CheckAccountLedgerAction
{
    public function __construct(private PostSchoolAccountOpeningBalanceAction $postOpeningBalance) {}

    /**
     * @return Collection<int, array{account: SchoolAccount, balance: float, ledger: float, difference: float, fixable: bool}>
     */
    public function findBalanceMismatches(): Collection
    {
        return SchoolAccount::query()
            ->orderBy('id')
            ->get()
            ->map(function (SchoolAccount $account): array {
                $balance = round((float) $account->current_balance, 2);
                $ledger = $account->ledgerBalance();
                $difference = round($balance - $ledger, 2);

                return [
                    'account' => $account,
                    'balance' => $balance,
                    'ledger' => $ledger,
                    'difference' => $difference,
                    'fixable' => $difference > 0
                        && ! $account->transactions()->where('source_type', TransactionSource::OpeningBalance)->exists(),
                ];
            })
            ->filter(fn (array $row): bool => abs($row['difference']) >= 0.01)
            ->values();
    }

    /**
     * @return Collection<int, array{entry: AccountTransaction, fundTransaction: FundTransaction}>
     */
    public function findStaleFundDescriptions(): Collection
    {
        $entries = AccountTransaction::query()
            ->where('source_type', TransactionSource::Other)
            ->orderBy('id')
            ->get();

        $fundTransactions = FundTransaction::query()
            ->whereIn('id', $entries->pluck('source_id')->filter()->unique())
            ->get(['id', 'title'])
            ->keyBy('id');

        return $entries
            ->map(fn (AccountTransaction $entry): array => [
                'entry' => $entry,
                'fundTransaction' => $fundTransactions->get($entry->source_id),
            ])
            ->filter(fn (array $row): bool => $row['fundTransaction'] !== null
                && $row['entry']->description !== $row['fundTransaction']->title)
            ->values();
    }

    /**
     * @return Collection<int, FundTransaction>
     */
    public function findTypeMismatches(): Collection
    {
        return FundTransaction::query()
            ->with(['category:id,name,type', 'schoolAccount:id,name'])
            ->orderBy('id')
            ->get()
            ->filter(fn (FundTransaction $fundTransaction): bool => $fundTransaction->category !== null
                && $fundTransaction->type !== $fundTransaction->category->type)
            ->values();
    }

    /**
     * Fix everything that can be fixed safely, all or nothing. The account
     * balances themselves are never changed - only ledger entries are added
     * or their descriptions corrected.
     *
     * @param  Collection<int, array{account: SchoolAccount, balance: float, ledger: float, difference: float, fixable: bool}>  $balanceMismatches
     * @param  Collection<int, array{entry: AccountTransaction, fundTransaction: FundTransaction}>  $staleDescriptions
     */
    public function fix(Collection $balanceMismatches, Collection $staleDescriptions): void
    {
        DB::transaction(function () use ($balanceMismatches, $staleDescriptions): void {
            foreach ($staleDescriptions as ['entry' => $entry, 'fundTransaction' => $fundTransaction]) {
                $entry->update(['description' => $fundTransaction->title]);
            }

            foreach ($balanceMismatches->where('fixable', true) as ['account' => $account, 'difference' => $difference]) {
                $this->postOpeningBalance->handle($account, $difference);
            }
        });
    }
}
