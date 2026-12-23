<?php

namespace App\Actions;

use App\Actions\Sms\SendFeePaymentSmsAction;
use App\Enums\FeeWaiverSource;
use App\Enums\InvoiceStatus;
use App\Models\FeePayment;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Notifications\FeePaymentReceivedNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcessFeePaymentAction
{
    public function __construct(private SendFeePaymentSmsAction $sendFeePaymentSms) {}

    /**
     * The discount (waiver) given at the counter is on the total bill: it is
     * spread over the invoices newest-first, each taking up to its due, and
     * then the cash is distributed across what is left oldest-first.
     * Creates one FeePayment record per invoice that got cash or a discount,
     * and updates invoice statuses.
     *
     * keep_invoice_order pays the invoices in the order invoice_ids lists
     * them (e.g. old dues, then a fee package in its own order) instead of
     * oldest first. invoice_waivers gives each invoice its own waiver and
     * reason, in place of spreading total_waiver.
     *
     * @param  array{student_id: int|string, invoice_ids?: array<int, int|string>, keep_invoice_order?: bool, invoice_waivers?: array<int, array{amount: float, reason: ?string}>, total_waiver?: float|string|null, waiver_reason?: ?string, amount_paid: float|string|null, receipt_no: string, payment_method: mixed, transaction_id?: ?string, payment_date: mixed, received_by?: ?int, remarks?: ?string}  $data
     *
     * @throws ValidationException when nothing is paid or discounted, the discount is more than the total due, or none of the given invoices has anything left to pay
     */
    public function handle(array $data): FeePayment
    {
        $invoiceIds = array_map('intval', (array) ($data['invoice_ids'] ?? []));
        $remaining = max(0, (float) ($data['amount_paid'] ?? 0));
        $totalWaiver = round(max(0, (float) ($data['total_waiver'] ?? 0)), 2);
        $givenWaivers = $data['invoice_waivers'] ?? null;

        if ($remaining <= 0 && $totalWaiver <= 0 && collect($givenWaivers ?? [])->sum('amount') <= 0) {
            throw ValidationException::withMessages([
                'data.amount_paid' => 'টাকার পরিমাণ দিন, অথবা Discount দিন।',
            ]);
        }

        $invoices = StudentFeeInvoice::with('payments')
            ->whereIn('id', $invoiceIds)
            // Default invoice-এ টাকা নিতে হলে আগে Recover করতে হবে
            ->where('status', '!=', InvoiceStatus::Defaulted)
            ->orderBy('year')
            ->orderByRaw('COALESCE(month, 13)')
            ->orderBy('id')
            ->get();

        if ($data['keep_invoice_order'] ?? false) {
            $position = array_flip($invoiceIds);
            $invoices = $invoices->sortBy(fn (StudentFeeInvoice $invoice): int => $position[$invoice->id])->values();
        }

        $waivers = $givenWaivers !== null
            ? $this->givenWaivers($invoices, $givenWaivers)
            : $this->spreadWaiverNewestFirst($invoices, $totalWaiver);
        $waiverReasons = collect($givenWaivers ?? [])->map(fn (array $waiver): ?string => $waiver['reason'] ?? null)->all();

        $firstPayment = null;
        $payments = [];
        $paymentIndex = 0;
        $batchId = (string) Str::uuid();

        DB::transaction(function () use ($invoices, $data, $waivers, $waiverReasons, $batchId, &$remaining, &$firstPayment, &$payments, &$paymentIndex) {
            $totalDueBefore = $this->studentTotalDue((int) $data['student_id']);

            foreach ($invoices as $invoice) {
                $waiver = $waivers[$invoice->id] ?? 0.0;

                if ($remaining <= 0 && $waiver <= 0) {
                    continue;
                }

                $alreadyPaid = $invoice->getTotalPaidAttribute();
                $due = round(max(0, (float) $invoice->net_amount - $alreadyPaid), 2);

                if ($due <= 0) {
                    continue;
                }

                if ($waiver > 0) {
                    $invoice->applyWaiverFromPayment(
                        $waiver,
                        isset($data['received_by']) ? (int) $data['received_by'] : auth()->id(),
                        $waiverReasons[$invoice->id] ?? $data['waiver_reason'] ?? null,
                    );
                }

                $payAmount = round(min($remaining, $due - $waiver), 2);
                $remaining = round($remaining - $payAmount, 2);

                $receiptNo = $paymentIndex === 0
                    ? $data['receipt_no']
                    : $data['receipt_no'].'/'.(string) ($paymentIndex + 1);

                $payment = FeePayment::create([
                    'receipt_no' => $receiptNo,
                    'payment_batch_id' => $batchId,
                    'student_id' => $data['student_id'],
                    'invoice_id' => $invoice->id,
                    'amount_paid' => $payAmount,
                    'waiver_amount' => $waiver,
                    'total_due_before' => $totalDueBefore,
                    'payment_method' => $data['payment_method'],
                    'transaction_id' => $data['transaction_id'] ?? null,
                    'payment_date' => $data['payment_date'],
                    'received_by' => $data['received_by'] ?? null,
                    'remarks' => $data['remarks'] ?? null,
                ]);

                if ($waiver > 0) {
                    app(RecordFeeWaiverAction::class)->handle(
                        $invoice,
                        $waiver,
                        FeeWaiverSource::Counter,
                        isset($data['received_by']) ? (int) $data['received_by'] : auth()->id(),
                        $waiverReasons[$invoice->id] ?? $data['waiver_reason'] ?? null,
                        Carbon::parse($data['payment_date']),
                        $payment,
                    );
                }

                if ($firstPayment === null) {
                    $firstPayment = $payment;
                }

                $payments[] = $payment;
                $paymentIndex++;

                $invoice->update([
                    'status' => StudentFeeInvoice::statusForPaidAmount((float) $invoice->net_amount, $alreadyPaid + $payAmount),
                ]);
            }
        });

        if ($firstPayment === null) {
            throw ValidationException::withMessages([
                'data.invoice_ids' => 'নির্বাচিত ইনভয়েসগুলোতে পরিশোধ করার মতো কোনো বকেয়া নেই।',
            ]);
        }

        // Notify the student's user about each invoice paid
        $student = StudentProfile::with('user')->find($data['student_id']);
        if ($student?->user) {
            foreach ($payments as $payment) {
                $student->user->notify(new FeePaymentReceivedNotification($payment));
            }
        }

        if ($student) {
            $this->sendFeePaymentSms->handle($student, $payments, (string) $data['receipt_no']);
        }

        return $firstPayment;
    }

    /**
     * Each invoice's share of the discount, keyed by invoice id: the newest
     * invoice (by year, then month, a fee without a month last in its year)
     * takes up to its whole due first, then the one before it, and so on.
     *
     * @param  Collection<int, StudentFeeInvoice>  $invoices  oldest first
     * @return array<int, float>
     *
     * @throws ValidationException when the discount is more than the invoices' total due
     */
    private function spreadWaiverNewestFirst(Collection $invoices, float $totalWaiver): array
    {
        if ($totalWaiver <= 0) {
            return [];
        }

        $totalDue = round((float) $invoices->sum(fn (StudentFeeInvoice $invoice): float => $invoice->outstanding_amount), 2);

        if ($totalWaiver > $totalDue) {
            throw ValidationException::withMessages([
                'data.total_waiver' => 'Discount মোট বকেয়ার (৳'.number_format($totalDue, 2).') বেশি হতে পারে না।',
            ]);
        }

        $waivers = [];
        $left = $totalWaiver;

        foreach ($invoices->reverse() as $invoice) {
            if ($left <= 0) {
                break;
            }

            $share = round(min($left, $invoice->outstanding_amount), 2);

            if ($share > 0) {
                $waivers[$invoice->id] = $share;
                $left = round($left - $share, 2);
            }
        }

        return $waivers;
    }

    /**
     * Waivers the caller worked out per invoice, keyed by invoice id - only
     * for the invoices being paid, each up to what is left on it.
     *
     * @param  Collection<int, StudentFeeInvoice>  $invoices
     * @param  array<int, array{amount: float, reason: ?string}>  $givenWaivers
     * @return array<int, float>
     *
     * @throws ValidationException when a waiver is more than its invoice's due
     */
    private function givenWaivers(Collection $invoices, array $givenWaivers): array
    {
        $waivers = [];

        foreach ($invoices as $invoice) {
            $amount = round(max(0, (float) ($givenWaivers[$invoice->id]['amount'] ?? 0)), 2);

            if ($amount <= 0) {
                continue;
            }

            if ($amount > $invoice->outstanding_amount) {
                throw ValidationException::withMessages([
                    'data.total_waiver' => 'মওকুফ invoice-এর বকেয়ার (৳'.number_format($invoice->outstanding_amount, 2).') বেশি হতে পারে না।',
                ]);
            }

            $waivers[$invoice->id] = $amount;
        }

        return $waivers;
    }

    /**
     * Everything the student still owes across their unpaid and partly paid
     * invoices - printed on the slip as the Total Due before this payment.
     */
    private function studentTotalDue(int $studentId): float
    {
        return round(StudentFeeInvoice::query()
            ->where('student_id', $studentId)
            ->payable()
            ->withSum('payments', 'amount_paid')
            ->get()
            ->sum(fn (StudentFeeInvoice $invoice): float => $invoice->outstanding_amount), 2);
    }
}
