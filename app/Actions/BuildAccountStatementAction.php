<?php

namespace App\Actions;

use App\Enums\TransactionType;
use App\Models\AccountTransaction;
use App\Models\SchoolAccount;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * An account's statement (cash book) for a period: the balance it started
 * with, every entry in date order with the balance after it, and the
 * balance it ended with. Opening balance entries and transfers are part of
 * it - this is the account's own money, not the school's income/expense.
 */
class BuildAccountStatementAction
{
    /**
     * @return array{opening: float, received: float, paid: float, closing: float}
     */
    public function summary(SchoolAccount $account, ?Carbon $from, ?Carbon $until): array
    {
        $opening = $this->openingBalance($account, $from);

        $totals = $this->entriesQuery($account, $from, $until)
            ->selectRaw('transaction_type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('transaction_type')
            ->pluck('total', 'transaction_type');

        $received = round((float) ($totals[TransactionType::Income->value] ?? 0), 2);
        $paid = round((float) ($totals[TransactionType::Expense->value] ?? 0), 2);

        return [
            'opening' => $opening,
            'received' => $received,
            'paid' => $paid,
            'closing' => round($opening + $received - $paid, 2),
        ];
    }

    /**
     * Every entry of the period with its running balance - for the PDF and
     * Excel downloads.
     *
     * @return Collection<int, array{entry: AccountTransaction, party: ?string, received: float, paid: float, balance: float}>
     */
    public function rows(SchoolAccount $account, ?Carbon $from, ?Carbon $until): Collection
    {
        $entries = $this->entriesQuery($account, $from, $until)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        return $this->withRunningBalance($entries, $this->openingBalance($account, $from));
    }

    /**
     * Running balances for one page of entries (already in date order): the
     * balance before the page is the opening balance plus every entry of
     * the period that comes before the page's first entry.
     *
     * @param  iterable<int, AccountTransaction>  $pageEntries
     * @return array<int, float> entry ID => balance after it
     */
    public function pageBalances(SchoolAccount $account, ?Carbon $from, ?Carbon $until, iterable $pageEntries): array
    {
        $pageEntries = collect($pageEntries)->values();
        $first = $pageEntries->first();

        if (! $first) {
            return [];
        }

        $before = $this->entriesQuery($account, $from, $until)
            ->where(fn (Builder $query) => $query
                ->where('transaction_date', '<', $first->transaction_date->toDateString())
                ->orWhere(fn (Builder $query) => $query
                    ->where('transaction_date', $first->transaction_date->toDateString())
                    ->where('id', '<', $first->id)))
            ->selectRaw('transaction_type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('transaction_type')
            ->pluck('total', 'transaction_type');

        $start = $this->openingBalance($account, $from)
            + (float) ($before[TransactionType::Income->value] ?? 0)
            - (float) ($before[TransactionType::Expense->value] ?? 0);

        return $this->withRunningBalance($pageEntries, round($start, 2), withParties: false)
            ->mapWithKeys(fn (array $row): array => [$row['entry']->id => $row['balance']])
            ->all();
    }

    /**
     * The account's entries in the period, oldest first.
     */
    public function entriesQuery(SchoolAccount $account, ?Carbon $from, ?Carbon $until): Builder
    {
        return AccountTransaction::query()
            ->where('account_id', $account->id)
            ->when($from, fn (Builder $query, Carbon $date) => $query->where('transaction_date', '>=', $date->toDateString()))
            ->when($until, fn (Builder $query, Carbon $date) => $query->where('transaction_date', '<', $date->copy()->addDay()->toDateString()));
    }

    /**
     * What the account held before the period started.
     */
    public function openingBalance(SchoolAccount $account, ?Carbon $from): float
    {
        if (! $from) {
            return 0.0;
        }

        $totals = AccountTransaction::query()
            ->where('account_id', $account->id)
            ->where('transaction_date', '<', $from->toDateString())
            ->selectRaw('transaction_type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('transaction_type')
            ->pluck('total', 'transaction_type');

        return round((float) ($totals[TransactionType::Income->value] ?? 0) - (float) ($totals[TransactionType::Expense->value] ?? 0), 2);
    }

    /**
     * @param  Collection<int, AccountTransaction>  $entries
     * @return Collection<int, array{entry: AccountTransaction, party: ?string, received: float, paid: float, balance: float}>
     */
    private function withRunningBalance(Collection $entries, float $balance, bool $withParties = true): Collection
    {
        $parties = $withParties ? AccountTransaction::resolvePartyLabels($entries) : [];

        return $entries->map(function (AccountTransaction $entry) use (&$balance, $parties): array {
            $received = $entry->transaction_type === TransactionType::Income ? (float) $entry->amount : 0.0;
            $paid = $entry->transaction_type === TransactionType::Expense ? (float) $entry->amount : 0.0;
            $balance = round($balance + $received - $paid, 2);

            return [
                'entry' => $entry,
                'party' => $parties[$entry->id] ?? null,
                'received' => $received,
                'paid' => $paid,
                'balance' => $balance,
            ];
        });
    }
}
