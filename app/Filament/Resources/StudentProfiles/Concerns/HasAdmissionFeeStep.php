<?php

namespace App\Filament\Resources\StudentProfiles\Concerns;

use App\Actions\CollectPromotionFeesAction;
use App\Enums\PaymentMethod;
use App\Enums\Permissions\FeePermission;
use App\Filament\Concerns\CollectsFeePackages;
use App\Filament\Concerns\CollectsFeePaymentWaivers;
use App\Models\Classes;
use App\Models\FeePackage;
use App\Models\FeePayment;
use App\Models\StudentProfile;
use App\Support\AcademicSession;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Validation\Rule;

/**
 * The "Admission Fee" step of the new-student form: the fees of the new
 * class and session (a package, its fees, months), a discount and the money
 * received - the same as the fee part of a promotion. On Create the student,
 * their invoices and the payment are made together; nothing chosen means
 * only the student is made.
 */
trait HasAdmissionFeeStep
{
    use CollectsFeePackages;
    use CollectsFeePaymentWaivers;

    /**
     * The payment made with the admission, for its slip.
     */
    protected ?FeePayment $admissionPayment = null;

    /**
     * Whether the user may take fees here - whoever may collect fees.
     */
    public static function canCollectAdmissionFee(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::CREATE_FEE_PAYMENTS->value);
    }

    /**
     * Fee fields' starting values - kept out of the student's own data.
     *
     * @return array<string, mixed>
     */
    protected static function admissionFeeDefaults(): array
    {
        return [
            'fee_package_id' => null,
            'fee_structure_ids' => [],
            'fee_months' => [],
            'waive_previous_dues' => false,
            'previous_dues_paid' => null,
            'previous_dues_waiver_reason' => null,
            'total_waiver' => null,
            'waiver_reason' => null,
            'amount_paid' => null,
            'payment_method' => PaymentMethod::Cash->value,
            'receipt_no' => 'RCP-'.strtoupper(uniqid()),
            'payment_date' => now()->toDateString(),
            'transaction_id' => null,
        ];
    }

    /**
     * @return list<string>
     */
    protected static function admissionFeeFields(): array
    {
        return array_keys(static::admissionFeeDefaults());
    }

    /**
     * On reaching the fee step: the class's default admission package is
     * picked (when nothing is chosen yet), and the monthly fees start at the
     * session's first month for an admission to next session, otherwise at
     * this month.
     */
    protected function prefillAdmissionFee(): void
    {
        $context = $this->admissionFeeContextFromData();

        if (! $context) {
            return;
        }

        $class = Classes::find($context['class_id']);

        if (array_filter((array) ($this->data['fee_months'] ?? [])) === []) {
            $this->data['fee_months'] = [
                (string) ($context['session_year'] > AcademicSession::currentYearFor($class) ? AcademicSession::startMonthFor($class) : now()->month),
            ];
        }

        if (blank($this->data['fee_package_id'] ?? null) && array_filter((array) ($this->data['fee_structure_ids'] ?? [])) === []) {
            $package = $class?->default_fee_package_id ? FeePackage::active()->find($class->default_fee_package_id) : null;
            $structures = app(CollectPromotionFeesAction::class)->availableStructures($context['class_id'], $context['session_year']);

            if ($package && $structures->isNotEmpty()) {
                $this->data['fee_package_id'] = (string) $package->id;
                $this->data['fee_structure_ids'] = array_map('strval', $package->structuresFor($structures)['structure_ids']);
            }
        }

        $this->data['amount_paid'] = $this->admissionPayableFromData();
    }

    /**
     * @return array<int, Component>
     */
    protected function admissionFeeStepComponents(): array
    {
        $context = fn (Get $get): ?array => $this->admissionFeeContext($get('current_class_id'), $get('session_year'));
        $afterChange = function (Set $set, Get $get) use ($context): void {
            if (! self::hasFeeStructureSelected($get)) {
                $set('total_waiver', null);
                $set('amount_paid', null);

                return;
            }

            $set('amount_paid', number_format(self::feePackageBill($context($get), $get)['payable'], 2, '.', ''));
        };
        $bill = fn (Get $get): array => self::feePackageBill($context($get), $get);
        $receiving = fn (Get $get): bool => self::hasFeeStructureSelected($get)
            && ((float) $get('amount_paid') > 0 || (float) $get('total_waiver') > 0);

        return [
            TextEntry::make('admission_fee_note')
                ->hiddenLabel()
                ->state('ঐচ্ছিক - কোনো ফি বাছাই না করে Create চাপলে শুধু student তৈরি হবে। ফি বাছাই করলে student, তার ইনভয়েস ও পেমেন্ট একসাথে তৈরি হবে।'),

            TextEntry::make('admission_fee_structure_warning')
                ->hiddenLabel()
                ->color('warning')
                ->state(fn (Get $get): string => (Classes::find($get('current_class_id'))?->name ?? 'এই ক্লাস')
                    .' - '.($context($get)['session_year'] ?? '').' সেশনের কোনো active Fee Structure নেই, তাই এখন ফি নেওয়া যাবে না। পরে Collect Fee থেকে নিতে পারবেন।')
                ->visible(fn (Get $get): bool => ! $this->hasAdmissionFeeStructures($context($get))),

            self::feePackageSelect($context, $afterChange)
                ->visible(fn (Get $get): bool => $this->hasAdmissionFeeStructures($context($get)) && FeePackage::active()->exists()),

            self::feePackageMissingWarning($context),

            self::feeStructureSelect($context, $afterChange)
                ->visible(fn (Get $get): bool => $this->hasAdmissionFeeStructures($context($get))),

            self::feeMonthsSelect($afterChange),

            TextEntry::make('admission_fee_total')
                ->label('Total Payable')
                ->helperText('নির্ধারিত Discount বাদ দিয়ে')
                ->state(fn (Get $get): string => '৳'.number_format($bill($get)['new_fees_due'], 2))
                ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get)),

            self::totalWaiverInput(fn (Get $get): float => $bill($get)['new_fees_due'])
                ->afterStateUpdated($afterChange)
                ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get)),

            TextInput::make('amount_paid')
                ->label('Amount Received')
                ->helperText('Discount বাদ দিয়ে নিজে থেকে বসে। কম দিলে বাকিটা due থাকবে; ০ বা খালি রাখলে (আর কোনো Discount না দিলে) শুধু ইনভয়েস তৈরি হবে।')
                ->numeric()
                ->prefix('৳')
                ->minValue(0)
                ->maxValue(fn (Get $get): float => $bill($get)['payable'])
                ->live(onBlur: true)
                ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get)),

            self::waiverReasonInput(),

            Select::make('payment_method')
                ->label('Payment Method')
                ->options(PaymentMethod::class)
                ->required($receiving)
                ->visible($receiving),

            TextInput::make('receipt_no')
                ->label('Receipt No.')
                ->required($receiving)
                ->rules([Rule::unique(FeePayment::class, 'receipt_no')])
                ->visible($receiving),

            DatePicker::make('payment_date')
                ->label('Payment Date')
                ->native(false)
                ->required($receiving)
                ->visible($receiving),

            TextInput::make('transaction_id')
                ->label('Transaction / Cheque No.')
                ->placeholder('For bKash/Nagad/Cheque')
                ->visible($receiving),
        ];
    }

    /**
     * Takes the fee fields out of the form data, so only the student's own
     * data goes on to create the student.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    protected function splitAdmissionFeeData(array $data): array
    {
        $feeData = array_intersect_key($data, array_flip(static::admissionFeeFields()));

        return [array_diff_key($data, $feeData), $feeData];
    }

    /**
     * Makes the chosen fees' invoices for the new student and records the money received.
     *
     * @param  array<string, mixed>  $feeData
     */
    protected function collectAdmissionFee(StudentProfile $student, array $feeData): void
    {
        $structureIds = array_values(array_filter((array) ($feeData['fee_structure_ids'] ?? [])));

        if ($structureIds === [] || ! static::canCollectAdmissionFee() || ! $student->current_class_id) {
            return;
        }

        $student->loadMissing('user');

        $this->admissionPayment = app(CollectPromotionFeesAction::class)->handle(
            $student,
            (int) $student->current_class_id,
            (int) $student->session_year,
            $structureIds,
            (array) ($feeData['fee_months'] ?? []),
            [
                'amount_paid' => $feeData['amount_paid'] ?? null,
                'total_waiver' => $feeData['total_waiver'] ?? null,
                'waiver_reason' => $feeData['waiver_reason'] ?? null,
                'receipt_no' => $feeData['receipt_no'] ?? null,
                'payment_method' => $feeData['payment_method'] ?? null,
                'payment_date' => $feeData['payment_date'] ?? null,
                'transaction_id' => $feeData['transaction_id'] ?? null,
                'received_by' => auth()->id(),
                ...self::feePackagePaymentOptions($feeData),
                // The form shows no old dues (a re-admitted student's are collected at the fee counter).
                'with_previous_dues' => false,
                'waive_previous_dues' => false,
            ],
        );
    }

    /**
     * After Create: a notification with the payment slip, when money (or a discount) was taken.
     */
    protected function notifyAdmissionPayment(): void
    {
        if (! $this->admissionPayment) {
            return;
        }

        Notification::make()
            ->success()
            ->title('Admission fee recorded')
            ->actions([
                Action::make('downloadSlip')
                    ->label('Download Payment Slip')
                    ->url(route('fee-payments.slip.download', $this->admissionPayment->payment_batch_id))
                    ->openUrlInNewTab()
                    ->button(),
            ])
            ->persistent()
            ->send();
    }

    /**
     * The fee context for the class and entered session: a not-yet-saved
     * student (no discounts, no old dues), the class, and the academic
     * session the student will be in.
     *
     * @return array{student: StudentProfile, class_id: int, session_year: int}|null
     */
    protected function admissionFeeContext(mixed $classId, mixed $enteredSession): ?array
    {
        $class = filled($classId) ? Classes::find($classId) : null;

        if (! $class) {
            return null;
        }

        $sessionYear = $class->sessionColumnsFromEntered(filled($enteredSession) ? (int) $enteredSession : null)['session_year'];

        return [
            'student' => new StudentProfile(['current_class_id' => $class->id, 'session_year' => $sessionYear]),
            'class_id' => $class->id,
            'session_year' => (int) $sessionYear,
        ];
    }

    /**
     * @return array{student: StudentProfile, class_id: int, session_year: int}|null
     */
    private function admissionFeeContextFromData(): ?array
    {
        return $this->admissionFeeContext($this->data['current_class_id'] ?? null, $this->data['session_year'] ?? null);
    }

    private function admissionPayableFromData(): ?string
    {
        $structureIds = array_filter((array) ($this->data['fee_structure_ids'] ?? []));
        $context = $this->admissionFeeContextFromData();

        if ($structureIds === [] || ! $context) {
            return null;
        }

        $due = app(CollectPromotionFeesAction::class)->payableTotal(
            $context['student'],
            $context['class_id'],
            $context['session_year'],
            $structureIds,
            (array) ($this->data['fee_months'] ?? []),
        );

        return number_format(max(0, $due - max(0, (float) ($this->data['total_waiver'] ?? 0))), 2, '.', '');
    }

    /**
     * @param  array{student: StudentProfile, class_id: int, session_year: int}|null  $context
     */
    private function hasAdmissionFeeStructures(?array $context): bool
    {
        return $context !== null
            && app(CollectPromotionFeesAction::class)->availableStructures($context['class_id'], $context['session_year'])->isNotEmpty();
    }
}
