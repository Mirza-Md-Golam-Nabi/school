<?php

namespace App\Filament\Resources\SalaryInvoices\Tables;

use App\Actions\Salary\AddSalaryDeductionAction;
use App\Actions\Salary\RemoveSalaryDeductionAction;
use App\Actions\Salary\SummarizeSalaryMonthAbsenceAction;
use App\Enums\InvoiceStatus;
use App\Enums\Permissions\SalaryPermission;
use App\Enums\SalaryDeductionReason;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\SalaryInvoice;
use App\Models\SalaryInvoiceDeduction;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SalaryInvoicesTable
{
    /**
     * One-off deductions need their own permission and only fit an invoice
     * nothing has been paid against yet.
     */
    public static function canManageDeductions(SalaryInvoice $record): bool
    {
        return (bool) auth()->user()?->can(SalaryPermission::MANAGE_SALARY_DEDUCTIONS->value)
            && ! $record->isLocked();
    }

    /**
     * An enum-bound Select can hand back the enum itself or its string value.
     */
    private static function reasonValue(mixed $state): ?string
    {
        return $state instanceof SalaryDeductionReason ? $state->value : $state;
    }

    private static function isOtherReason(mixed $state): bool
    {
        return self::reasonValue($state) === SalaryDeductionReason::Other->value;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withExists('payments')->with('profileable.user'))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(null)
            ->recordAction(ViewAction::class)
            ->columns([
                TextColumn::make('invoice_no')
                    ->label('Invoice No.')
                    ->searchable()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('profileable.user.name')
                    ->label('Name')
                    ->searchable()
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('profileable_type')
                    ->label('Type')
                    ->formatStateUsing(fn (string $state): string => $state === TeacherProfile::class ? 'Teacher' : 'Staff')
                    ->badge(),
                TextColumn::make('month')
                    ->formatStateUsing(fn (int $state): string => Carbon::create()->month($state)->format('M'))
                    ->alignCenter()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('year')
                    ->alignCenter()
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('net_amount')
                    ->label('Net Payable')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('status')
                    ->badge()
                    ->sortable(),
                IconColumn::make('is_manual')
                    ->label('Manual')
                    ->boolean()
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(InvoiceStatus::selectableOptions()),
                SelectFilter::make('profileable_type')
                    ->label('Type')
                    ->options([
                        TeacherProfile::class => 'Teacher',
                        StaffProfile::class => 'Staff',
                    ]),
                SelectFilter::make('year')
                    ->options(fn () => collect(range(now()->year - 1, now()->year + 1))
                        ->mapWithKeys(fn (int $y) => [$y => $y])),
            ])
            ->recordActions([
                ViewAction::make()
                    ->iconButton()
                    ->modalWidth('4xl')
                    ->modalHeading(fn (SalaryInvoice $record) => $record->invoice_no.' — Details')
                    ->schema([
                        Section::make('Invoice Info')
                            ->schema([
                                TextEntry::make('profileable.user.name')->label('Name')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('month')
                                    ->label('Period')
                                    ->formatStateUsing(fn (int $state, SalaryInvoice $record): string => Carbon::create()->month($state)->format('F').' '.$record->year)
                                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('gross_amount')->label('Gross')->money('BDT')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('deduction_amount')->label('Deduction')->money('BDT')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('net_amount')->label('Net Payable')->money('BDT')->weight('bold')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('status')->badge(),
                                TextEntry::make('total_paid')->label('Total Paid')->money('BDT')->color('success')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('due_amount')->label('Due Amount')->money('BDT')->color('danger')->visible(fn (SalaryInvoice $record) => $record->due_amount > 0)->extraAttributes(['class' => ResponsiveText::CLASSES]),
                            ])
                            ->columns(['default' => 2, 'sm' => 3]),

                        Section::make('Component Breakdown')
                            ->visible(fn (SalaryInvoice $record) => $record->components->isNotEmpty())
                            ->schema([
                                RepeatableEntry::make('components')
                                    ->hiddenLabel()
                                    ->schema([
                                        TextEntry::make('name')->label('Component')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                        TextEntry::make('type')->label('Type')->badge(),
                                        TextEntry::make('amount')->label('Amount')->money('BDT')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                    ])
                                    ->columns(3),
                            ]),

                        Section::make('Ad-hoc Deductions')
                            ->visible(fn (SalaryInvoice $record) => $record->deductions->isNotEmpty())
                            ->schema([
                                RepeatableEntry::make('deductions')
                                    ->hiddenLabel()
                                    ->schema([
                                        TextEntry::make('reason_type')->label('Type')->badge()->placeholder('—'),
                                        TextEntry::make('amount')->label('Amount')->money('BDT')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                        TextEntry::make('reason')->label('Note')->placeholder('—')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                        TextEntry::make('createdBy.name')->label('Added By')->placeholder('—')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                    ])
                                    ->columns(['default' => 2, 'sm' => 4]),
                            ]),

                        Section::make('Payment History')
                            ->visible(fn (SalaryInvoice $record) => $record->payments->isNotEmpty())
                            ->schema([
                                RepeatableEntry::make('payments')
                                    ->hiddenLabel()
                                    ->schema([
                                        TextEntry::make('amount_paid')->label('Amount')->money('BDT')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                        TextEntry::make('payment_date')->label('Date')->date()->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                        TextEntry::make('payment_method')->label('Method')->badge(),
                                        TextEntry::make('schoolAccount.name')->label('Account')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                    ])
                                    ->columns(4),
                            ]),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),

                Action::make('addDeduction')
                    ->label('Add Deduction')
                    ->icon('heroicon-o-minus-circle')
                    ->color('warning')
                    ->iconButton()
                    ->tooltip('Add Deduction')
                    ->visible(fn (SalaryInvoice $record): bool => self::canManageDeductions($record))
                    ->modalHeading(fn (SalaryInvoice $record): string => $record->invoice_no.' — Add Deduction')
                    ->modalWidth('lg')
                    ->schema([
                        TextEntry::make('absence_hint')
                            ->label('এ মাসের অনুপস্থিতি')
                            ->state(function (SalaryInvoice $record): string {
                                $summary = app(SummarizeSalaryMonthAbsenceAction::class)->handle($record->profileable, $record->month, $record->year);

                                return "অনুপস্থিত: {$summary['absent_days']} দিন · ছুটির সীমা পেরোনো: {$summary['over_limit_leave_days']} দিন";
                            })
                            ->helperText('শুধু তথ্যের জন্য — নিজে থেকে কিছু কাটা হয় না।'),
                        TextEntry::make('payable_hint')
                            ->label('বর্তমান প্রদেয় বেতন')
                            ->state(fn (SalaryInvoice $record): string => '৳ '.number_format((float) $record->net_amount, 2)),
                        Select::make('reason_type')
                            ->label('কারণ')
                            ->options(SalaryDeductionReason::class)
                            ->required()
                            ->live(),
                        TextInput::make('amount')
                            ->label('পরিমাণ (টাকা)')
                            ->numeric()
                            ->minValue(0.01)
                            ->maxValue(fn (SalaryInvoice $record): float => (float) $record->net_amount)
                            ->required(),
                        Textarea::make('reason')
                            ->label('মন্তব্য')
                            ->rows(2)
                            ->maxLength(255)
                            ->required(fn (Get $get): bool => self::isOtherReason($get('reason_type'))),
                    ])
                    ->action(function (SalaryInvoice $record, array $data): void {
                        app(AddSalaryDeductionAction::class)->handle(
                            $record,
                            SalaryDeductionReason::from(self::reasonValue($data['reason_type'])),
                            (float) $data['amount'],
                            $data['reason'] ?? null,
                            auth()->user(),
                        );

                        Notification::make()->title('কর্তন যোগ হয়েছে')->success()->send();
                    }),

                Action::make('removeDeduction')
                    ->label('Remove Deduction')
                    ->icon('heroicon-o-arrow-uturn-left')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Remove Deduction')
                    ->visible(fn (SalaryInvoice $record): bool => self::canManageDeductions($record) && $record->deductions()->exists())
                    ->modalHeading(fn (SalaryInvoice $record): string => $record->invoice_no.' — Remove Deduction')
                    ->modalWidth('lg')
                    ->schema([
                        Select::make('deduction_id')
                            ->label('কোন কর্তন বাদ দেবেন')
                            ->options(fn (SalaryInvoice $record): array => $record->deductions()->get()
                                ->mapWithKeys(fn (SalaryInvoiceDeduction $deduction): array => [
                                    $deduction->id => ($deduction->reason_type?->getLabel() ?? 'Deduction')
                                        .' — ৳ '.number_format((float) $deduction->amount, 2)
                                        .($deduction->reason ? " ({$deduction->reason})" : ''),
                                ])
                                ->all())
                            ->required(),
                    ])
                    ->action(function (SalaryInvoice $record, array $data): void {
                        app(RemoveSalaryDeductionAction::class)->handle(
                            $record->deductions()->findOrFail($data['deduction_id']),
                            auth()->user(),
                        );

                        Notification::make()->title('কর্তন বাদ দেওয়া হয়েছে')->success()->send();
                    }),

                Action::make('delete')
                    ->label('Delete')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->iconButton()
                    ->visible(fn (SalaryInvoice $record) => ! $record->isLocked())
                    ->requiresConfirmation()
                    ->modalDescription('এই invoice-টা মুছে ফেলা হবে। এটা ফিরিয়ে আনা যাবে না।')
                    ->action(function (SalaryInvoice $record): void {
                        try {
                            $record->delete();

                            Notification::make()
                                ->title('Invoice ডিলিট হয়েছে')
                                ->success()
                                ->send();
                        } catch (\RuntimeException $exception) {
                            Notification::make()
                                ->title('ডিলিট করা যায়নি')
                                ->body($exception->getMessage())
                                ->danger()
                                ->send();
                        }
                    }),
            ]);
    }
}
