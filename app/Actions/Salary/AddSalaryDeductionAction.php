<?php

namespace App\Actions\Salary;

use App\Enums\SalaryDeductionReason;
use App\Models\SalaryInvoice;
use App\Models\SalaryInvoiceDeduction;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Cuts a one-off amount from one month's salary invoice. Only before any
 * payment is made, never more than what is still payable, and "Other"
 * needs a written reason.
 */
class AddSalaryDeductionAction
{
    public function handle(
        SalaryInvoice $invoice,
        SalaryDeductionReason $reasonType,
        float $amount,
        ?string $note,
        User $addedBy,
    ): SalaryInvoiceDeduction {
        $note = filled($note) ? trim($note) : null;

        if ($invoice->isLocked()) {
            throw ValidationException::withMessages(['amount' => 'Payment হয়ে যাওয়া invoice-এ কর্তন যোগ করা যাবে না।']);
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'কর্তনের পরিমাণ শূন্যের বেশি হতে হবে।']);
        }

        if ($amount > (float) $invoice->net_amount) {
            throw ValidationException::withMessages(['amount' => 'কর্তন বাকি বেতনের ('.number_format((float) $invoice->net_amount, 2).' টাকা) বেশি হতে পারবে না।']);
        }

        if ($reasonType === SalaryDeductionReason::Other && $note === null) {
            throw ValidationException::withMessages(['reason' => '"অন্যান্য" কারণে কর্তন দিলে কারণ লিখতে হবে।']);
        }

        $deduction = $invoice->deductions()->create([
            'reason_type' => $reasonType,
            'amount' => $amount,
            'reason' => $note,
            'created_by' => $addedBy->id,
        ]);

        $invoice->refresh();

        activity('salary_deduction')
            ->performedOn($invoice)
            ->causedBy($addedBy)
            ->event('created')
            ->withProperties(['attributes' => [
                'reason_type' => $reasonType->value,
                'amount' => $amount,
                'reason' => $note,
                'net_amount' => (float) $invoice->net_amount,
            ]])
            ->log('Deducted '.number_format($amount, 2)." ({$reasonType->getLabel()}) from salary invoice {$invoice->invoice_no}.");

        return $deduction;
    }
}
