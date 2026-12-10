<?php

use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Enums\UserType;
use App\Filament\Resources\AccountTransfers\Pages\CreateAccountTransfer;
use App\Filament\Resources\AccountTransfers\Pages\EditAccountTransfer;
use App\Filament\Resources\AccountTransfers\Pages\ListAccountTransfers;
use App\Models\AccountTransaction;
use App\Models\AccountTransfer;
use App\Models\SchoolAccount;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->actingAs(grantSuperAdmin(User::factory()->create(['user_type' => UserType::Admin, 'is_active' => true])));

    $this->cash = SchoolAccount::create(['name' => 'Cash', 'current_balance' => 10000]);
    $this->bank = SchoolAccount::create(['name' => 'Sonali Bank', 'current_balance' => 0]);
});

it('moves money between two accounts with one ledger entry on each side', function () {
    Livewire::test(CreateAccountTransfer::class)
        ->fillForm([
            'from_account_id' => $this->cash->id,
            'to_account_id' => $this->bank->id,
            'amount' => 4000,
            'transfer_date' => '2026-12-05',
            'note' => 'Deposit slip 1234',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $transfer = AccountTransfer::sole();
    $entries = AccountTransaction::where('source_type', TransactionSource::Transfer)->where('source_id', $transfer->id)->get();

    expect((float) $this->cash->fresh()->current_balance)->toBe(6000.0)
        ->and((float) $this->bank->fresh()->current_balance)->toBe(4000.0)
        ->and($entries)->toHaveCount(2)
        ->and($entries->firstWhere('account_id', $this->cash->id)->transaction_type)->toBe(TransactionType::Expense)
        ->and($entries->firstWhere('account_id', $this->bank->id)->transaction_type)->toBe(TransactionType::Income)
        ->and($entries->firstWhere('account_id', $this->bank->id)->resolvePartyLabel())->toBe('Cash')
        ->and($this->cash->ledgerBalance())->toBe(6000.0)
        ->and($this->bank->ledgerBalance())->toBe(4000.0);
});

it('refuses a transfer of more than the source account holds', function () {
    Livewire::test(CreateAccountTransfer::class)
        ->fillForm([
            'from_account_id' => $this->cash->id,
            'to_account_id' => $this->bank->id,
            'amount' => 10001,
            'transfer_date' => '2026-12-05',
        ])
        ->call('create')
        ->assertHasErrors(['data.amount']);

    expect(AccountTransfer::count())->toBe(0)
        ->and((float) $this->cash->fresh()->current_balance)->toBe(10000.0);
});

it('refuses a transfer into the same account', function () {
    Livewire::test(CreateAccountTransfer::class)
        ->fillForm([
            'from_account_id' => $this->cash->id,
            'to_account_id' => $this->cash->id,
            'amount' => 100,
            'transfer_date' => '2026-12-05',
        ])
        ->call('create')
        ->assertHasFormErrors(['to_account_id' => 'different']);
});

it('reposts both sides when a transfer is edited, and undoes them when it is deleted', function () {
    $transfer = AccountTransfer::create([
        'from_account_id' => $this->cash->id,
        'to_account_id' => $this->bank->id,
        'amount' => 4000,
        'transfer_date' => '2026-12-05',
    ]);

    Livewire::test(EditAccountTransfer::class, ['record' => $transfer->id])
        ->fillForm(['amount' => 2500])
        ->call('save')
        ->assertHasNoFormErrors();

    expect((float) $this->cash->fresh()->current_balance)->toBe(7500.0)
        ->and((float) $this->bank->fresh()->current_balance)->toBe(2500.0)
        ->and(AccountTransaction::where('source_type', TransactionSource::Transfer)->count())->toBe(2);

    $transfer->fresh()->delete();

    expect((float) $this->cash->fresh()->current_balance)->toBe(10000.0)
        ->and((float) $this->bank->fresh()->current_balance)->toBe(0.0)
        ->and(AccountTransaction::where('source_type', TransactionSource::Transfer)->exists())->toBeFalse();
});

it('keeps an account with transfers from being deleted', function () {
    AccountTransfer::create([
        'from_account_id' => $this->cash->id,
        'to_account_id' => $this->bank->id,
        'amount' => 100,
        'transfer_date' => '2026-12-05',
    ]);

    expect($this->bank->fresh()->hasLedgerHistory())->toBeTrue()
        ->and($this->bank->fresh()->delete())->toBeFalse();
});

it('renders the transfers list', function () {
    AccountTransfer::factory()->create();

    Livewire::test(ListAccountTransfers::class)->assertSuccessful();
});

it('gives transfer permissions by default to roles that handle fund transactions', function () {
    $permissionNames = ['view_fund_transactions', 'create_fund_transactions', 'view_account_transfers', 'create_account_transfers', 'edit_account_transfers', 'delete_account_transfers'];

    foreach ($permissionNames as $name) {
        Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }

    $accountant = Role::firstOrCreate(['name' => 'accountant', 'guard_name' => 'web']);
    $accountant->syncPermissions(['view_fund_transactions', 'create_fund_transactions']);
    $teacher = Role::firstOrCreate(['name' => 'teacher_like', 'guard_name' => 'web']);
    $teacher->syncPermissions([]);

    $migration = require database_path('migrations/2026_12_10_074830_grant_account_transfer_permissions_to_fund_roles.php');
    $migration->up();

    expect($accountant->fresh()->permissions->pluck('name')->all())
        ->toContain('view_account_transfers', 'create_account_transfers')
        ->not->toContain('edit_account_transfers', 'delete_account_transfers')
        ->and($teacher->fresh()->permissions)->toBeEmpty();
});
