<?php

namespace App\Filament\Concerns;

use App\Actions\CollectFeeCounterPackageAction;
use App\Actions\CollectPromotionFeesAction;
use App\Enums\PaymentMethod;
use App\Enums\Permissions\FeePermission;
use App\Models\FeePackage;
use App\Models\FeePayment;
use App\Models\FeeStructure;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use Carbon\Carbon;
use Closure;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;

/**
 * The "Fee Package" part of a fee collection form, shared by the Promote
 * modal and the fee counter (admin and teacher): pick a package and its
 * fees come in, in package order, with the amounts of the student's class
 * fee structure. With a package chosen the student's old dues are paid on
 * the same receipt first, or, for whoever may, waived in full or in part.
 *
 * $context is a Filament closure (Get, $record ... are injected) giving
 * array{student: StudentProfile, class_id: int, session_year: int}, or null
 * while the student or class is not chosen yet. $afterChange is called
 * (with Get and Set) whenever something the bill depends on changes.
 */
trait CollectsFeePackages
{
    /**
     * Starting values of a fee collection form's fields (package, fees,
     * old dues, discount and payment) - the Promote modal and the
     * new-admission fee step.
     *
     * @param  array<int, int|string>  $months
     * @return array<string, mixed>
     */
    protected static function feeCollectionDefaults(array $months = []): array
    {
        return [
            'fee_package_id' => null,
            'fee_structure_ids' => [],
            'fee_months' => $months,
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
     * "Amount Received" for new fees: filled in after the discount, up to
     * $maxValue (a Filament closure giving the payable bill).
     */
    protected static function amountReceivedInput(Closure $maxValue): TextInput
    {
        return TextInput::make('amount_paid')
            ->label('Amount Received')
            ->helperText('Discount বাদ দিয়ে নিজে থেকে বসে। কম দিলে বাকিটা due থাকবে; ০ বা খালি রাখলে (আর কোনো Discount না দিলে) শুধু ইনভয়েস তৈরি হবে।')
            ->numeric()
            ->prefix('৳')
            ->minValue(0)
            ->maxValue($maxValue)
            ->live(onBlur: true)
            ->visible(fn (Get $get): bool => self::hasFeeStructureSelected($get));
    }

    /**
     * Payment Method, Receipt No., Payment Date and Transaction - shown and
     * required while $receiving (a Filament closure) says money or a
     * discount is being taken.
     *
     * @return array<int, Component>
     */
    protected static function paymentDetailInputs(Closure $receiving): array
    {
        return [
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

    protected static function feePackageSelect(Closure $context, Closure $afterChange): Select
    {
        return Select::make('fee_package_id')
            ->label('Fee Package')
            ->helperText('প্যাকেজ বেছে নিলে তার সব ফি নিচে চলে আসবে - কোনো ফি এবার না নিলে তালিকা থেকে সরিয়ে দিন। টাকা আগে পুরনো বকেয়ায়, তারপর প্যাকেজের ক্রমে বসবে।')
            ->options(fn (): array => FeePackage::active()->orderBy('name')->pluck('name', 'id')->all())
            ->placeholder('- প্যাকেজ ছাড়া -')
            ->visible(fn (): bool => FeePackage::active()->exists())
            ->live()
            ->afterStateUpdated(function (Get $get, Set $set, Component $component, ?string $state) use ($context, $afterChange): void {
                $resolved = $component->evaluate($context);
                $package = $state ? FeePackage::find($state) : null;

                $structureIds = $package && $resolved
                    ? $package->structuresFor(self::availableFeeStructures($resolved))['structure_ids']
                    : [];

                $set('fee_structure_ids', array_map('strval', $structureIds));
                $set('waive_previous_dues', false);
                $set('previous_dues_paid', null);

                if (array_filter((array) $get('fee_months')) === []) {
                    $set('fee_months', [now()->month]);
                }

                $component->evaluate($afterChange);
            });
    }

    /**
     * The package's fees the class has no active fee structure for.
     */
    protected static function feePackageMissingWarning(Closure $context): TextEntry
    {
        return TextEntry::make('fee_package_missing')
            ->hiddenLabel()
            ->color('warning')
            ->state(fn (Component $component, Get $get): ?string => self::feePackageMissingText($component->evaluate($context), $get('fee_package_id')))
            ->visible(fn (Component $component, Get $get): bool => self::feePackageMissingText($component->evaluate($context), $get('fee_package_id')) !== null);
    }

    /**
     * The fees to collect, from the class's active fee structures.
     */
    protected static function feeStructureSelect(Closure $context, Closure $afterChange): Select
    {
        return Select::make('fee_structure_ids')
            ->label('Fees to Collect')
            ->multiple()
            ->options(fn (Component $component): array => ($resolved = $component->evaluate($context))
                ? self::availableFeeStructures($resolved)
                    ->mapWithKeys(fn (FeeStructure $structure): array => [
                        $structure->id => $structure->feeType->name
                            .' ('.($structure->feeType->is_monthly ? 'Monthly' : 'One-time').')'
                            .' - ৳'.number_format((float) $structure->amount, 2),
                    ])
                    ->all()
                : [])
            ->live()
            ->afterStateUpdated(fn (Component $component) => $component->evaluate($afterChange));
    }

    protected static function feeMonthsSelect(Closure $afterChange): Select
    {
        return Select::make('fee_months')
            ->label('Months (Monthly Fees)')
            ->multiple()
            ->options(fn (): array => collect(range(1, 12))
                ->mapWithKeys(fn (int $month): array => [$month => Carbon::createFromFormat('!m', (string) $month)->format('F')])
                ->all())
            ->visible(fn (Get $get): bool => self::hasMonthlyFeeStructureSelected($get))
            ->required(fn (Get $get): bool => self::hasMonthlyFeeStructureSelected($get))
            ->live()
            ->afterStateUpdated(fn (Component $component) => $component->evaluate($afterChange));
    }

    /**
     * Old dues block - only with a package chosen and old dues to show.
     */
    protected static function previousDuesSection(Closure $context, Closure $afterChange): Section
    {
        return Section::make('পুরনো বকেয়া')
            ->compact()
            ->visible(fn (Component $component, Get $get): bool => self::previousDuesFor($component->evaluate($context), $get)->isNotEmpty())
            ->schema([
                TextEntry::make('previous_dues_list')
                    ->hiddenLabel()
                    ->state(function (Component $component, Get $get) use ($context): HtmlString {
                        $dues = self::previousDuesFor($component->evaluate($context), $get);

                        return new HtmlString(
                            $dues->map(fn (StudentFeeInvoice $invoice): string => e($invoice->feeType?->name.' | '.self::invoicePeriod($invoice).' | ৳'.number_format($invoice->outstanding_amount, 2)))
                                ->implode('<br>')
                            .'<br><strong>মোট: ৳'.number_format(self::sumOutstanding($dues), 2).'</strong>'
                        );
                    })
                    ->helperText('মওকুফ না করলে নেওয়া টাকা আগে এগুলোতে (পুরনোটা আগে) বসবে, তারপর প্যাকেজের ফি-তে।'),

                Checkbox::make('waive_previous_dues')
                    ->label('পুরনো বকেয়া মওকুফ করুন')
                    ->visible(fn (): bool => self::canWaivePreviousFeeDues())
                    ->live()
                    ->afterStateUpdated(function (Set $set, Component $component) use ($afterChange): void {
                        $set('previous_dues_paid', null);
                        $component->evaluate($afterChange);
                    }),

                TextInput::make('previous_dues_paid')
                    ->label('পুরনো বকেয়া থেকে কত টাকা নিচ্ছেন')
                    ->helperText('০ বা খালি রাখলে পুরো পুরনো বকেয়া মওকুফ হবে। কিছু টাকা দিলে সেটা পুরনোটা আগে পরিশোধ হবে, বাকিটা মওকুফ।')
                    ->numeric()
                    ->prefix('৳')
                    ->minValue(0)
                    ->maxValue(fn (Component $component, Get $get): float => self::sumOutstanding(self::previousDuesFor($component->evaluate($context), $get)))
                    ->placeholder('0')
                    ->visible(fn (Get $get): bool => self::isWaivingPreviousDues($get))
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (Component $component) => $component->evaluate($afterChange)),

                Textarea::make('previous_dues_waiver_reason')
                    ->label('মওকুফের কারণ (ঐচ্ছিক)')
                    ->rows(2)
                    ->visible(fn (Get $get): bool => self::isWaivingPreviousDues($get)),
            ]);
    }

    /**
     * The fee counter's package part (create only): the package, its fees
     * and months, the old dues block and the package's total bill. The
     * counter's own invoice picker is hidden while a package is chosen.
     *
     * @return list<Component>
     */
    protected static function feeCounterPackageComponents(): array
    {
        $context = fn (Get $get): ?array => self::feeCounterContext($get);
        $afterChange = fn (Get $get, Set $set) => self::syncFeeCounterPackageAmount($get, $set);
        $withPackage = fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('fee_package_id'));

        return [
            self::feePackageSelect($context, $afterChange)
                ->visible(fn (Get $get, string $operation): bool => $operation === 'create' && filled($get('student_id')) && FeePackage::active()->exists())
                ->dehydrated(fn (string $operation): bool => $operation === 'create')
                ->columnSpanFull(),
            self::feePackageMissingWarning($context)->columnSpanFull(),
            self::feeStructureSelect($context, $afterChange)
                ->required($withPackage)
                ->visible($withPackage)
                ->columnSpanFull(),
            self::feeMonthsSelect($afterChange)->columnSpanFull(),
            self::previousDuesSection($context, $afterChange)->columnSpanFull(),
            TextEntry::make('package_total_bill')
                ->label('Total Bill')
                ->helperText('পুরনো বকেয়া (যতটুকু নেওয়া হচ্ছে) + প্যাকেজের ফি - নির্ধারিত Discount ও আগে পরিশোধ করা টাকা বাদে')
                ->state(function (Get $get): string {
                    $bill = self::feePackageBill(self::feeCounterContext($get), $get);

                    return '৳'.number_format($bill['previous_taken'] + $bill['new_fees_due'], 2);
                })
                ->visible(fn (Get $get, string $operation): bool => $withPackage($get, $operation) && self::hasFeeStructureSelected($get)),
        ];
    }

    /**
     * The fee counter's discount box: on the selected invoices, or with a
     * package on the package's fees only.
     */
    protected static function feeCounterWaiverInput(): TextInput
    {
        return self::totalWaiverInput(fn (Get $get): float => filled($get('fee_package_id'))
            ? self::feePackageBill(self::feeCounterContext($get), $get)['new_fees_due']
            : (float) $get('invoices_due'))
            ->afterStateUpdated(function (Get $get, Set $set): void {
                if (filled($get('fee_package_id'))) {
                    self::syncFeeCounterPackageAmount($get, $set);
                }
            })
            ->visible(fn (Get $get, string $operation): bool => $operation === 'create'
                && (filled($get('invoice_ids')) || (filled($get('fee_package_id')) && self::hasFeeStructureSelected($get))));
    }

    /**
     * @return array{student: StudentProfile, class_id: int, session_year: int}|null
     */
    protected static function feeCounterContext(Get $get): ?array
    {
        $student = filled($get('student_id')) ? StudentProfile::find($get('student_id')) : null;

        if (! $student?->current_class_id) {
            return null;
        }

        return ['student' => $student, 'class_id' => (int) $student->current_class_id, 'session_year' => (int) $student->session_year];
    }

    /**
     * With a package the counter's invoice picker is not used, and the
     * amount is kept at what is left to pay.
     */
    protected static function syncFeeCounterPackageAmount(Get $get, Set $set): void
    {
        if (blank($get('fee_package_id'))) {
            $set('amount_paid', null);

            return;
        }

        $set('invoice_ids', []);
        $set('invoices_due', null);
        $set('amount_paid', number_format(self::feePackageBill(self::feeCounterContext($get), $get)['payable'], 2, '.', ''));
    }

    /**
     * The bill as the form stands: the new fees' due (after their own
     * discounts), the old dues, how much of those is being taken (the rest
     * waived), the counter discount on the new fees, and what is left to pay.
     *
     * @param  array{student: StudentProfile, class_id: int, session_year: int}|null  $context
     * @return array{new_fees_due: float, previous_due: float, previous_taken: float, discount: float, payable: float}
     */
    protected static function feePackageBill(?array $context, Get $get): array
    {
        $newFeesDue = $context && self::hasFeeStructureSelected($get)
            ? round(app(CollectPromotionFeesAction::class)->payableTotal(
                $context['student'],
                $context['class_id'],
                $context['session_year'],
                (array) $get('fee_structure_ids'),
                (array) $get('fee_months'),
            ), 2)
            : 0.0;

        $previousDue = self::sumOutstanding(self::previousDuesFor($context, $get));
        $previousTaken = self::isWaivingPreviousDues($get)
            ? round(min($previousDue, max(0, (float) $get('previous_dues_paid'))), 2)
            : $previousDue;
        $discount = round(min($newFeesDue, max(0, (float) $get('total_waiver'))), 2);

        return [
            'new_fees_due' => $newFeesDue,
            'previous_due' => $previousDue,
            'previous_taken' => $previousTaken,
            'discount' => $discount,
            'payable' => round($previousTaken + $newFeesDue - $discount, 2),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{keep_order: bool, with_previous_dues: bool, waive_previous_dues: bool, previous_dues_paid: float, previous_dues_waiver_reason: ?string}
     */
    protected static function feePackagePaymentOptions(array $data): array
    {
        return CollectFeeCounterPackageAction::paymentOptions($data);
    }

    protected static function canWaivePreviousFeeDues(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::WAIVE_PREVIOUS_FEE_DUES->value);
    }

    protected static function hasFeeStructureSelected(Get $get): bool
    {
        return array_filter((array) $get('fee_structure_ids')) !== [];
    }

    protected static function hasMonthlyFeeStructureSelected(Get $get): bool
    {
        $feeStructureIds = array_filter((array) $get('fee_structure_ids'));

        return $feeStructureIds !== []
            && FeeStructure::whereIn('id', $feeStructureIds)
                ->whereHas('feeType', fn ($query) => $query->where('is_monthly', true))
                ->exists();
    }

    private static function isWaivingPreviousDues(Get $get): bool
    {
        return (bool) $get('waive_previous_dues') && self::canWaivePreviousFeeDues();
    }

    /**
     * The student's old dues - only while a package is chosen.
     *
     * @param  array{student: StudentProfile, class_id: int, session_year: int}|null  $context
     * @return EloquentCollection<int, StudentFeeInvoice>
     */
    private static function previousDuesFor(?array $context, Get $get): EloquentCollection
    {
        if (! $context || blank($get('fee_package_id'))) {
            return new EloquentCollection;
        }

        return app(CollectPromotionFeesAction::class)->previousDues(
            $context['student'],
            $context['class_id'],
            $context['session_year'],
            (array) $get('fee_structure_ids'),
            (array) $get('fee_months'),
        );
    }

    /**
     * @param  array{student: StudentProfile, class_id: int, session_year: int}  $context
     * @return Collection<int, FeeStructure>
     */
    private static function availableFeeStructures(array $context): Collection
    {
        return app(CollectPromotionFeesAction::class)->availableStructures($context['class_id'], $context['session_year']);
    }

    /**
     * @param  array{student: StudentProfile, class_id: int, session_year: int}|null  $context
     */
    private static function feePackageMissingText(?array $context, mixed $packageId): ?string
    {
        $package = $context && filled($packageId) ? FeePackage::find($packageId) : null;

        if (! $package) {
            return null;
        }

        $missing = $package->structuresFor(self::availableFeeStructures($context))['missing_fee_types'];

        return $missing === []
            ? null
            : 'এই ক্লাসের '.$context['session_year'].' সেশনের Fee Structure-এ নেই, তাই বাদ পড়েছে: '.implode(', ', $missing);
    }

    /**
     * @param  EloquentCollection<int, StudentFeeInvoice>  $invoices
     */
    private static function sumOutstanding(EloquentCollection $invoices): float
    {
        return round((float) $invoices->sum(fn (StudentFeeInvoice $invoice): float => $invoice->outstanding_amount), 2);
    }

    private static function invoicePeriod(StudentFeeInvoice $invoice): string
    {
        return $invoice->month
            ? Carbon::createFromFormat('!m', (string) $invoice->month)->format('F').' '.$invoice->year
            : (string) $invoice->year;
    }
}
