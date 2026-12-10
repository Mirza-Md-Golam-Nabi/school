<?php

namespace App\Filament\Resources\AccountTransactions\Widgets;

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Filament\Resources\AccountTransactions\Pages\ListAccountTransactions;
use App\Filament\Resources\FundTransactions\FundTransactionResource;
use App\Models\AccountTransaction;
use App\Models\FundTransaction;
use Filament\Widgets\Concerns\InteractsWithPageTable;
use Filament\Widgets\Widget;

/**
 * Once Income or Expense is picked, splits that total by where the money
 * came from or went: Fee Payment (income) or Salary (expense), then every
 * fund transaction category on its own card, each linking to the matching
 * Fund Transactions.
 */
class TransactionTypeBreakdownWidget extends Widget
{
    use InteractsWithPageTable;

    protected string $view = 'filament.resources.account-transactions.widgets.transaction-type-breakdown';

    protected static ?int $sort = -1;

    protected int|string|array $columnSpan = ['default' => 'full'];

    protected static bool $isLazy = false;

    protected function getTablePage(): string
    {
        return ListAccountTransactions::class;
    }

    public function showAllTypes(): void
    {
        $this->dispatch('ledger-type-selected', type: null);
    }

    /**
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        $transactionType = TransactionType::tryFrom((string) ($this->tableFilters['transaction_type']['value'] ?? ''));

        if (! $transactionType) {
            return ['isVisible' => false];
        }

        $filteredIds = IncomeExpenseOverviewWidget::filteredIds($this->getPageTableQuery());

        $totals = AccountTransaction::query()
            ->whereIn('id', $filteredIds)
            ->selectRaw('source_type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('source_type')
            ->pluck('total', 'source_type');

        $fixedSource = $transactionType === TransactionType::Income ? TransactionSource::FeePayment : TransactionSource::Salary;

        $categories = FundTransaction::query()
            ->join('account_transactions', 'account_transactions.source_id', '=', 'fund_transactions.id')
            ->join('transaction_categories', 'transaction_categories.id', '=', 'fund_transactions.transaction_category_id')
            ->where('account_transactions.source_type', TransactionSource::Other)
            ->whereIn('account_transactions.id', $filteredIds)
            ->groupBy('transaction_categories.id', 'transaction_categories.name')
            ->selectRaw('transaction_categories.id as category_id, transaction_categories.name as category_name, SUM(account_transactions.amount) as total')
            ->orderByDesc('total')
            ->toBase()
            ->get();

        $breakdown = [
            ['label' => $fixedSource->getLabel(), 'amount' => (float) ($totals[$fixedSource->value] ?? 0), 'url' => null],
            ...$categories->map(fn (object $row): array => [
                'label' => $row->category_name,
                'amount' => (float) $row->total,
                'url' => $this->fundTransactionsUrl((int) $row->category_id),
            ])->all(),
        ];

        // Ledger entries whose fund transaction no longer exists.
        $uncategorised = round((float) ($totals[TransactionSource::Other->value] ?? 0) - (float) $categories->sum('total'), 2);

        if ($uncategorised > 0) {
            $breakdown[] = ['label' => 'Others', 'amount' => $uncategorised, 'url' => null];
        }

        return [
            'isVisible' => true,
            'transactionType' => $transactionType,
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Fund Transactions of one category, in the same period and account.
     */
    private function fundTransactionsUrl(int $categoryId): string
    {
        return FundTransactionResource::getUrl('index', [
            'filters' => array_filter([
                'transaction_date' => $this->tableFilters['transaction_date'] ?? null,
                'transaction_category_id' => ['value' => $categoryId],
                'school_account_id' => filled($this->tableFilters['account_id']['value'] ?? null)
                    ? ['value' => $this->tableFilters['account_id']['value']]
                    : null,
            ]),
        ]);
    }
}
