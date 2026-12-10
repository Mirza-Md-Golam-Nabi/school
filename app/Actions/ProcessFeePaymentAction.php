<?php

namespace App\Actions;

use App\Actions\Sms\SendFeePaymentSmsAction;
use App\Enums\FeeWaiverSource;
use App\Enums\InvoiceStatus;
use App\Models\FeePayment;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Notifications\FeePaymentReceivedNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcessFeePaymentAction
{
    public function __construct(private SendFeePaymentSmsAction $sendFeePaymentSms) {}

    /**
     * Take each invoice's discount (waiver) given at the counter off its due
     * first, then distribute the cash across the invoices oldest-first.
     * Creates one FeePayment record per invoice that got cash or a discount,
     * and updates invoice statuses.
     *
     * @param  array{student_id: int|string, invoice_ids?: array<int, int|string>, invoice_waivers?: array<array-key, array{invoice_id?: int|string|null, waiver?: float|string|null}>, waiver_reason?: ?string, amount_paid: float|string|null, receipt_no: string, payment_method: mixed, transaction_id?: ?string, payment_date: mixed, received_by?: ?int, remarks?: ?string}  $data
     *
     * @throws ValidationException when nothing is paid or discounted, a discount is more than its invoice's due, or none of the given invoices has anything left to pay
     */
    public function handle(array $data): FeePayment
    {
        $invoiceIds = (array) ($data['invoice_ids'] ?? []);
        $remaining = max(0, (float) ($data['amount_paid'] ?? 0));
        $waivers = $this->waiversByInvoice($data);

        if ($remaining <= 0 && $waivers === []) {
            throw ValidationException::withMessages([
                'data.amount_paid' => 'টাকার পরিমাণ দিন, অথবা অন্তত একটা invoice-এ Discount দিন।',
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

        $firstPayment = null;
        $payments = [];
        $paymentIndex = 0;
        $batchId = (string) Str::uuid();

        DB::transaction(function () use ($invoices, $data, $waivers, $batchId, &$remaining, &$firstPayment, &$payments, &$paymentIndex) {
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

                if ($waiver > $due) {
                    throw ValidationException::withMessages([
                        'data.invoice_waivers' => 'Discount কোনো invoice-এর বকেয়ার (৳'.number_format($due, 2).') বেশি হতে পারে না।',
                    ]);
                }

                if ($waiver > 0) {
                    $invoice->applyWaiverFromPayment(
                        $waiver,
                        isset($data['received_by']) ? (int) $data['received_by'] : auth()->id(),
                        $data['waiver_reason'] ?? null,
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
                        $data['waiver_reason'] ?? null,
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
     * The discount entered for each invoice on the form, keyed by invoice id -
     * blank and zero discounts left out, and only for invoices being paid.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, float>
     */
    private function waiversByInvoice(array $data): array
    {
        $invoiceIds = array_map('intval', (array) ($data['invoice_ids'] ?? []));

        return collect((array) ($data['invoice_waivers'] ?? []))
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['invoice_id'] ?? null))
            ->mapWithKeys(fn (array $row): array => [(int) $row['invoice_id'] => round(max(0, (float) ($row['waiver'] ?? 0)), 2)])
            ->filter(fn (float $waiver, int $invoiceId): bool => $waiver > 0 && in_array($invoiceId, $invoiceIds, true))
            ->all();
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
