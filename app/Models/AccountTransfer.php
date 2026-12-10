<?php

namespace App\Models;

use App\Actions\SyncAccountTransferAccountTransactionAction;
use App\Traits\LogsRelationLabels;
use Database\Factories\AccountTransferFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Money moved from one school account to another (e.g. cash deposited in
 * the bank). Posts two ledger entries - out of one account, into the other -
 * which income/expense totals leave out.
 */
class AccountTransfer extends Model
{
    /** @use HasFactory<AccountTransferFactory> */
    use HasFactory;

    use LogsActivity;
    use LogsRelationLabels;

    protected $fillable = [
        'from_account_id',
        'to_account_id',
        'amount',
        'transfer_date',
        'note',
        'created_by',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'transfer_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::created(function (AccountTransfer $transfer): void {
            app(SyncAccountTransferAccountTransactionAction::class)->sync($transfer);
        });

        static::updated(function (AccountTransfer $transfer): void {
            if ($transfer->wasChanged(['from_account_id', 'to_account_id', 'amount', 'transfer_date', 'note'])) {
                app(SyncAccountTransferAccountTransactionAction::class)->sync($transfer);
            }
        });

        static::deleted(function (AccountTransfer $transfer): void {
            app(SyncAccountTransferAccountTransactionAction::class)->reverse($transfer);
        });
    }

    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(SchoolAccount::class, 'from_account_id');
    }

    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(SchoolAccount::class, 'to_account_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('account_transfer')
            ->setDescriptionForEvent(fn (string $eventName): string => $this->activityLogDescription($eventName));
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'from_account_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(SchoolAccount::class, $id),
            'to_account_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(SchoolAccount::class, $id),
            'created_by' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(User::class, $id),
        ];
    }

    private function activityLogDescription(string $eventName): string
    {
        $fromLabel = $this->fromAccount?->name ?? "Account #{$this->from_account_id}";
        $toLabel = $this->toAccount?->name ?? "Account #{$this->to_account_id}";
        $amountLabel = number_format((float) $this->amount, 2);

        return ucfirst($eventName)." transfer of ৳{$amountLabel} from \"{$fromLabel}\" to \"{$toLabel}\".";
    }
}
