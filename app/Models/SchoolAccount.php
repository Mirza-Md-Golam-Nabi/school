<?php

namespace App\Models;

use App\Actions\PostSchoolAccountOpeningBalanceAction;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class SchoolAccount extends Model
{
    use LogsActivity;

    protected $fillable = [
        'name',
        'current_balance',
    ];

    protected $casts = [
        'current_balance' => 'decimal:2',
    ];

    protected static function booted(): void
    {
        static::created(function (SchoolAccount $account): void {
            app(PostSchoolAccountOpeningBalanceAction::class)->handle($account, (float) $account->current_balance);
        });

        // Deleting an account would cascade-delete its ledger history, so an
        // account with real money movements can never be deleted.
        static::deleting(fn (SchoolAccount $account): bool => ! $account->hasLedgerHistory());
    }

    /**
     * Whether any money has moved through this account - anything beyond its
     * own opening balance entry. Such an account must not be deleted.
     */
    public function hasLedgerHistory(): bool
    {
        return $this->transactions()->where('source_type', '!=', TransactionSource::OpeningBalance)->exists()
            || $this->fundTransactions()->exists()
            || $this->salaryPayments()->exists()
            || $this->salaryBulkPayments()->exists();
    }

    /**
     * The balance the ledger adds up to: every income entry (opening balance
     * included) minus every expense entry. Equals current_balance when the
     * books are in order.
     */
    public function ledgerBalance(): float
    {
        $totals = $this->transactions()
            ->selectRaw('transaction_type, COALESCE(SUM(amount), 0) as total')
            ->groupBy('transaction_type')
            ->pluck('total', 'transaction_type');

        return round((float) ($totals[TransactionType::Income->value] ?? 0) - (float) ($totals[TransactionType::Expense->value] ?? 0), 2);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(AccountTransaction::class, 'account_id');
    }

    public function feeTypes(): HasMany
    {
        return $this->hasMany(FeeType::class);
    }

    public function salaryPayments(): HasMany
    {
        return $this->hasMany(SalaryPayment::class);
    }

    public function salaryBulkPayments(): HasMany
    {
        return $this->hasMany(SalaryBulkPayment::class);
    }

    public function fundTransactions(): HasMany
    {
        return $this->hasMany(FundTransaction::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('school_account')
            ->setDescriptionForEvent(fn (string $eventName): string => ucfirst($eventName)." school account \"{$this->name}\".");
    }
}
