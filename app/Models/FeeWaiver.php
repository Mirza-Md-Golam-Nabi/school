<?php

namespace App\Models;

use App\Enums\FeeWaiverSource;
use Database\Factories\FeeWaiverFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One waiver (মওকুফ) given on a fee invoice: how much, by whom, when and
 * why. An invoice's rows add up to its waiver_amount - lowering a waiver by
 * editing the invoice adds a negative row.
 */
class FeeWaiver extends Model
{
    /** @use HasFactory<FeeWaiverFactory> */
    use HasFactory;

    protected $fillable = [
        'invoice_id',
        'fee_payment_id',
        'amount',
        'source',
        'reason',
        'given_by',
        'given_at',
        'is_estimated',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'source' => FeeWaiverSource::class,
        'given_at' => 'date',
        'is_estimated' => 'boolean',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(StudentFeeInvoice::class, 'invoice_id');
    }

    public function feePayment(): BelongsTo
    {
        return $this->belongsTo(FeePayment::class);
    }

    public function givenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'given_by');
    }
}
