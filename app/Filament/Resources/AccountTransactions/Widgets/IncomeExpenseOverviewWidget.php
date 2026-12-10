<?php

namespace App\Filament\Resources\AccountTransactions\Widgets;

use App\Enums\LedgerPeriod;
use App\Enums\TransactionType;
use App\Filament\Resources\AccountTransactions\Pages\ListAccountTransactions;
use App\Models\AccountTransaction;
use App\Models\SchoolAccount;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\Widget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Income and expense totals of whatever the ledger table below is showing
 * (period, account, source). Opening balances and transfers are never
 * counted. The period buttons and the two cards set the table's filters,
 * so the totals and the rows always agree.
 */
class IncomeExpenseOverviewWidget extends Widget
{
    use InteractsWithPageTable;

    protected string $view = 'filament.resources.account-transactions.widgets.income-expense-overview';

    protected static ?int $sort = -2;

    protected int|string|array $columnSpan = ['default' => 'full'];

    protected static bool $isLazy = false;

    protected function getTablePage(): string
    {
        return ListAccountTransactions::class;
    }

    public function selectPeriod(string $period): void
    {
        $this->dispatch('ledger-period-selected', period: $period);
    }

    public function selectType(string $type): void
    {
        $this->dispatch('ledger-type-selected', type: $type);
    }

    /**
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        // Once a single type has been picked, the breakdown widget below takes over
        // - this overview (both types side by side) has nothing left to add.
        if (filled($this->tableFilters['transaction_type']['value'] ?? null)) {
            return ['isVisible' => false];
        }

        $totals = AccountTransaction::query()
            ->whereIn('id', self::filteredIds($this->getPageTableQuery()))
            ->incomeOrExpenseOnly()
            ->selectRaw('transaction_type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('transaction_type')
            ->pluck('total', 'transaction_type');

        $periodState = $this->tableFilters['transaction_date'] ?? null;
        $accountId = $this->tableFilters['account_id']['value'] ?? null;

        return [
            'isVisible' => true,
            'periods' => array_filter(LedgerPeriod::cases(), fn (LedgerPeriod $period): bool => $period !== LedgerPeriod::Custom),
            'activePeriod' => LedgerPeriod::fromState($periodState),
            'rangeLabel' => LedgerPeriod::rangeLabel(LedgerPeriod::rangeFromState($periodState)),
            'accountName' => filled($accountId) ? SchoolAccount::whereKey($accountId)->value('name') : null,
            'income' => (float) ($totals[TransactionType::Income->value] ?? 0),
            'expense' => (float) ($totals[TransactionType::Expense->value] ?? 0),
        ];
    }

    /**
     * The filtered table query, reduced to its IDs - so totals can be grouped
     * without the table's own sorting and eager loads getting in the way.
     */
    public static function filteredIds(Builder $tableQuery): Builder
    {
        return $tableQuery->reorder()->select('account_transactions.id');
    }
}
