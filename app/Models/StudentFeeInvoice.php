<?php

namespace App\Models;

use App\Actions\RecordFeeWaiverAction;
use App\Enums\FeeWaiverSource;
use App\Enums\InvoiceStatus;
use App\Traits\LogsRelationLabels;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class StudentFeeInvoice extends Model
{
    use LogsActivity;
    use LogsRelationLabels;

    protected $fillable = [
        'student_id',
        'fee_type_id',
        'month',
        'year',
        'original_amount',
        'discount_amount',
        'fine_amount',
        'waiver_amount',
        'net_amount',
        'waiver_by',
        'waiver_reason',
        'default_amount',
        'defaulted_by',
        'defaulted_at',
        'default_reason',
        'status',
    ];

    protected $casts = [
        'month' => 'integer',
        'year' => 'integer',
        'original_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'fine_amount' => 'decimal:2',
        'waiver_amount' => 'decimal:2',
        'net_amount' => 'decimal:2',
        'default_amount' => 'decimal:2',
        'defaulted_at' => 'datetime',
        'status' => InvoiceStatus::class,
    ];

    /**
     * Set while the fee counter changes the waiver - the payment records its
     * own waiver row (with the payment's date and reason), so the invoice
     * must not record the same change again.
     */
    public bool $waiverRecordedByPayment = false;

    /**
     * Where the next waiver change comes from, when it is not the invoice form.
     */
    public ?FeeWaiverSource $waiverSource = null;

    protected static function booted(): void
    {
        static::created(function (StudentFeeInvoice $invoice): void {
            if (! $invoice->waiverRecordedByPayment && (float) $invoice->waiver_amount > 0) {
                app(RecordFeeWaiverAction::class)->recordInvoiceChange($invoice, 0);
            }
        });

        static::updated(function (StudentFeeInvoice $invoice): void {
            if (! $invoice->waiverRecordedByPayment && $invoice->wasChanged('waiver_amount')) {
                app(RecordFeeWaiverAction::class)->recordInvoiceChange($invoice, (float) $invoice->getOriginal('waiver_amount'));
            }
        });
    }

    public function feeWaivers(): HasMany
    {
        return $this->hasMany(FeeWaiver::class, 'invoice_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id');
    }

    public function feeType(): BelongsTo
    {
        return $this->belongsTo(FeeType::class);
    }

    public function waivedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiver_by');
    }

    public function defaultedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'defaulted_by');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(FeePayment::class, 'invoice_id');
    }

    /**
     * Uses an eager-loaded sum / relation when the query provided one
     * (withSum('payments', 'amount_paid') or with('payments')), and only
     * falls back to its own query otherwise - so lists never run one
     * query per invoice.
     */
    public function getTotalPaidAttribute(): float
    {
        if (array_key_exists('payments_sum_amount_paid', $this->attributes)) {
            return (float) $this->attributes['payments_sum_amount_paid'];
        }

        if ($this->relationLoaded('payments')) {
            return (float) $this->payments->sum('amount_paid');
        }

        return (float) $this->payments()->sum('amount_paid');
    }

    public function scopePayable(Builder $query): void
    {
        $query->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial]);
    }

    /**
     * এখনো আদায় হয়নি এমন অংশ - net_amount থেকে মোট পরিশোধ বাদে (ঋণাত্মক নয়)।
     */
    public function getOutstandingAmountAttribute(): float
    {
        return max(0, round((float) $this->net_amount - $this->total_paid, 2));
    }

    /**
     * The status an invoice should have once this much has been paid on it:
     * an invoice brought down to nothing by a waiver with no cash on it is
     * Waived, otherwise Paid / Partial / Unpaid by what was paid.
     */
    public static function statusForPaidAmount(float $netAmount, float $totalPaid): InvoiceStatus
    {
        return match (true) {
            $totalPaid > 0 && $totalPaid >= $netAmount => InvoiceStatus::Paid,
            $netAmount <= 0 => InvoiceStatus::Waived,
            $totalPaid <= 0 => InvoiceStatus::Unpaid,
            default => InvoiceStatus::Partial,
        };
    }

    /**
     * Add a waiver given at the fee counter: it is taken off the net amount,
     * and the person who gave it (and the reason, when one was written) is
     * recorded - an earlier reason is kept above the new one.
     */
    public function applyWaiverFromPayment(float $waiver, ?int $waivedBy, ?string $reason): void
    {
        $reason = filled($reason) ? trim($reason) : null;

        $this->waiverRecordedByPayment = true;

        $this->update([
            'waiver_amount' => round((float) $this->waiver_amount + $waiver, 2),
            'net_amount' => round(max(0, (float) $this->net_amount - $waiver), 2),
            'waiver_by' => $waivedBy ?? $this->waiver_by,
            'waiver_reason' => $reason === null
                ? $this->waiver_reason
                : collect([$this->waiver_reason, $reason])->filter(fn (?string $line): bool => filled($line))->implode("\n"),
        ]);

        $this->waiverRecordedByPayment = false;
    }

    /**
     * Undo a counter waiver when its payment is deleted: the amount goes back
     * on the net amount, and once no waiver is left who gave it and why are
     * cleared too.
     */
    public function restoreWaiverFromPayment(float $waiver): void
    {
        $remainingWaiver = round(max(0, (float) $this->waiver_amount - $waiver), 2);

        $this->waiverRecordedByPayment = true;

        $this->update([
            'waiver_amount' => $remainingWaiver,
            'net_amount' => round((float) $this->net_amount + $waiver, 2),
            'waiver_by' => $remainingWaiver > 0 ? $this->waiver_by : null,
            'waiver_reason' => $remainingWaiver > 0 ? $this->waiver_reason : null,
        ]);

        $this->waiverRecordedByPayment = false;
    }

    public function isDefaulted(): bool
    {
        return $this->status === InvoiceStatus::Defaulted;
    }

    public function scopeDefaulted(Builder $query): void
    {
        $query->where('status', InvoiceStatus::Defaulted);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('student_fee_invoice')
            ->setDescriptionForEvent(fn (string $eventName): string => $this->activityLogDescription($eventName));
    }

    protected function activityLogRelationLabels(): array
    {
        return [
            'student_id' => fn (int|string|null $id): ?string => $id === null ? null : self::studentLabel($id),
            'fee_type_id' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(FeeType::class, $id),
            'waiver_by' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(User::class, $id),
            'defaulted_by' => fn (int|string|null $id): ?string => $id === null ? null : self::activityNameLabel(User::class, $id),
            'status' => fn (?string $value): ?string => $value === null ? null : InvoiceStatus::tryFrom($value)?->getLabel(),
        ];
    }

    private function activityLogDescription(string $eventName): string
    {
        $studentLabel = self::studentLabel($this->student_id) ?? "Student #{$this->student_id}";
        $feeTypeLabel = self::activityNameLabel(FeeType::class, $this->fee_type_id) ?? "Fee Type #{$this->fee_type_id}";
        $periodLabel = $this->month
            ? Carbon::create()->month($this->month)->format('F').' '.$this->year
            : (string) $this->year;

        return ucfirst($eventName)." fee invoice for \"{$studentLabel}\" - {$feeTypeLabel} ({$periodLabel}).";
    }

    private static function studentLabel(int|string $studentId): ?string
    {
        return self::cachedActivityLabel("student_label_with_class|{$studentId}", function () use ($studentId): ?string {
            $student = StudentProfile::withTrashed()
                ->with(['user:id,name', 'class:id,name'])
                ->find($studentId, ['id', 'user_id', 'roll_no', 'current_class_id']);

            if (! $student) {
                return null;
            }

            $name = trim("{$student->user?->name} (Roll: {$student->roll_no})");

            if ($student->current_class_id === null) {
                return $name;
            }

            $classLabel = $student->class?->name ?? "Class #{$student->current_class_id}";

            return "{$classLabel} - {$name}";
        });
    }
}
