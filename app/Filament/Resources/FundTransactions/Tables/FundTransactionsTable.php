<?php

namespace App\Filament\Resources\FundTransactions\Tables;

use App\Enums\LedgerPeriod;
use App\Enums\TransactionType;
use App\Filament\Resources\AccountTransactions\Tables\AccountTransactionsTable;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\FundTransaction;
use App\Models\SchoolAccount;
use App\Models\TransactionCategory;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Query\Builder as QueryBuilder;

class FundTransactionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('transaction_date', 'desc')
            ->columns([
                TextColumn::make('title')
                    ->searchable(['title', 'party_name', 'description'])
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('category.name')
                    ->label('Category')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('type')
                    ->badge(),
                TextColumn::make('amount')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold')
                    // Income and expense are added up separately - one total
                    // of both together would mean nothing.
                    ->summarize([
                        Sum::make('income_total')
                            ->label('Income')
                            ->money('BDT')
                            ->query(fn (QueryBuilder $query): QueryBuilder => $query->where('type', TransactionType::Income->value)),
                        Sum::make('expense_total')
                            ->label('Expense')
                            ->money('BDT')
                            ->query(fn (QueryBuilder $query): QueryBuilder => $query->where('type', TransactionType::Expense->value)),
                    ])
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('schoolAccount.name')
                    ->label('Account')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('party_name')
                    ->label('Vendor / Donor')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('transaction_date')
                    ->date()
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('createdBy.name')
                    ->label('Created By')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
            ])
            ->filters([
                AccountTransactionsTable::periodFilter(default: LedgerPeriod::AllTime),
                SelectFilter::make('type')
                    ->options(TransactionType::class),
                SelectFilter::make('transaction_category_id')
                    ->label('Category')
                    ->options(fn () => TransactionCategory::pluck('name', 'id')),
                SelectFilter::make('school_account_id')
                    ->label('Account')
                    ->options(fn () => SchoolAccount::pluck('name', 'id')),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->deferFilters(false)
            ->recordActions([
                Action::make('viewAttachment')
                    ->label('Attachment')
                    ->icon('heroicon-o-paper-clip')
                    ->iconButton()
                    ->visible(fn (FundTransaction $record): bool => filled($record->attachment_path))
                    ->url(fn (FundTransaction $record): string => route('fund-transactions.attachment', $record))
                    ->openUrlInNewTab(),
                EditAction::make()->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
