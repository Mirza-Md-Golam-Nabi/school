<?php

namespace App\Filament\Resources\AccountTransactions\Pages;

use App\Enums\LedgerPeriod;
use App\Filament\Resources\AccountTransactions\AccountTransactionResource;
use App\Filament\Resources\AccountTransactions\Widgets\IncomeExpenseOverviewWidget;
use App\Filament\Resources\AccountTransactions\Widgets\TransactionTypeBreakdownWidget;
use Filament\Pages\Concerns\ExposesTableToWidgets;
use Filament\Resources\Pages\ListRecords;
use Livewire\Attributes\On;

/**
 * The table's filters (period, account, type, source) are the one source of
 * truth for the whole page: the header widgets read the same filtered query
 * (ExposesTableToWidgets), so the totals always match the rows below.
 */
class ListAccountTransactions extends ListRecords
{
    use ExposesTableToWidgets;

    protected static string $resource = AccountTransactionResource::class;

    /**
     * The overview widget's quick period buttons (Today, This Month...).
     */
    #[On('ledger-period-selected')]
    public function selectLedgerPeriod(string $period): void
    {
        $this->setLedgerFilter('transaction_date', [
            'period' => LedgerPeriod::tryFrom($period)?->value ?? LedgerPeriod::ThisMonth->value,
            'from' => null,
            'until' => null,
        ]);
    }

    /**
     * The overview's Income / Expense cards and the breakdown's "All
     * Transactions" link.
     */
    #[On('ledger-type-selected')]
    public function selectLedgerType(?string $type = null): void
    {
        $this->setLedgerFilter('transaction_type', ['value' => $type]);
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function setLedgerFilter(string $name, array $state): void
    {
        $filters = $this->tableFilters ?? [];
        $filters[$name] = $state;

        $this->tableFilters = $filters;
        $this->tableDeferredFilters = $filters;

        $this->handleTableFilterUpdates();
    }

    protected function getHeaderWidgets(): array
    {
        return [
            IncomeExpenseOverviewWidget::class,
            TransactionTypeBreakdownWidget::class,
        ];
    }
}
