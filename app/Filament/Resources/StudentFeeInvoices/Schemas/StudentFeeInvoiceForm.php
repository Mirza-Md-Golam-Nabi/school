<?php

namespace App\Filament\Resources\StudentFeeInvoices\Schemas;

use App\Enums\InvoiceStatus;
use App\Enums\StudentStatus;
use App\Enums\UserType;
use App\Models\Classes;
use App\Models\FeeStructure;
use App\Models\FeeType;
use App\Models\StudentFeeDiscount;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use Carbon\Carbon;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Callout;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class StudentFeeInvoiceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Invoice Details')
                    ->columns(2)
                    ->schema([
                        Select::make('class_id_filter')
                            ->label('Class')
                            ->options(fn () => Classes::active()->orderBy('order')->pluck('name', 'id'))
                            ->default(fn () => request()->integer('class_id') ?: null)
                            ->live()
                            ->dehydrated(false)
                            ->native(false)
                            ->afterStateUpdated(fn (Set $set) => $set('student_id', null)),

                        Select::make('student_id')
                            ->label('Student')
                            ->options(fn (Get $get) => StudentProfile::with('user')
                                ->where('status', StudentStatus::Active)
                                ->when(
                                    $get('class_id_filter'),
                                    fn ($q, $classId) => $q->where('current_class_id', $classId)
                                )
                                ->orderBy('roll_no')
                                ->get()
                                ->mapWithKeys(fn ($s) => [$s->id => $s->user->name.' (Roll: '.$s->roll_no.')'])
                            )
                            ->searchable()
                            ->required()
                            ->live()
                            ->native(false)
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                self::autoFillAmounts($get, $set);
                                self::checkDuplicate($get, $set);
                            }),

                        Select::make('fee_type_id')
                            ->label('Fee Type')
                            ->options(fn () => FeeType::where('is_active', true)->pluck('name', 'id'))
                            ->required()
                            ->live()
                            ->native(false)
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                self::autoFillAmounts($get, $set);
                                self::checkDuplicate($get, $set);
                            }),

                        Select::make('month')
                            ->label('Month')
                            ->options(fn () => collect(range(1, 12))
                                ->mapWithKeys(fn (int $m) => [$m => Carbon::create()->month($m)->format('F')]))
                            ->native(false)
                            ->nullable()
                            ->live()
                            ->helperText('Leave empty for one-time fees')
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::checkDuplicate($get, $set)),

                        TextInput::make('year')
                            ->required()
                            ->numeric()
                            ->minValue(2000)
                            ->maxValue(2100)
                            ->default(now()->year)
                            ->live(onBlur: true)
                            ->afterStateUpdated(function (Get $get, Set $set) {
                                self::refreshAssignedDiscount($get, $set);
                                self::checkDuplicate($get, $set);
                            }),

                        // Tracks duplicate state - not saved to DB
                        Hidden::make('has_duplicate')
                            ->default(false)
                            ->dehydrated(false),

                        Callout::make('duplicate_notice')
                            ->danger()
                            ->icon('heroicon-o-exclamation-circle')
                            ->heading('Duplicate Invoice')
                            ->description('An invoice already exists for this student, fee type, and month/year. Creating another is not allowed.')
                            ->visible(fn (Get $get): bool => (bool) $get('has_duplicate'))
                            ->columnSpanFull(),
                    ]),

                Section::make('Amount Breakdown')
                    ->columns(2)
                    ->schema([
                        TextInput::make('original_amount')
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->prefix('৳')
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::refreshAssignedDiscount($get, $set)),

                        // Only the student's assigned fee discount (Student Fee Discounts) -
                        // a one-off reduction goes in Waiver, so reports show it as waived.
                        TextInput::make('discount_amount')
                            ->numeric()
                            ->prefix('৳')
                            ->default(0)
                            ->readOnly()
                            ->helperText('Student Fee Discounts থেকে নিজে থেকে আসে। এককালীন ছাড়ের জন্য Waiver ব্যবহার করুন।'),

                        TextInput::make('fine_amount')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('৳')
                            ->default(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateNetAmount($get, $set)),

                        TextInput::make('waiver_amount')
                            ->numeric()
                            ->minValue(0)
                            ->prefix('৳')
                            ->default(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (Get $get, Set $set) => self::recalculateNetAmount($get, $set)),

                        TextInput::make('net_amount')
                            ->label('Net Payable (৳)')
                            ->numeric()
                            ->prefix('৳')
                            ->readOnly()
                            ->default(0)
                            ->helperText('Auto-calculated: Original − Discount + Fine − Waiver'),

                        Select::make('status')
                            ->options(fn (?StudentFeeInvoice $record): array => InvoiceStatus::selectableOptions($record?->status))
                            ->disabled(fn (?StudentFeeInvoice $record): bool => $record?->status === InvoiceStatus::Defaulted)
                            ->helperText(fn (?StudentFeeInvoice $record): ?string => $record?->status === InvoiceStatus::Defaulted
                                ? 'Default করা invoice-এর status শুধু "Recover" action দিয়ে বদলানো যায়।'
                                : null)
                            ->default(InvoiceStatus::Unpaid)
                            ->required()
                            ->native(false),
                    ]),

                Section::make('Waiver Info')
                    ->columns(2)
                    ->collapsed()
                    ->schema([
                        Select::make('waiver_by')
                            ->label('Waived By')
                            ->relationship(
                                name: 'waivedBy',
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query) => $query
                                    ->where('is_active', true)
                                    ->whereIn('user_type', [
                                        UserType::SuperAdmin,
                                        UserType::Admin,
                                        UserType::Teacher,
                                        UserType::Staff,
                                    ])
                                    // Admins/Super Admins first, then Teachers/Staff - alphabetical within each group.
                                    ->orderByRaw('case when user_type in (?, ?) then 0 else 1 end', [
                                        UserType::SuperAdmin->value,
                                        UserType::Admin->value,
                                    ])
                                    ->orderBy('name'),
                            )
                            ->searchable()
                            ->preload()
                            ->nullable()
                            ->native(false),
                        Textarea::make('waiver_reason')
                            ->nullable()
                            ->rows(2)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    private static function autoFillAmounts(Get $get, Set $set): void
    {
        $studentId = $get('student_id');
        $feeTypeId = $get('fee_type_id');

        if (! $studentId || ! $feeTypeId) {
            return;
        }

        $student = StudentProfile::find($studentId);
        if (! $student) {
            return;
        }

        // Original amount from fee structure
        $feeStructure = FeeStructure::where('class_id', $student->current_class_id)
            ->where('fee_type_id', $feeTypeId)
            ->where('is_active', true)
            ->first();

        $originalAmount = (float) ($feeStructure?->amount ?? 0);

        $set('original_amount', $originalAmount);
        $set('fine_amount', 0);
        $set('waiver_amount', 0);

        self::refreshAssignedDiscount($get, $set);
    }

    /**
     * Put the student's assigned fee discount for this fee type and year in
     * the (read-only) Discount box, then work out the net amount again.
     */
    private static function refreshAssignedDiscount(Get $get, Set $set): void
    {
        $studentId = $get('student_id');
        $feeTypeId = $get('fee_type_id');
        $year = $get('year');

        $set('discount_amount', $studentId && $feeTypeId && $year
            ? StudentFeeDiscount::assignedAmountFor((int) $studentId, (int) $feeTypeId, (int) $year, (float) ($get('original_amount') ?? 0))
            : 0);

        self::recalculateNetAmount($get, $set);
    }

    private static function checkDuplicate(Get $get, Set $set): void
    {
        $studentId = $get('student_id');
        $feeTypeId = $get('fee_type_id');
        $year = $get('year');

        if (! $studentId || ! $feeTypeId || ! $year) {
            $set('has_duplicate', false);

            return;
        }

        $month = $get('month') ?: null;

        $exists = StudentFeeInvoice::where('student_id', $studentId)
            ->where('fee_type_id', $feeTypeId)
            ->where('year', (int) $year)
            ->where('month', $month ? (int) $month : null)
            ->exists();

        $set('has_duplicate', $exists);
    }

    private static function recalculateNetAmount(Get $get, Set $set): void
    {
        $original = (float) ($get('original_amount') ?? 0);
        $discount = (float) ($get('discount_amount') ?? 0);
        $fine = (float) ($get('fine_amount') ?? 0);
        $waiver = (float) ($get('waiver_amount') ?? 0);

        $set('net_amount', max(0, $original - $discount + $fine - $waiver));
    }
}
