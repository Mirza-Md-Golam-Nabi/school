<?php

namespace App\Actions;

use App\Actions\Sms\SendFeePaymentSmsAction;
use App\Enums\InvoiceStatus;
use App\Models\FeePayment;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Notifications\FeePaymentReceivedNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProcessFeePaymentAction
{
    public function __construct(private SendFeePaymentSmsAction $sendFeePaymentSms) {}

    /**
     * Distribute a payment across invoices oldest-first.
     * Creates one FeePayment record per invoice and updates invoice statuses.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException when none of the given invoices has anything left to pay
     */
    public function handle(array $data): FeePayment
    {
        $invoiceIds = (array) ($data['invoice_ids'] ?? []);
        $remaining = (float) $data['amount_paid'];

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

        DB::transaction(function () use ($invoices, $data, $batchId, &$remaining, &$firstPayment, &$payments, &$paymentIndex) {
            $totalDueBefore = $this->studentTotalDue((int) $data['student_id']);

            foreach ($invoices as $invoice) {
                if ($remaining <= 0) {
                    break;
                }

                $alreadyPaid = $invoice->getTotalPaidAttribute();
                $due = max(0, (float) $invoice->net_amount - $alreadyPaid);

                if ($due <= 0) {
                    continue;
                }

                $payAmount = min($remaining, $due);
                $remaining -= $payAmount;

                $receiptNo = $paymentIndex === 0
                    ? $data['receipt_no']
                    : $data['receipt_no'].'/'.(string) ($paymentIndex + 1);

                $payment = FeePayment::create([
                    'receipt_no' => $receiptNo,
                    'payment_batch_id' => $batchId,
                    'student_id' => $data['student_id'],
                    'invoice_id' => $invoice->id,
                    'amount_paid' => $payAmount,
                    'total_due_before' => $totalDueBefore,
                    'payment_method' => $data['payment_method'],
                    'transaction_id' => $data['transaction_id'] ?? null,
                    'payment_date' => $data['payment_date'],
                    'received_by' => $data['received_by'] ?? null,
                    'remarks' => $data['remarks'] ?? null,
                ]);

                if ($firstPayment === null) {
                    $firstPayment = $payment;
                }

                $payments[] = $payment;
                $paymentIndex++;

                $totalPaidForInvoice = $alreadyPaid + $payAmount;
                $newStatus = $totalPaidForInvoice >= (float) $invoice->net_amount
                    ? InvoiceStatus::Paid
                    : InvoiceStatus::Partial;

                $invoice->update(['status' => $newStatus]);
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
