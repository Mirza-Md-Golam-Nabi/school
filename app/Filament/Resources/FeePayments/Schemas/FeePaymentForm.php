<?php

namespace App\Filament\Resources\FeePayments\Schemas;

use App\Enums\PaymentMethod;
use App\Enums\StudentStatus;
use App\Filament\Concerns\CollectsFeePackages;
use App\Filament\Concerns\CollectsFeePaymentWaivers;
use App\Filament\Concerns\ScansStudentIdCard;
use App\Models\Classes;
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

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Payment Details')
                    ->columns(2)
                    ->schema([
                        self::studentIdCardScanInput(
                            rejectionReason: fn (StudentProfile $student): ?string => $student->current_class_id === null
                                ? 'শিক্ষার্থীর কোনো ক্লাস নির্ধারিত নেই - তালিকা থেকে বেছে নিন।'
                                : null,
                            selectStudent: function (Set $set, StudentProfile $student): void {
                                $set('class_id_filter', $student->current_class_id);
                                $set('student_type', $student->status === StudentStatus::Active ? 'current' : 'former');
                                $set('student_id', $student->id);
                            },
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
                        Select::make('class_id_filter')
                            ->label('Class')
                            ->options(fn () => Classes::pluck('name', 'id'))
                            ->default(fn () => request()->integer('class_id') ?: null)
                            ->searchable()
                            ->native(false)
                            ->live()
                            ->dehydrated(false)
                            ->afterStateUpdated(fn (Set $set) => $set('student_id', null))
                            ->columnSpanFull(),

                        Select::make('student_type')
                            ->label('Student Type')
                            ->options([
                                'current' => 'Current Students',
                                'former' => 'Former Students',
                            ])
                            ->default('current')
                            ->native(false)
                            ->live()
                            ->dehydrated(false)
                            ->afterStateUpdated(fn (Set $set) => $set('student_id', null))
                            ->columnSpanFull(),

                        Select::make('student_id')
                            ->label('Student')
                            ->options(function (Get $get) {
                                $classId = $get('class_id_filter');
                                $type = $get('student_type') ?? 'current';

                                if ($type === 'former') {
                                    if (! $classId) {
                                        return [];
                                    }

                                    return StudentProfile::with('user')
                                        ->former()
                                        ->where('current_class_id', $classId)
                                        ->orderBy('roll_no')
                                        ->get()
                                        ->mapWithKeys(fn ($s) => [
                                            $s->id => $s->user->name.' ('.($s->status->getLabel()).')',
                                        ]);
                                }

                                return StudentProfile::with('user')
                                    ->active()
                                    ->when($classId, fn ($q) => $q->where('current_class_id', $classId))
                                    ->orderBy('roll_no')
                                    ->get()
                                    ->mapWithKeys(fn ($s) => [$s->id => $s->user->name.' (Roll: '.$s->roll_no.')']);
                            })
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

                                // Always include already-selected invoices (e.g. paid ones in edit mode)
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
