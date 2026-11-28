<?php

namespace App\Actions\Salary;

use App\Models\SalaryInvoiceDeduction;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Takes back a one-off deduction while its invoice is still unpaid.
 */
class RemoveSalaryDeductionAction
{
    public function handle(SalaryInvoiceDeduction $deduction, User $removedBy): void
    {
        $invoice = $deduction->invoice;

        if ($invoice->isLocked()) {
            throw ValidationException::withMessages(['deduction_id' => 'Payment হয়ে যাওয়া invoice-এর কর্তন বাদ দেওয়া যাবে না।']);
        }

        $amount = (float) $deduction->amount;
        $reasonLabel = $deduction->reason_type?->getLabel() ?? ($deduction->reason ?? 'Deduction');

        $deduction->delete();

        activity('salary_deduction')
            ->performedOn($invoice)
            ->causedBy($removedBy)
            ->event('deleted')
            ->withProperties(['old' => [
                'reason_type' => $deduction->reason_type?->value,
                'amount' => $amount,
                'reason' => $deduction->reason,
            ]])
            ->log('Removed the '.number_format($amount, 2)." ({$reasonLabel}) deduction from salary invoice {$invoice->invoice_no}.");
    }
}
