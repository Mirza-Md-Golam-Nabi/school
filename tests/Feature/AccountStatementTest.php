<?php

use App\Actions\BuildAccountStatementAction;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Enums\UserType;
use App\Filament\Pages\AccountStatement;
use App\Models\AccountTransaction;
use App\Models\SchoolAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->account = SchoolAccount::create(['name' => 'Cash', 'current_balance' => 0]);

    $entry = fn (TransactionType $type, float $amount, string $date, string $description): AccountTransaction => AccountTransaction::create([
        'account_id' => $this->account->id,
        'transaction_type' => $type,
        'source_type' => TransactionSource::Other,
        'amount' => $amount,
        'transaction_date' => $date,
        'description' => $description,
    ]);

    $this->april = $entry(TransactionType::Income, 1000, '2026-04-20', 'April donation');
    $this->first = $entry(TransactionType::Income, 500, '2026-05-02', 'Book sale');
    $this->second = $entry(TransactionType::Expense, 200, '2026-05-03', 'Electricity');
    $this->third = $entry(TransactionType::Income, 100, '2026-05-10', 'Scrap sale');
});

it('shows the opening, totals and closing balance of the chosen period', function () {
    $summary = app(BuildAccountStatementAction::class)->summary($this->account, Carbon::parse('2026-05-01'), Carbon::parse('2026-05-31'));

    expect($summary)->toBe(['opening' => 1000.0, 'received' => 600.0, 'paid' => 200.0, 'closing' => 1400.0]);
});

it('shows the balance after every entry, oldest first', function () {
    Livewire::test(AccountStatement::class)
        ->filterTable('account_id', $this->account->id)
        ->filterTable('transaction_date', ['period' => 'custom', 'from' => '2026-05-01', 'until' => '2026-05-31'])
        ->assertCanSeeTableRecords([$this->first, $this->second, $this->third], inOrder: true)
        ->assertCanNotSeeTableRecords([$this->april])
        ->assertTableColumnStateSet('balance', 1500.0, $this->first)
        ->assertTableColumnStateSet('balance', 1300.0, $this->second)
        ->assertTableColumnStateSet('balance', 1400.0, $this->third);
});

it('carries the balance over from earlier pages', function () {
    $balances = app(BuildAccountStatementAction::class)->pageBalances(
        $this->account,
        Carbon::parse('2026-05-01'),
        Carbon::parse('2026-05-31'),
        [$this->second, $this->third],
    );

    expect($balances)->toBe([$this->second->id => 1300.0, $this->third->id => 1400.0]);
});

it('downloads the statement as Excel and PDF', function () {
    Livewire::test(AccountStatement::class)
        ->filterTable('account_id', $this->account->id)
        ->filterTable('transaction_date', ['period' => 'custom', 'from' => '2026-05-01', 'until' => '2026-05-31'])
        ->callAction('downloadExcel')
        ->assertFileDownloaded('account-statement-cash-2026-05-01-to-2026-05-31.xlsx')
        ->callAction('downloadPdf')
        ->assertFileDownloaded('account-statement-cash-2026-05-01-to-2026-05-31.pdf');
});

it('is closed to anyone who cannot view the ledger', function () {
    $this->actingAs(User::factory()->create(['user_type' => UserType::Staff, 'is_active' => true]));

    $this->get(AccountStatement::getUrl())->assertForbidden();
});
