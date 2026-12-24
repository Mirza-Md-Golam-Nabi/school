<?php

namespace App\Actions;

use App\Actions\Concerns\ResolvesFeeDiscount;
use App\Enums\InvoiceStatus;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Notifications\Concerns\NotifiesStudentFeeInvoice;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class CollectPromotionFeesAction
{
    use NotifiesStudentFeeInvoice;
    use ResolvesFeeDiscount;

    /**
     * Available structures per "class-session", remembered for the lifetime
     * of this instance - the promotion form asks for them many times per render.
     *
     * @var array<string, Collection<int, FeeStructure>>
     */
    private array $structures = [];

    public function __construct(private ProcessFeePaymentAction $processFeePayment) {}

    /**
     * Target ক্লাস ও নতুন সেশনের সব active fee structure - promote মডালের
     * ড্রপডাউন আর handle() দুটোই এখান থেকে নেয়, যাতে অন্য ক্লাস/সেশনের
     * structure id পাঠিয়ে ইনভয়েস তৈরি করা না যায়।
     *
     * @return Collection<int, FeeStructure>
     */
    public function availableStructures(?int $classId, int $sessionYear): Collection
    {
        if (! $classId) {
            return collect();
        }

        return $this->structures["{$classId}-{$sessionYear}"] ??= FeeStructure::with('feeType:id,name,is_monthly')
            ->where('class_id', $classId)
            ->where('session_year', $sessionYear)
            ->where('is_active', true)
            ->whereIn('fee_type_id', FeeType::where('is_active', true)->select('id'))
            ->orderedByFeeTypeName()
            ->get();
    }

    /**
     * নির্বাচিত ফি-গুলোর মোট বকেয়া - discount বাদ দিয়ে, আর আগে থেকে থাকা
     * ইনভয়েসে যা পরিশোধ হয়েছে সেটাও বাদ দিয়ে।
     *
     * @param  array<int, int|string>  $feeStructureIds
     * @param  array<int, int|string>  $months
     */
    public function payableTotal(StudentProfile $student, int $classId, int $sessionYear, array $feeStructureIds, array $months): float
    {
        return (float) $this->resolveLines($student, $classId, $sessionYear, $feeStructureIds, $months)->sum('due');
    }

    /**
     * ছাত্রের অন্য সব বকেয়া invoice (Unpaid/Partial) - নির্বাচিত ফি-গুলোর
     * নিজের invoice বাদে - সবচেয়ে পুরনোটা আগে। প্যাকেজ দিয়ে টাকা নেওয়ার সময়
     * এগুলোই "পুরনো বকেয়া"।
     *
     * @param  array<int, int|string>  $feeStructureIds
     * @param  array<int, int|string>  $months
     * @return EloquentCollection<int, StudentFeeInvoice>
     */
    public function previousDues(StudentProfile $student, int $classId, int $sessionYear, array $feeStructureIds, array $months): EloquentCollection
    {
        $lineInvoiceIds = $this->resolveLines($student, $classId, $sessionYear, $feeStructureIds, $months)
            ->map(fn (array $line): ?int => $line['invoice']?->id)
            ->filter()
            ->all();

        return StudentFeeInvoice::with(['payments', 'feeType:id,name'])
            ->where('student_id', $student->id)
            ->payable()
            ->whereNotIn('id', $lineInvoiceIds)
            ->orderBy('year')
            ->orderByRaw('COALESCE(month, 13)')
            ->orderBy('id')
            ->get()
            ->filter(fn (StudentFeeInvoice $invoice): bool => $invoice->outstanding_amount > 0)
            ->values();
    }

    /**
     * নির্বাচিত প্রতিটা ফি-র ইনভয়েস তৈরি করে (আগে থেকে থাকলে সেটাই ব্যবহার
     * হয়), তারপর দেওয়া ছাড় (waiver) ও টাকা সেই ইনভয়েসগুলোর বিপরীতে জমা করে।
     * টাকা না দিলে বা কম দিলে ইনভয়েসগুলো unpaid/partial হিসেবে due থেকে যায়।
     * ছাড় মোট বিলের উপর - মোট বকেয়ার বেশি হলে বকেয়া পর্যন্তই ধরা হয়, আর
     * সেটা সবচেয়ে নতুন (প্যাকেজে সবচেয়ে শেষের) ইনভয়েস থেকে ভাগ হয়।
     *
     * keep_order (প্যাকেজ): টাকা $feeStructureIds-এর ক্রমে বসে।
     * with_previous_dues: ছাত্রের পুরনো বকেয়াও একই রিসিটে - টাকা আগে পুরনো
     * বকেয়ায় (পুরনোটা আগে), তারপর নতুন ফি-তে। waive_previous_dues দিলে পুরনো
     * বকেয়া থেকে শুধু previous_dues_paid টাকা নেওয়া হয়, বাকিটা মওকুফ (waiver)।
     *
     * @param  array<int, int|string>  $feeStructureIds
     * @param  array<int, int|string>  $months
     * @param  array{amount_paid?: float|string|null, total_waiver?: float|string|null, waiver_reason?: ?string, receipt_no?: ?string, payment_method?: mixed, payment_date?: mixed, transaction_id?: ?string, received_by?: ?int, remarks?: ?string, keep_order?: bool, with_previous_dues?: bool, waive_previous_dues?: bool, previous_dues_paid?: float|string|null, previous_dues_waiver_reason?: ?string}  $payment
     *
     * @throws ValidationException when less money is received than is taken for the old dues
     */
    public function handle(StudentProfile $student, int $classId, int $sessionYear, array $feeStructureIds, array $months, array $payment): ?FeePayment
    {
        $lines = $this->resolveLines($student, $classId, $sessionYear, $feeStructureIds, $months);
        $totalDue = round((float) $lines->sum('due'), 2);
        $totalWaiver = round(min($totalDue, max(0, (float) ($payment['total_waiver'] ?? 0))), 2);

        $previousDues = ($payment['with_previous_dues'] ?? false)
            ? $this->previousDues($student, $classId, $sessionYear, $feeStructureIds, $months)
            : new EloquentCollection;

        $payableInvoiceIds = $lines
            ->map(fn (array $line): ?int => $this->invoiceIdForLine($line, $student, $sessionYear))
            ->filter()
            ->values();

        $previousTotal = round((float) $previousDues->sum(fn (StudentFeeInvoice $invoice): float => $invoice->outstanding_amount), 2);
        $previousWaivers = ($payment['waive_previous_dues'] ?? false)
            ? $this->waivePreviousDuesBeyond($previousDues, (float) ($payment['previous_dues_paid'] ?? 0))
            : [];
        $previousWaiverTotal = round(array_sum($previousWaivers), 2);
        $previousTaken = round($previousTotal - $previousWaiverTotal, 2);

        $amountPaid = round(min(max(0, (float) ($payment['amount_paid'] ?? 0)), $previousTaken + $totalDue - $totalWaiver), 2);

        if ($previousWaivers !== [] && $amountPaid < $previousTaken) {
            throw ValidationException::withMessages([
                'data.amount_paid' => 'মোট টাকা পুরনো বকেয়া থেকে নেওয়া টাকার (৳'.number_format($previousTaken, 2).') কম হতে পারে না।',
            ]);
        }

        if ($amountPaid <= 0 && $totalWaiver <= 0 && $previousWaiverTotal <= 0) {
            return null;
        }

        if ($previousDues->isNotEmpty() || ($payment['keep_order'] ?? false)) {
            $invoiceWaivers = collect($previousWaivers)
                ->map(fn (float $amount): array => ['amount' => $amount, 'reason' => $payment['previous_dues_waiver_reason'] ?? null])
                ->all();

            foreach ($this->spreadDiscountFromLast($payableInvoiceIds->all(), $totalWaiver) as $invoiceId => $amount) {
                $invoiceWaivers[$invoiceId] = ['amount' => $amount, 'reason' => $payment['waiver_reason'] ?? null];
            }

            return $this->processFeePayment->handle([
                'invoice_ids' => [...$previousDues->modelKeys(), ...$payableInvoiceIds->all()],
                'keep_invoice_order' => true,
                'invoice_waivers' => $invoiceWaivers,
                'amount_paid' => $amountPaid,
                'receipt_no' => $payment['receipt_no'],
                'student_id' => $student->id,
                'payment_method' => $payment['payment_method'],
                'transaction_id' => $payment['transaction_id'] ?? null,
                'payment_date' => $payment['payment_date'],
                'received_by' => $payment['received_by'] ?? null,
                'remarks' => $payment['remarks'] ?? null,
            ]);
        }

        return $this->processFeePayment->handle([
            'invoice_ids' => $payableInvoiceIds->all(),
            'total_waiver' => $totalWaiver,
            'waiver_reason' => $payment['waiver_reason'] ?? null,
            'amount_paid' => $amountPaid,
            'receipt_no' => $payment['receipt_no'],
            'student_id' => $student->id,
            'payment_method' => $payment['payment_method'],
            'transaction_id' => $payment['transaction_id'] ?? null,
            'payment_date' => $payment['payment_date'],
            'received_by' => $payment['received_by'] ?? null,
            'remarks' => $payment['remarks'] ?? null,
        ]);
    }

    /**
     * পুরনো বকেয়া মওকুফ: $paid টাকা পুরনো invoice-গুলোতে পুরনোটা আগে বসবে,
     * প্রতিটা invoice-এর যেটুকু সেই টাকায় ঢাকা পড়ে না সেটুকু মওকুফ - keyed by invoice id.
     *
     * @param  EloquentCollection<int, StudentFeeInvoice>  $previousDues  oldest first
     * @return array<int, float>
     */
    private function waivePreviousDuesBeyond(EloquentCollection $previousDues, float $paid): array
    {
        $left = max(0, round($paid, 2));
        $waivers = [];

        foreach ($previousDues as $invoice) {
            $due = $invoice->outstanding_amount;
            $covered = round(min($left, $due), 2);
            $left = round($left - $covered, 2);

            if ($due - $covered > 0) {
                $waivers[$invoice->id] = round($due - $covered, 2);
            }
        }

        return $waivers;
    }

    /**
     * The discount on the new fees, taken from the last invoice in payment
     * order backwards, each up to its due - keyed by invoice id.
     *
     * @param  list<int>  $invoiceIds  in payment order
     * @return array<int, float>
     */
    private function spreadDiscountFromLast(array $invoiceIds, float $discount): array
    {
        $dueByInvoice = StudentFeeInvoice::with('payments')
            ->whereIn('id', $invoiceIds)
            ->get()
            ->mapWithKeys(fn (StudentFeeInvoice $invoice): array => [$invoice->id => $invoice->outstanding_amount]);

        $left = round($discount, 2);
        $waivers = [];

        foreach (array_reverse($invoiceIds) as $invoiceId) {
            if ($left <= 0) {
                break;
            }

            $share = round(min($left, (float) $dueByInvoice->get($invoiceId, 0)), 2);

            if ($share > 0) {
                $waivers[$invoiceId] = $share;
                $left = round($left - $share, 2);
            }
        }

        return $waivers;
    }

    /**
     * The line's invoice - created now (student notified) when there is none
     * yet - or null when nothing is left to pay on it.
     *
     * @param  array{key: string, structure: FeeStructure, month: ?int, invoice: ?StudentFeeInvoice, discount: float, due: float}  $line
     */
    private function invoiceIdForLine(array $line, StudentProfile $student, int $sessionYear): ?int
    {
        if ($line['invoice']) {
            return $line['due'] > 0 ? $line['invoice']->id : null;
        }

        $invoice = StudentFeeInvoice::create([
            'student_id' => $student->id,
            'fee_type_id' => $line['structure']->fee_type_id,
            'month' => $line['month'],
            'year' => $sessionYear,
            'original_amount' => $line['structure']->amount,
            'discount_amount' => $line['discount'],
            'fine_amount' => 0,
            'waiver_amount' => 0,
            'net_amount' => $line['due'],
            'status' => InvoiceStatus::Unpaid,
        ]);

        $this->notifyFeeInvoiceGenerated($invoice, $student->user);

        return $line['due'] > 0 ? $invoice->id : null;
    }

    /**
     * One-time ফি-র জন্য একটা লাইন (month null), মাসিক ফি-র জন্য নির্বাচিত
     * প্রতিটা মাসে একটা করে লাইন।
     *
     * @param  array<int, int|string>  $feeStructureIds
     * @param  array<int, int|string>  $months
     * @return Collection<int, array{key: string, structure: FeeStructure, month: ?int, invoice: ?StudentFeeInvoice, discount: float, due: float}>
     */
    private function resolveLines(StudentProfile $student, int $classId, int $sessionYear, array $feeStructureIds, array $months): Collection
    {
        $position = array_flip(array_values(array_map('intval', $feeStructureIds)));
        $structures = $this->availableStructures($classId, $sessionYear)
            ->whereIn('id', array_keys($position))
            // প্যাকেজের ক্রম ঠিক রাখতে - যে ক্রমে id দেওয়া হয়েছে সেই ক্রমে
            ->sortBy(fn (FeeStructure $structure): int => $position[$structure->id]);

        if ($structures->isEmpty()) {
            return collect();
        }

        // A student not saved yet (the new-admission form) has no discount.
        $student->exists
            ? $student->loadMissing('feeDiscounts.discount')
            : $student->setRelation('feeDiscounts', new EloquentCollection);

        $months = collect($months)
            ->map(fn (int|string $month): int => (int) $month)
            ->filter(fn (int $month): bool => $month >= 1 && $month <= 12)
            ->unique()
            ->sort()
            ->values();

        $existingInvoices = StudentFeeInvoice::with('payments')
            ->where('student_id', $student->id)
            ->where('year', $sessionYear)
            ->whereIn('fee_type_id', $structures->pluck('fee_type_id'))
            ->get()
            ->keyBy(fn (StudentFeeInvoice $invoice): string => $invoice->fee_type_id.'-'.($invoice->month ?? 0));

        return $structures->flatMap(function (FeeStructure $structure) use ($student, $sessionYear, $months, $existingInvoices): array {
            $periods = $structure->feeType->is_monthly ? $months->all() : [null];

            return array_map(function (?int $month) use ($structure, $student, $sessionYear, $existingInvoices): array {
                $invoice = $existingInvoices->get($structure->fee_type_id.'-'.($month ?? 0));
                $key = $structure->id.'-'.($month ?? 0);

                if ($invoice) {
                    $due = in_array($invoice->status, [InvoiceStatus::Waived, InvoiceStatus::Defaulted], true)
                        ? 0.0
                        : max(0, (float) $invoice->net_amount - (float) $invoice->payments->sum('amount_paid'));

                    return ['key' => $key, 'structure' => $structure, 'month' => $month, 'invoice' => $invoice, 'discount' => (float) $invoice->discount_amount, 'due' => $due];
                }

                $discount = $this->resolveDiscount($student, $structure->fee_type_id, (float) $structure->amount, $sessionYear);

                return [
                    'key' => $key,
                    'structure' => $structure,
                    'month' => $month,
                    'invoice' => null,
                    'discount' => $discount,
                    'due' => max(0, (float) $structure->amount - $discount),
                ];
            }, $periods);
        })->values();
    }
}
