<?php

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Enums\UserType;
use App\Filament\Resources\AccountTransactions\Widgets\IncomeExpenseOverviewWidget;
use App\Filament\Resources\FundTransactions\Pages\CreateFundTransaction;
use App\Filament\Resources\FundTransactions\Pages\EditFundTransaction;
use App\Filament\Resources\SchoolAccounts\Pages\EditSchoolAccount;
use App\Filament\Resources\SchoolAccounts\Pages\ListSchoolAccounts;
use App\Filament\Resources\TransactionCategories\Pages\EditTransactionCategory;
use App\Filament\Resources\TransactionCategories\Pages\ListTransactionCategories;
use App\Models\AccountTransaction;
use App\Models\FundTransaction;
use App\Models\SchoolAccount;
use App\Models\TransactionCategory;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Livewire\livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));
});

function ledgerTestCategory(TransactionType $type, string $name = 'Donation'): TransactionCategory
{
    return TransactionCategory::create(['name' => $name, 'type' => $type, 'is_active' => true]);
}

function ledgerTestFundTransaction(SchoolAccount $account, TransactionCategory $category, float $amount, string $title = 'Test transaction'): FundTransaction
{
    return FundTransaction::create([
        'transaction_category_id' => $category->id,
        'school_account_id' => $account->id,
        'type' => $category->type,
        'title' => $title,
        'amount' => $amount,
        'transaction_date' => now()->toDateString(),
    ]);
}

it('keeps an old transaction\'s type when it is edited after its category type was changed', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $category = ledgerTestCategory(TransactionType::Income);
    $fundTransaction = ledgerTestFundTransaction($account, $category, 5000);

    $category->update(['type' => TransactionType::Expense]);

    Livewire::test(EditFundTransaction::class, ['record' => $fundTransaction->id])
        ->fillForm(['description' => 'Receipt checked'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fundTransaction->fresh()->type)->toBe(TransactionType::Income)
        ->and((float) $account->fresh()->current_balance)->toBe(5000.0);
});

it('takes the new category\'s type when a transaction is moved to another category', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 20000]);
    $income = ledgerTestCategory(TransactionType::Income);
    $expense = ledgerTestCategory(TransactionType::Expense, 'Maintenance');
    $fundTransaction = ledgerTestFundTransaction($account, $income, 5000);

    Livewire::test(EditFundTransaction::class, ['record' => $fundTransaction->id])
        ->fillForm(['transaction_category_id' => $expense->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($fundTransaction->fresh()->type)->toBe(TransactionType::Expense)
        ->and((float) $account->fresh()->current_balance)->toBe(15000.0);
});

it('refuses an expense that would take the account below zero', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 1000]);
    $expense = ledgerTestCategory(TransactionType::Expense, 'Maintenance');

    Livewire::test(CreateFundTransaction::class)
        ->fillForm([
            'transaction_category_id' => $expense->id,
            'school_account_id' => $account->id,
            'title' => 'Roof repair',
            'amount' => 1500,
            'transaction_date' => now()->toDateString(),
        ])
        ->call('create')
        ->assertHasErrors(['data.amount']);

    expect(FundTransaction::count())->toBe(0)
        ->and((float) $account->fresh()->current_balance)->toBe(1000.0);

    Livewire::test(CreateFundTransaction::class)
        ->fillForm([
            'transaction_category_id' => $expense->id,
            'school_account_id' => $account->id,
            'title' => 'Roof repair',
            'amount' => 1000,
            'transaction_date' => now()->toDateString(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect((float) $account->fresh()->current_balance)->toBe(0.0);
});

it('refuses an edit that raises an expense beyond what the account holds', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 1000]);
    $fundTransaction = ledgerTestFundTransaction($account, ledgerTestCategory(TransactionType::Expense, 'Maintenance'), 800);

    Livewire::test(EditFundTransaction::class, ['record' => $fundTransaction->id])
        ->fillForm(['amount' => 1000])
        ->call('save')
        ->assertHasNoFormErrors();

    Livewire::test(EditFundTransaction::class, ['record' => $fundTransaction->id])
        ->fillForm(['amount' => 1001])
        ->call('save')
        ->assertHasErrors(['data.amount']);

    expect((float) $account->fresh()->current_balance)->toBe(0.0);
});

it('locks the type of a category that already has transactions', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $used = ledgerTestCategory(TransactionType::Income);
    $unused = ledgerTestCategory(TransactionType::Income, 'Grant');
    ledgerTestFundTransaction($account, $used, 5000);

    Livewire::test(EditTransactionCategory::class, ['record' => $used->id])
        ->assertFormFieldDisabled('type');

    Livewire::test(EditTransactionCategory::class, ['record' => $unused->id])
        ->assertFormFieldEnabled('type');
});

it('does not let a category with transactions be deleted, one by one or in bulk', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $used = ledgerTestCategory(TransactionType::Income);
    $unused = ledgerTestCategory(TransactionType::Income, 'Grant');
    ledgerTestFundTransaction($account, $used, 5000);

    Livewire::test(EditTransactionCategory::class, ['record' => $used->id])
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(EditTransactionCategory::class, ['record' => $unused->id])
        ->assertActionVisible(DeleteAction::class);

    Livewire::test(ListTransactionCategories::class)
        ->selectTableRecords([$used->id, $unused->id])
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
        ->assertNotified();

    expect(TransactionCategory::find($used->id))->not->toBeNull()
        ->and(TransactionCategory::find($unused->id))->toBeNull();
});

it('posts the opening balance as a ledger entry without changing the balance', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 25000]);

    $entry = AccountTransaction::where('account_id', $account->id)->sole();

    expect($entry->source_type)->toBe(TransactionSource::OpeningBalance)
        ->and($entry->transaction_type)->toBe(TransactionType::Income)
        ->and((float) $entry->amount)->toBe(25000.0)
        ->and((float) $account->fresh()->current_balance)->toBe(25000.0)
        ->and($account->ledgerBalance())->toBe(25000.0);
});

it('posts no opening balance entry for an account opened with zero', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);

    expect($account->transactions()->exists())->toBeFalse();
});

it('keeps the opening balance out of the income total', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 25000]);
    ledgerTestFundTransaction($account, ledgerTestCategory(TransactionType::Income), 5000);

    $viewData = Livewire::test(IncomeExpenseOverviewWidget::class)->instance()->getViewData();

    expect($viewData['income'])->toBe(5000.0)
        ->and($account->ledgerBalance())->toBe(30000.0)
        ->and((float) $account->fresh()->current_balance)->toBe(30000.0);
});

it('does not let an account with ledger history be deleted, but lets one with only its opening balance go', function () {
    $used = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 1000]);
    $unused = SchoolAccount::create(['name' => 'Mistake Fund', 'current_balance' => 500]);
    ledgerTestFundTransaction($used, ledgerTestCategory(TransactionType::Income), 5000);

    Livewire::test(EditSchoolAccount::class, ['record' => $used->id])
        ->assertActionHidden(DeleteAction::class);

    Livewire::test(ListSchoolAccounts::class)
        ->selectTableRecords([$used->id, $unused->id])
        ->callAction(TestAction::make(DeleteBulkAction::class)->table()->bulk())
        ->assertNotified();

    expect(SchoolAccount::find($used->id))->not->toBeNull()
        ->and($used->transactions()->count())->toBe(2)
        ->and(SchoolAccount::find($unused->id))->toBeNull()
        ->and(AccountTransaction::where('account_id', $unused->id)->exists())->toBeFalse();
});

it('refuses to delete an account with ledger history at the model level too', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    ledgerTestFundTransaction($account, ledgerTestCategory(TransactionType::Income), 5000);

    expect($account->delete())->toBeFalse()
        ->and(SchoolAccount::find($account->id))->not->toBeNull();
});

it('updates the ledger description when only the title changes, without reposting', function () {
    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $fundTransaction = ledgerTestFundTransaction($account, ledgerTestCategory(TransactionType::Income), 5000, 'Old title');
    $entry = AccountTransaction::where('source_type', TransactionSource::Other)->where('source_id', $fundTransaction->id)->sole();

    $fundTransaction->update(['title' => 'New title']);

    $updated = AccountTransaction::where('source_type', TransactionSource::Other)->where('source_id', $fundTransaction->id)->sole();

    expect($updated->id)->toBe($entry->id)
        ->and($updated->description)->toBe('New title')
        ->and((float) $account->fresh()->current_balance)->toBe(5000.0);
});

it('lists ledger problems without saving, and fixes the safe ones with --apply', function () {
    $oldAccount = SchoolAccount::create(['name' => 'Old Fund', 'current_balance' => 0]);
    $oldAccount->forceFill(['current_balance' => 7000])->saveQuietly();

    $account = SchoolAccount::create(['name' => 'Main Fund', 'current_balance' => 0]);
    $category = ledgerTestCategory(TransactionType::Income);
    $fundTransaction = ledgerTestFundTransaction($account, $category, 5000, 'Current title');
    AccountTransaction::where('source_id', $fundTransaction->id)->update(['description' => 'Old title']);
    $category->update(['type' => TransactionType::Expense]);

    $this->artisan('accounts:check-ledger')
        ->expectsOutputToContain('Post as Opening Balance')
        ->expectsOutputToContain('Old title')
        ->expectsOutputToContain('check by hand')
        ->assertSuccessful();

    expect($oldAccount->ledgerBalance())->toBe(0.0);

    $this->artisan('accounts:check-ledger --apply')->assertSuccessful();

    expect($oldAccount->ledgerBalance())->toBe(7000.0)
        ->and((float) $oldAccount->fresh()->current_balance)->toBe(7000.0)
        ->and(AccountTransaction::where('source_id', $fundTransaction->id)->where('source_type', TransactionSource::Other)->value('description'))->toBe('Current title')
        ->and($fundTransaction->fresh()->type)->toBe(TransactionType::Income);
});
