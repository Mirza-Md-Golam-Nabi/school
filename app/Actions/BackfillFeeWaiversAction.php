<?php

namespace App\Actions;

use App\Enums\FeeWaiverSource;
use App\Models\FeePayment;
use App\Models\StudentFeeInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Waivers given before fee_waivers existed live only as a total on the
 * invoice. This rebuilds their rows so the waiver report can show them:
 *
 * - each fee payment that carried a waiver becomes a Fee Counter row, with
 *   the payment's date and receiver - both exact;
 * - whatever is left of the invoice's waiver becomes one row dated the day
 *   the invoice was last changed, given by the invoice's "Waiver By" -
 *   marked estimated, since the real day is not known. A waiver moved from
 *   an old discount is dated by the invoice's first payment instead (see
 *   MoveExtraFeeDiscountToWaiverAction::whenGiven()).
 *
 * Only invoices whose rows do not already add up to their waiver are touched.
 */
class BackfillFeeWaiversAction
{
    public function __construct(private RecordFeeWaiverAction $recordWaiver) {}

    /**
     * @return Collection<int, array{invoice: StudentFeeInvoice, recorded: float, counter: Collection<int, FeePayment>, estimated: float}>
     */
    public function findMissing(): Collection
    {
        return StudentFeeInvoice::query()
            ->withSum('feeWaivers', 'amount')
            ->with([
                'student' => fn ($query) => $query->withTrashed()->with(['user:id,name', 'class:id,name']),
                'feeType:id,name',
                'payments' => fn ($query) => $query->where('waiver_amount', '>', 0)->orderBy('id'),
                'feeWaivers:id,invoice_id,fee_payment_id',
            ])
            ->where(fn ($query) => $query->where('waiver_amount', '>', 0)->orWhereHas('feeWaivers'))
            ->orderBy('id')
            ->get()
            ->map(function (StudentFeeInvoice $invoice): array {
                $recorded = round((float) $invoice->fee_waivers_sum_amount, 2);
                $recordedPaymentIds = $invoice->feeWaivers->pluck('fee_payment_id')->filter()->all();

                $counter = $invoice->payments
                    ->reject(fn (FeePayment $payment): bool => in_array($payment->id, $recordedPaymentIds, true))
                    ->values();

                return [
                    'invoice' => $invoice,
                    'recorded' => $recorded,
                    'counter' => $counter,
                    'estimated' => round((float) $invoice->waiver_amount - $recorded - (float) $counter->sum('waiver_amount'), 2),
                ];
            })
            ->filter(fn (array $row): bool => round((float) $row['invoice']->waiver_amount - $row['recorded'], 2) !== 0.0)
            ->values();
    }

    /**
     * Write the missing rows, all or nothing.
     *
     * @param  Collection<int, array{invoice: StudentFeeInvoice, recorded: float, counter: Collection<int, FeePayment>, estimated: float}>  $missing
     */
    public function backfill(Collection $missing): void
    {
        DB::transaction(function () use ($missing): void {
            foreach ($missing as ['invoice' => $invoice, 'counter' => $counter, 'estimated' => $estimated]) {
                foreach ($counter as $payment) {
                    $this->recordWaiver->handle(
                        $invoice,
                        (float) $payment->waiver_amount,
                        FeeWaiverSource::Counter,
                        $payment->received_by,
                        null,
                        Carbon::parse($payment->payment_date),
                        $payment,
                    );
                }

                if ($estimated !== 0.0) {
                    $isOldDiscount = Str::contains((string) $invoice->waiver_reason, MoveExtraFeeDiscountToWaiverAction::WAIVER_REASON);

                    ['given_at' => $givenAt, 'given_by' => $givenBy] = $isOldDiscount
                        ? MoveExtraFeeDiscountToWaiverAction::whenGiven($invoice)
                        : ['given_at' => Carbon::parse($invoice->updated_at ?? $invoice->created_at ?? now()), 'given_by' => $invoice->waiver_by];

                    $this->recordWaiver->handle(
                        $invoice,
                        $estimated,
                        $isOldDiscount ? FeeWaiverSource::OldDiscount : FeeWaiverSource::Invoice,
                        $givenBy,
                        $invoice->waiver_reason,
                        $givenAt,
                        isEstimated: true,
                    );
                }
            }
        });
    }
}
