<?php

namespace App\Filament\Teacher\Resources\FeePayments\Schemas;

use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Filament\Concerns\CollectsFeePackages;
use App\Filament\Concerns\CollectsFeePaymentWaivers;
use App\Filament\Concerns\ScansStudentIdCard;
use App\Filament\Teacher\Concerns\ScopesToClassTeacherStudents;
use App\Models\FeePayment;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

class FeePaymentForm
{
    use CollectsFeePackages;
    use CollectsFeePaymentWaivers;
    use ScansStudentIdCard;
    use ScopesToClassTeacherStudents;

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Payment Details')
                    ->columns(2)
                    ->schema([
                        self::studentIdCardScanInput(
                            rejectionReason: fn (StudentProfile $student): ?string => match (true) {
                                $student->status !== StudentStatus::Active => 'শিক্ষার্থী বর্তমানে সক্রিয় নয় - অফিসে ফি জমা দিতে হবে।',
                                ! in_array($student->current_class_id, self::currentTeacherClassIds()) => 'শিক্ষার্থী আপনার ক্লাসের নয়।',
                                default => null,
                            },
                            selectStudent: fn (Set $set, StudentProfile $student) => $set('student_id', $student->id),
                        ),

                        TextInput::make('receipt_no')
                            ->label('Receipt No.')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->default(fn () => 'RCP-'.strtoupper(uniqid()))
                            ->columnSpan(1),
                        DatePicker::make('payment_date')
                            ->required()
                            ->default(now())
                            ->native(false),

                        Select::make('student_id')
                            ->label('Student')
                            ->options(fn () => StudentProfile::with('user')
                                ->active()
                                ->whereIn('current_class_id', self::currentTeacherClassIds())
                                ->orderBy('roll_no')
                                ->get()
                                ->mapWithKeys(fn ($s) => [$s->id => $s->user->name.' (Roll: '.$s->roll_no.')']))
                            ->searchable()
                            ->required()
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn (Set $set) => self::resetFeePaymentTotals($set))
                            ->columnSpanFull(),

                        View::make('filament.resources.fee-payments.invoice-summary')
                            ->viewData(fn (Get $get) => [
                                'invoices' => ($studentId = $get('student_id'))
                                    ? StudentFeeInvoice::with(['feeType', 'payments'])
                                        ->where('student_id', $studentId)
                                        ->payable()
                                        ->orderBy('year')
                                        ->orderByRaw('COALESCE(month, 13)')
                                        ->get()
                                    : collect(),
                            ])
                            ->columnSpanFull(),

                        ...self::feeCounterPackageComponents(),

                        Select::make('invoice_ids')
                            ->label('Select Invoices to Pay')
                            ->multiple()
                            ->options(function (Get $get) {
                                $studentId = $get('student_id');
                                if (! $studentId) {
                                    return [];
                                }

                                $selected = array_filter((array) ($get('invoice_ids') ?? []));

                                return StudentFeeInvoice::with(['feeType', 'payments'])
                                    ->where('student_id', $studentId)
                                    ->where(fn ($q) => $q->payable()->when($selected, fn ($q) => $q->orWhereIn('id', $selected)))
                                    ->orderBy('year')
                                    ->orderByRaw('COALESCE(month, 13)')
                                    ->get()
                                    ->mapWithKeys(function ($inv) {
                                        $due = max(0, (float) $inv->net_amount - $inv->getTotalPaidAttribute());
                                        $period = $inv->month
                                            ? Carbon::createFromFormat('!m', $inv->month)->format('F').' '.$inv->year
                                            : (string) $inv->year;

                                        return [
                                            $inv->id => $inv->feeType->name.' | '.$period.' | Due: ৳'.number_format($due, 2),
                                        ];
                                    });
                            })
                            ->required(fn (Get $get): bool => blank($get('fee_package_id')))
                            ->visible(fn (Get $get): bool => blank($get('fee_package_id')))
                            ->native(false)
                            ->live()
                            ->afterStateUpdated(fn (Get $get, Set $set, ?array $state) => self::syncSelectedInvoicesTotal($get, $set, $state))
                            ->columnSpanFull(),

                        ...self::selectedInvoicesTotalComponents(),
                        self::feeCounterWaiverInput(),
                    ]),

                Section::make('Payment Info')
                    ->columns(2)
                    ->schema([
                        TextInput::make('amount_paid')
                            ->required()
                            ->numeric()
                            // 0 is allowed when the whole due is given as a discount
                            ->minValue(fn (string $operation, ?FeePayment $record): float => $operation === 'create' || (float) $record?->waiver_amount > 0 ? 0 : 0.01)
                            ->helperText(fn (string $operation): ?string => $operation === 'create' ? 'মোট বিল থেকে Discount বাদে - কম নিলে পুরনো invoice থেকে আগে পরিশোধ হবে।' : null)
                            ->prefix('৳'),
                        Select::make('payment_method')
                            ->options(PaymentMethod::class)
                            ->required()
                            ->native(false),
                        TextInput::make('transaction_id')
                            ->label('Transaction / Cheque No.')
                            ->nullable()
                            ->placeholder('For bKash/Nagad/Cheque'),
                        Select::make('received_by')
                            ->label('Received By')
                            ->relationship('receivedBy', 'name')
                            ->default(fn (string $operation): ?int => $operation === 'create' ? auth()->id() : null)
                            ->disabled()
                            ->dehydrated()
                            ->searchable()
                            ->native(false),
                        self::waiverReasonInput(),
                        Textarea::make('remarks')
                            ->nullable()
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
