<?php

use App\Enums\LedgerPeriod;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Enums\UserType;
use App\Filament\Resources\AccountTransactions\Pages\ListAccountTransactions;
use App\Filament\Resources\AccountTransactions\Widgets\IncomeExpenseOverviewWidget;
use App\Filament\Resources\AccountTransactions\Widgets\TransactionTypeBreakdownWidget;
use App\Models\AccountTransaction;
use App\Models\FundTransaction;
use App\Models\SchoolAccount;
use App\Models\TransactionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

function createOverviewTestTransaction(SchoolAccount $account, TransactionType $type, float $amount, string $date, TransactionSource $source = TransactionSource::Other): AccountTransaction
{
    return AccountTransaction::create([
        'account_id' => $account->id,
        'transaction_type' => $type,
        'source_type' => $source,
        'amount' => $amount,
        'transaction_date' => $date,
        'description' => 'Test transaction',
    ]);
}

function createOverviewFundTransaction(SchoolAccount $account, string $categoryName, TransactionType $type, float $amount, string $date): FundTransaction
{
    $category = TransactionCategory::firstOrCreate(['name' => $categoryName], ['type' => $type, 'is_active' => true]);

    return FundTransaction::create([
        'transaction_category_id' => $category->id,
        'school_account_id' => $account->id,
        'type' => $type,
        'title' => "{$categoryName} entry",
        'amount' => $amount,
        'transaction_date' => $date,
    ]);
}

/**
 * @return array<string, array<string, mixed>>
 */
function overviewMayFilters(array $extra = []): array
{
    return [
        'transaction_date' => ['period' => 'custom', 'from' => '2026-05-01', 'until' => '2026-05-31'],
        ...$extra,
    ];
}

it('shows this month\'s income and expense totals by default', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    createOverviewTestTransaction($account, TransactionType::Income, 1000, today()->toDateString());
    createOverviewTestTransaction($account, TransactionType::Expense, 400, today()->toDateString());
    createOverviewTestTransaction($account, TransactionType::Income, 5000, today()->subMonthNoOverflow()->startOfMonth()->subDay()->toDateString());

    Livewire::test(IncomeExpenseOverviewWidget::class)
        ->assertViewHas('activePeriod', LedgerPeriod::ThisMonth)
        ->assertViewHas('income', 1000.0)
        ->assertViewHas('expense', 400.0);
});

it('follows the period chosen in the ledger filters', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    createOverviewTestTransaction($account, TransactionType::Income, 2000, '2026-05-10');
    createOverviewTestTransaction($account, TransactionType::Expense, 750, '2026-05-20');
    createOverviewTestTransaction($account, TransactionType::Income, 9999, '2026-06-01');

    Livewire::test(IncomeExpenseOverviewWidget::class, ['tableFilters' => overviewMayFilters()])
        ->assertViewHas('income', 2000.0)
        ->assertViewHas('expense', 750.0)
        ->assertViewHas('rangeLabel', '1 May 2026 - 31 May 2026');
});

it('counts only the chosen account', function () {
    $main = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $exam = SchoolAccount::create(['name' => 'Exam Fund', 'current_balance' => 0]);

    createOverviewTestTransaction($main, TransactionType::Income, 2000, '2026-05-10');
    createOverviewTestTransaction($exam, TransactionType::Income, 300, '2026-05-10');

    Livewire::test(IncomeExpenseOverviewWidget::class, ['tableFilters' => overviewMayFilters(['account_id' => ['value' => $exam->id]])])
        ->assertViewHas('income', 300.0)
        ->assertViewHas('accountName', 'Exam Fund');
});

it('never counts opening balances or transfers as income or expense', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    createOverviewTestTransaction($account, TransactionType::Income, 2000, '2026-05-10');
    createOverviewTestTransaction($account, TransactionType::Income, 50000, '2026-05-10', TransactionSource::OpeningBalance);
    createOverviewTestTransaction($account, TransactionType::Expense, 700, '2026-05-10', TransactionSource::Transfer);

    Livewire::test(IncomeExpenseOverviewWidget::class, ['tableFilters' => overviewMayFilters()])
        ->assertViewHas('income', 2000.0)
        ->assertViewHas('expense', 0.0);
});

it('sends the period buttons and the income/expense cards to the ledger filters', function () {
    Livewire::test(IncomeExpenseOverviewWidget::class)
        ->call('selectPeriod', 'last_month')
        ->assertDispatched('ledger-period-selected', period: 'last_month')
        ->call('selectType', 'income')
        ->assertDispatched('ledger-type-selected', type: 'income');

    Livewire::test(ListAccountTransactions::class)
        ->dispatch('ledger-period-selected', period: 'last_month')
        ->assertSet('tableFilters.transaction_date.period', 'last_month')
        ->dispatch('ledger-type-selected', type: 'expense')
        ->assertSet('tableFilters.transaction_type.value', 'expense');
});

it('hides the overview widget once a single type is selected', function () {
    Livewire::test(IncomeExpenseOverviewWidget::class, ['tableFilters' => overviewMayFilters(['transaction_type' => ['value' => 'income']])])
        ->assertViewHas('isVisible', false);
});

it('shows only the selected type\'s records in the table, without opening balances', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    $income = createOverviewTestTransaction($account, TransactionType::Income, 2000, '2026-05-10');
    $expense = createOverviewTestTransaction($account, TransactionType::Expense, 750, '2026-05-10');
    $opening = createOverviewTestTransaction($account, TransactionType::Income, 50000, '2026-05-10', TransactionSource::OpeningBalance);

    Livewire::test(ListAccountTransactions::class)
        ->filterTable('transaction_date', ['period' => 'custom', 'from' => '2026-05-01', 'until' => '2026-05-31'])
        ->filterTable('transaction_type', 'income')
        ->assertCanSeeTableRecords([$income])
        ->assertCanNotSeeTableRecords([$expense, $opening]);
});

it('filters the ledger table by period, starting on this month', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    $thisMonth = createOverviewTestTransaction($account, TransactionType::Income, 2000, today()->toDateString());
    $may = createOverviewTestTransaction($account, TransactionType::Income, 9999, '2026-05-10');

    Livewire::test(ListAccountTransactions::class)
        ->assertCanSeeTableRecords([$thisMonth])
        ->assertCanNotSeeTableRecords([$may])
        ->filterTable('transaction_date', ['period' => 'custom', 'from' => '2026-05-01', 'until' => '2026-05-31'])
        ->assertCanSeeTableRecords([$may])
        ->assertCanNotSeeTableRecords([$thisMonth])
        ->filterTable('transaction_date', ['period' => 'all'])
        ->assertCanSeeTableRecords([$thisMonth, $may]);
});

it('hides the breakdown widget when no type is selected', function () {
    Livewire::test(TransactionTypeBreakdownWidget::class)
        ->assertViewHas('isVisible', false);
});

it('breaks income down into Fee Payment and each fund transaction category', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    createOverviewTestTransaction($account, TransactionType::Income, 3000, '2026-05-10', TransactionSource::FeePayment);
    createOverviewFundTransaction($account, 'Donation', TransactionType::Income, 500, '2026-05-11');
    createOverviewFundTransaction($account, 'Book Sale', TransactionType::Income, 200, '2026-05-12');
    createOverviewTestTransaction($account, TransactionType::Income, 50, '2026-05-12');

    Livewire::test(TransactionTypeBreakdownWidget::class, ['tableFilters' => overviewMayFilters(['transaction_type' => ['value' => 'income']])])
        ->assertViewHas('isVisible', true)
        ->assertViewHas('breakdown', fn (array $breakdown): bool => collect($breakdown)->pluck('amount', 'label')->all() === [
            'Fee Payment' => 3000.0,
            'Donation' => 500.0,
            'Book Sale' => 200.0,
            'Others' => 50.0,
        ])
        ->assertViewHas('breakdown', fn (array $breakdown): bool => str_contains((string) $breakdown[1]['url'], 'transaction_category_id'));
});

it('breaks expense down into Salary and each fund transaction category', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 100000]);

    createOverviewTestTransaction($account, TransactionType::Expense, 4000, '2026-05-10', TransactionSource::Salary);
    createOverviewFundTransaction($account, 'Electricity', TransactionType::Expense, 300, '2026-05-11');

    Livewire::test(TransactionTypeBreakdownWidget::class, ['tableFilters' => overviewMayFilters(['transaction_type' => ['value' => 'expense']])])
        ->assertViewHas('isVisible', true)
        ->assertViewHas('breakdown', fn (array $breakdown): bool => collect($breakdown)->pluck('amount', 'label')->all() === [
            'Salary' => 4000.0,
            'Electricity' => 300.0,
        ]);
});
