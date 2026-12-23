<?php

namespace App\Actions;

use App\Enums\Permissions\FeePermission;
use App\Models\FeePayment;
use App\Models\StudentProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A fee counter payment made with a Fee Package: the package's invoices
 * (the student's own class and session) are made, then the student's old
 * dues and the new fees are paid - or the old dues waived - on one receipt.
 */
class CollectFeeCounterPackageAction
{
    public function __construct(private CollectPromotionFeesAction $collectFees) {}

    /**
     * @param  array<string, mixed>  $data  the fee counter form data
     *
     * @throws ValidationException when no fee is chosen, or nothing is paid, discounted or waived (nothing is kept then)
     */
    public function handle(array $data): FeePayment
    {
        $student = StudentProfile::findOrFail($data['student_id']);
        $feeStructureIds = array_values(array_filter((array) ($data['fee_structure_ids'] ?? [])));

        if (! $student->current_class_id || $feeStructureIds === []) {
            throw ValidationException::withMessages(['data.fee_structure_ids' => 'প্যাকেজের অন্তত একটা ফি বাছাই করুন।']);
        }

        return DB::transaction(function () use ($student, $data, $feeStructureIds): FeePayment {
            $payment = $this->collectFees->handle(
                $student,
                (int) $student->current_class_id,
                (int) $student->session_year,
                $feeStructureIds,
                (array) ($data['fee_months'] ?? []),
                [
                    'amount_paid' => $data['amount_paid'] ?? null,
                    'total_waiver' => $data['total_waiver'] ?? null,
                    'waiver_reason' => $data['waiver_reason'] ?? null,
                    'receipt_no' => $data['receipt_no'],
                    'payment_method' => $data['payment_method'],
                    'payment_date' => $data['payment_date'],
                    'transaction_id' => $data['transaction_id'] ?? null,
                    'received_by' => $data['received_by'] ?? auth()->id(),
                    'remarks' => $data['remarks'] ?? null,
                    ...self::paymentOptions($data),
                ],
            );

            if (! $payment) {
                throw ValidationException::withMessages(['data.amount_paid' => 'টাকার পরিমাণ দিন, অথবা Discount বা মওকুফ দিন।']);
            }

            return $payment;
        });
    }

    /**
     * The package options for CollectPromotionFeesAction::handle() from a
     * form's data: with a package the old dues come on the same receipt and
     * the fees are paid in package order. Waiving the old dues is dropped
     * for anyone without the permission.
     *
     * @param  array<string, mixed>  $data
     * @return array{keep_order: bool, with_previous_dues: bool, waive_previous_dues: bool, previous_dues_paid: float, previous_dues_waiver_reason: ?string}
     */
    public static function paymentOptions(array $data): array
    {
        $withPackage = filled($data['fee_package_id'] ?? null);
        $waive = $withPackage
            && ($data['waive_previous_dues'] ?? false)
            && (bool) auth()->user()?->can(FeePermission::WAIVE_PREVIOUS_FEE_DUES->value);

        return [
            'keep_order' => $withPackage,
            'with_previous_dues' => $withPackage,
            'waive_previous_dues' => $waive,
            'previous_dues_paid' => $waive ? (float) ($data['previous_dues_paid'] ?? 0) : 0.0,
            'previous_dues_waiver_reason' => $waive && filled($data['previous_dues_waiver_reason'] ?? null) ? (string) $data['previous_dues_waiver_reason'] : null,
        ];
    }
}
