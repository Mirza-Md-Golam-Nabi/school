<?php

namespace App\Filament\Teacher\Resources\FeePayments\Tables;

use App\Enums\PaymentMethod;
use App\Filament\Resources\FeePayments\Actions\FeePaymentSlipActions;
use App\Filament\Teacher\Resources\FeePayments\FeePaymentResource;
use App\Models\FeePayment;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class FeePaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('payment_date', 'desc')
            ->columns([
                TextColumn::make('receipt_no')
                    ->label('Receipt')
                    ->searchable(),
                TextColumn::make('student.user.name')
                    ->label('Student')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('invoice.feeType.name')
                    ->label('Fee Type'),
                TextColumn::make('amount_paid')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold'),
                TextColumn::make('waiver_amount')
                    ->label('Discount')
                    ->alignEnd()
                    ->color('warning')
                    ->formatStateUsing(fn (?string $state): string => (float) $state > 0 ? '৳'.number_format((float) $state, 2) : '-')
                    ->toggleable(),
                TextColumn::make('payment_method')
                    ->badge(),
                TextColumn::make('payment_date')
                    ->date()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('payment_method')
                    ->options(PaymentMethod::class),
            ])
            ->recordActions([
                FeePaymentSlipActions::row(),
                EditAction::make()
                    ->iconButton()
                    ->visible(fn (FeePayment $record): bool => FeePaymentResource::canEdit($record)),
                DeleteAction::make()
                    ->iconButton()
                    ->visible(fn (FeePayment $record): bool => FeePaymentResource::canDelete($record)),
            ]);
    }
}
