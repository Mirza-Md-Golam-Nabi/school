<?php

namespace App\Filament\Resources\AccountTransfers\Tables;

use App\Enums\LedgerPeriod;
use App\Filament\Resources\AccountTransactions\Tables\AccountTransactionsTable;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\SchoolAccount;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class AccountTransfersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('transfer_date', 'desc')
            ->modifyQueryUsing(fn ($query) => $query->with(['fromAccount:id,name', 'toAccount:id,name', 'createdBy:id,name']))
            ->columns([
                TextColumn::make('transfer_date')
                    ->label('Date')
                    ->date()
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('fromAccount.name')
                    ->label('From')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('toAccount.name')
                    ->label('To')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('amount')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('note')
                    ->placeholder('-')
                    ->searchable()
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('createdBy.name')
                    ->label('Created By')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
            ])
            ->filters([
                AccountTransactionsTable::periodFilter('transfer_date', LedgerPeriod::AllTime),
                SelectFilter::make('from_account_id')
                    ->label('From')
                    ->options(fn () => SchoolAccount::pluck('name', 'id')),
                SelectFilter::make('to_account_id')
                    ->label('To')
                    ->options(fn () => SchoolAccount::pluck('name', 'id')),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->deferFilters(false)
            ->recordActions([
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
