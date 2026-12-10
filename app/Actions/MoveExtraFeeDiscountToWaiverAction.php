<?php

namespace App\Actions;

use App\Enums\FeeWaiverSource;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Some schools lowered invoices by typing a bigger Discount instead of giving
 * a Waiver, so reports count that money as never billed instead of waived.
 * This finds the part of each invoice's discount above what the student's
 * assigned fee discount (Student Fee Discounts) gives, and moves it to the
 * invoice's waiver - the net amount, payments and status stay as they are.
 */
class MoveExtraFeeDiscountToWaiverAction
{
    public const WAIVER_REASON = 'পুরনো Discount থেকে Waiver-এ সরানো হয়েছে';

    public function __construct(private RecordFeeWaiverAction $recordWaiver) {}

    /**
     * When and by whom an old discount was really given: the day of the
     * invoice's first payment and whoever received it, or the day the
     * invoice was made when nothing was paid - not the day it was moved.
     *
     * @return array{given_at: Carbon, given_by: ?int}
     */
    public static function whenGiven(StudentFeeInvoice $invoice): array
    {
        $firstPayment = $invoice->payments()
            ->orderBy('payment_date')
            ->orderBy('id')
            ->first(['id', 'payment_date', 'received_by']);

        $givenBy = $invoice->waiver_by ?? $firstPayment?->received_by;

        return [
            'given_at' => Carbon::parse($firstPayment?->payment_date ?? $invoice->created_at ?? now()),
            'given_by' => $givenBy === null ? null : (int) $givenBy,
        ];
    }

    /**
     * Every invoice whose discount is more than the assigned discount allows.
     * When a student has more than one assignment for the same fee type and
     * session, the largest is taken, so a real discount is never moved.
     *
     * @return Collection<int, array{invoice: StudentFeeInvoice, assigned: float, extra: float}>
     */
    public function findExtraDiscounts(?int $year = null): Collection
    {
        $invoices = StudentFeeInvoice::query()
            ->with(['student' => fn ($query) => $query->withTrashed()->with(['user:id,name', 'class:id,name']), 'feeType:id,name'])
            ->where('discount_amount', '>', 0)
            ->when($year, fn ($query) => $query->where('year', $year))
            ->orderBy('year')
            ->orderByRaw('COALESCE(month, 13)')
            ->orderBy('id')
            ->get();

        $assignments = StudentFeeDiscount::query()
            ->with('discount')
            ->whereIn('student_id', $invoices->pluck('student_id')->unique())
            ->get()
            ->groupBy(fn (StudentFeeDiscount $assignment): string => "{$assignment->student_id}|{$assignment->fee_type_id}|{$assignment->session_year}");

        return $invoices
            ->map(function (StudentFeeInvoice $invoice) use ($assignments): array {
                $assigned = round((float) ($assignments->get("{$invoice->student_id}|{$invoice->fee_type_id}|{$invoice->year}") ?? collect())
                    ->map(fn (StudentFeeDiscount $assignment): float => $assignment->discount?->amountFor((float) $invoice->original_amount) ?? 0.0)
                    ->max(), 2);

                return [
                    'invoice' => $invoice,
                    'assigned' => $assigned,
                    'extra' => round((float) $invoice->discount_amount - $assigned, 2),
                ];
            })
            ->filter(fn (array $row): bool => $row['extra'] >= 0.01)
            ->values();
    }

    /**
     * Move each found extra discount to the invoice's waiver, all or nothing.
     * Each invoice update is kept in the activity log, and the waiver report
     * gets one estimated Old Discount row dated when the discount was given.
     *
     * @param  Collection<int, array{invoice: StudentFeeInvoice, assigned: float, extra: float}>  $extraDiscounts
     */
    public function moveToWaiver(Collection $extraDiscounts): void
    {
        DB::transaction(function () use ($extraDiscounts): void {
            foreach ($extraDiscounts as ['invoice' => $invoice, 'assigned' => $assigned, 'extra' => $extra]) {
                $note = self::WAIVER_REASON.' (৳'.number_format($extra, 2).')';

                ['given_at' => $givenAt, 'given_by' => $givenBy] = self::whenGiven($invoice);

                // The waiver row is written below with the real date, not by the invoice's update hook.
                $invoice->waiverRecordedByPayment = true;

                $invoice->update([
                    'discount_amount' => $assigned,
                    'waiver_amount' => round((float) $invoice->waiver_amount + $extra, 2),
                    'waiver_reason' => collect([$invoice->waiver_reason, $note])->filter(fn (?string $line): bool => filled($line))->implode("\n"),
                ]);

                $invoice->waiverRecordedByPayment = false;

                $this->recordWaiver->handle($invoice, $extra, FeeWaiverSource::OldDiscount, $givenBy, $note, $givenAt, isEstimated: true);
            }
        });
    }
}
