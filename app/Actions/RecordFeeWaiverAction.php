<?php

namespace App\Actions;

use App\Enums\FeeWaiverSource;
use App\Models\FeePayment;
use App\Models\FeeWaiver;
use App\Models\StudentFeeInvoice;
use Illuminate\Support\Carbon;

/**
 * Writes one waiver (মওকুফ) row: how much was waived on an invoice, by
 * whom, when and why. A negative amount records a waiver being lowered.
 */
class RecordFeeWaiverAction
{
    public function handle(
        StudentFeeInvoice $invoice,
        float $amount,
        FeeWaiverSource $source,
        ?int $givenBy,
        ?string $reason,
        ?Carbon $givenAt = null,
        ?FeePayment $payment = null,
        bool $isEstimated = false,
    ): ?FeeWaiver {
        $amount = round($amount, 2);

        if ($amount === 0.0) {
            return null;
        }

        return FeeWaiver::create([
            'invoice_id' => $invoice->id,
            'fee_payment_id' => $payment?->id,
            'amount' => $amount,
            'source' => $source,
            'reason' => filled($reason) ? trim($reason) : null,
            'given_by' => $givenBy,
            'given_at' => ($givenAt ?? today())->toDateString(),
            'is_estimated' => $isEstimated,
        ]);
    }

    /**
     * A waiver change made on the invoice itself (the invoice form, or an
     * old discount moved to waiver): the difference becomes one row.
     */
    public function recordInvoiceChange(StudentFeeInvoice $invoice, float $previousWaiver): ?FeeWaiver
    {
        $change = round((float) $invoice->waiver_amount - $previousWaiver, 2);

        // Who lowered a waiver is whoever is editing; a new waiver names the
        // person picked on the invoice, or the editor when none was picked.
        $givenBy = $change > 0
            ? ($invoice->waiver_by ?? auth()->id())
            : (auth()->id() ?? $invoice->waiver_by);

        return $this->handle(
            $invoice,
            $change,
            $invoice->waiverSource ?? FeeWaiverSource::Invoice,
            $givenBy === null ? null : (int) $givenBy,
            $change > 0 ? $invoice->waiver_reason : null,
        );
    }
}
