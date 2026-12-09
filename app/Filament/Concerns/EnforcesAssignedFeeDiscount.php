<?php

namespace App\Filament\Concerns;

use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;

/**
 * An invoice's Discount comes only from the student's assigned fee discount
 * (Student Fee Discounts) - the form shows it read-only, and this works it
 * out again on the server before saving, so a one-off reduction can only be
 * given as a Waiver. The net amount is worked out again too.
 */
trait EnforcesAssignedFeeDiscount
{
    /**
     * A new invoice, or an edit that changed the student, fee type, year or
     * original amount, gets the assigned discount; any other edit keeps the
     * discount the invoice already has.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function withAssignedDiscount(array $data, ?StudentFeeInvoice $invoice = null): array
    {
        $originalAmount = round((float) ($data['original_amount'] ?? $invoice?->original_amount ?? 0), 2);

        $keepsInvoiceDiscount = $invoice !== null
            && (int) ($data['student_id'] ?? $invoice->student_id) === (int) $invoice->student_id
            && (int) ($data['fee_type_id'] ?? $invoice->fee_type_id) === (int) $invoice->fee_type_id
            && (int) ($data['year'] ?? $invoice->year) === (int) $invoice->year
            && $originalAmount === round((float) $invoice->original_amount, 2);

        $data['discount_amount'] = $keepsInvoiceDiscount
            ? (float) $invoice->discount_amount
            : StudentFeeDiscount::assignedAmountFor(
                (int) ($data['student_id'] ?? $invoice?->student_id),
                (int) ($data['fee_type_id'] ?? $invoice?->fee_type_id),
                (int) ($data['year'] ?? $invoice?->year),
                $originalAmount,
            );

        $data['net_amount'] = round(max(0, $originalAmount
            - (float) $data['discount_amount']
            + (float) ($data['fine_amount'] ?? $invoice?->fine_amount ?? 0)
            - (float) ($data['waiver_amount'] ?? $invoice?->waiver_amount ?? 0)), 2);

        return $data;
    }
}
