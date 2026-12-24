<?php

namespace App\Filament\Teacher\Resources\StudentFeeInvoices;

use App\Actions\WaiveFeeInvoiceAction;
use App\Enums\InvoiceStatus;
use App\Enums\Permissions\FeePermission;
use App\Filament\Teacher\Concerns\ScopesToClassTeacherStudents;
use App\Filament\Teacher\Resources\StudentFeeInvoices\Pages\CreateStudentFeeInvoice;
use App\Filament\Teacher\Resources\StudentFeeInvoices\Pages\EditStudentFeeInvoice;
use App\Filament\Teacher\Resources\StudentFeeInvoices\Pages\ListStudentFeeInvoices;
use App\Filament\Teacher\Resources\StudentFeeInvoices\Pages\ManageClassStudentFeeInvoices;
use App\Filament\Teacher\Resources\StudentFeeInvoices\Schemas\StudentFeeInvoiceForm;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Traits\Permissions\HasEntityPermissions;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use UnitEnum;

class StudentFeeInvoiceResource extends Resource
{
    use HasEntityPermissions;
    use ScopesToClassTeacherStudents;

    protected static ?string $model = StudentFeeInvoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Fee';

    protected static ?string $navigationLabel = 'Fee Invoices';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereHas('student', fn ($query) => $query->whereIn('current_class_id', static::currentTeacherClassIds()));
    }

    public static function form(Schema $schema): Schema
    {
        return StudentFeeInvoiceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->recordUrl(null)
            ->recordAction(ViewAction::class)
            ->columns([
                TextColumn::make('student.user.name')
                    ->label('Student')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('student.roll_no')
                    ->label('Roll')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('feeType.name')
                    ->label('Fee Type')
                    ->searchable(),
                TextColumn::make('month')
                    ->formatStateUsing(fn (?int $state): string => $state
                        ? Carbon::create()->month($state)->format('M')
                        : '-')
                    ->alignCenter(),
                TextColumn::make('year')
                    ->alignCenter()
                    ->sortable(),
                TextColumn::make('net_amount')
                    ->label('Net Payable')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold'),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(InvoiceStatus::class),
            ])
            ->recordActions([
                ViewAction::make()
                    ->iconButton()
                    ->modalWidth('4xl')
                    ->modalHeading(fn (StudentFeeInvoice $record) => ($record->feeType?->name ?? 'Invoice').' - Details')
                    ->schema([
                        Section::make('Student Info')
                            ->schema([
                                TextEntry::make('student.user.name')->label('Name'),
                                TextEntry::make('student.roll_no')->label('Roll No.'),
                            ])
                            ->columns(['default' => 2, 'sm' => 2]),

                        Section::make('Invoice Info')
                            ->schema([
                                TextEntry::make('feeType.name')->label('Fee Type'),
                                TextEntry::make('month')
                                    ->label('Period')
                                    ->formatStateUsing(fn (?int $state, StudentFeeInvoice $record): string => $state
                                        ? Carbon::create()->month($state)->format('M').' '.$record->year
                                        : (string) $record->year),
                                TextEntry::make('net_amount')->label('Net Payable')->money('BDT')->weight('bold'),
                                TextEntry::make('status')->badge(),
                            ])
                            ->columns(['default' => 2, 'sm' => 3, 'lg' => 4]),

                        Section::make('Payment History')
                            ->schema([
                                RepeatableEntry::make('payments')
                                    ->hiddenLabel()
                                    ->schema([
                                        TextEntry::make('receipt_no')->label('Receipt'),
                                        TextEntry::make('amount_paid')->label('Amount')->money('BDT'),
                                        TextEntry::make('payment_date')->label('Date')->date(),
                                        TextEntry::make('payment_method')->label('Method')->badge(),
                                    ])
                                    ->columns(['default' => 2, 'sm' => 3, 'lg' => 4]),
                            ]),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

            ]);
    }

    public static function canWaive(): bool
    {
        return (bool) auth()->user()?->can(FeePermission::WAIVE_FEE_INVOICES->value);
    }

    /**
     * মওকুফ (Waiver) on one student's row of the class invoice list: pick one
     * of their unpaid / partly paid invoices and waive part or all of what
     * is still due on it, with the reason. Only for the teacher's own class.
     */
    public static function studentWaiverAction(): Action
    {
        return Action::make('waiveInvoice')
            ->label('Waiver')
            ->icon('heroicon-o-receipt-percent')
            ->color('warning')
            ->iconButton()
            ->tooltip('মওকুফ (Waiver)')
            ->visible(fn (StudentProfile $record): bool => Filament::getCurrentPanel()?->getId() === 'teacher'
                && static::canWaive()
                && in_array((int) $record->current_class_id, static::currentTeacherClassIds(), true))
            ->modalHeading(fn (StudentProfile $record): string => 'Waiver - '.($record->user?->name ?? 'Student'))
            ->modalWidth('lg')
            ->schema([
                Select::make('invoice_id')
                    ->label('Invoice')
                    ->options(fn (StudentProfile $record): array => static::waivableInvoices($record)
                        ->mapWithKeys(fn (StudentFeeInvoice $invoice): array => [
                            $invoice->id => ($invoice->feeType?->name ?? 'Invoice')
                                .' | '.($invoice->month ? Carbon::create()->month($invoice->month)->format('M').' ' : '').$invoice->year
                                .' | বাকি ৳'.number_format($invoice->outstanding_amount, 2),
                        ])
                        ->all())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('amount', $state ? StudentFeeInvoice::find($state)?->outstanding_amount : null)),
                TextInput::make('amount')
                    ->label('Waiver Amount')
                    ->helperText('যত টাকা মাফ করবেন, ইনভয়েসের Net Payable তত কমবে।')
                    ->numeric()
                    ->prefix('৳')
                    ->required()
                    ->minValue(0.01)
                    ->maxValue(fn (Get $get): ?float => $get('invoice_id') ? StudentFeeInvoice::find($get('invoice_id'))?->outstanding_amount : null),
                Textarea::make('reason')
                    ->label('কারণ')
                    ->rows(2),
            ])
            ->modalSubmitActionLabel('মওকুফ করুন')
            ->action(function (StudentProfile $record, array $data, Action $action): void {
                $invoice = static::waivableInvoices($record)->firstWhere('id', (int) $data['invoice_id']);

                if (! $invoice) {
                    Notification::make()
                        ->danger()
                        ->title('এই ইনভয়েস মওকুফ করা যাবে না।')
                        ->send();

                    $action->halt();
                }

                app(WaiveFeeInvoiceAction::class)->handle($invoice, (float) $data['amount'], auth()->id(), $data['reason'] ?? null);

                Notification::make()
                    ->success()
                    ->title('মওকুফ করা হয়েছে')
                    ->send();
            });
    }

    /**
     * The student's invoices that still have something due.
     *
     * @return Collection<int, StudentFeeInvoice>
     */
    private static function waivableInvoices(StudentProfile $student): Collection
    {
        return StudentFeeInvoice::query()
            ->with('feeType')
            ->withSum('payments', 'amount_paid')
            ->where('student_id', $student->id)
            ->payable()
            ->orderBy('year')
            ->orderBy('month')
            ->get()
            ->filter(fn (StudentFeeInvoice $invoice): bool => $invoice->outstanding_amount > 0)
            ->values();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStudentFeeInvoices::route('/'),
            'class-invoices' => ManageClassStudentFeeInvoices::route('/class-invoices'),
            'create' => CreateStudentFeeInvoice::route('/create'),
            'edit' => EditStudentFeeInvoice::route('/{record}/edit'),
        ];
    }
}
