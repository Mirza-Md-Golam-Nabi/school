<?php

namespace App\Actions;

use App\Models\StudentFeeInvoice;
use Illuminate\Validation\ValidationException;

/**
 * Waives (মওকুফ) part or all of what is still due on one invoice - the same
 * as entering a Waiver on the admin's invoice form: the amount comes off the
 * net payable, who gave it and why are kept, the status follows, and the
 * waiver report gets its row.
 */
class WaiveFeeInvoiceAction
{
    /**
     * @throws ValidationException when the amount is not between 0 and what is due
     */
    public function handle(StudentFeeInvoice $invoice, float $amount, ?int $waivedBy, ?string $reason): StudentFeeInvoice
    {
        $amount = round($amount, 2);
        $outstanding = $invoice->outstanding_amount;

        if ($amount <= 0 || $amount > $outstanding) {
            throw ValidationException::withMessages([
                'amount' => 'মওকুফের টাকা ০-এর বেশি এবং বাকি ৳'.number_format($outstanding, 2).'-এর মধ্যে হতে হবে।',
            ]);
        }

        $reason = filled($reason) ? trim($reason) : null;
        $netAmount = round(max(0, (float) $invoice->net_amount - $amount), 2);

        $invoice->update([
            'waiver_amount' => round((float) $invoice->waiver_amount + $amount, 2),
            'net_amount' => $netAmount,
            'waiver_by' => $waivedBy ?? $invoice->waiver_by,
            'waiver_reason' => $reason === null
                ? $invoice->waiver_reason
                : collect([$invoice->waiver_reason, $reason])->filter(fn (?string $line): bool => filled($line))->implode("\n"),
            'status' => StudentFeeInvoice::statusForPaidAmount($netAmount, $invoice->total_paid),
        ]);

        return $invoice;
    }
}
