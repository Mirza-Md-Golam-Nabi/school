<?php

namespace App\Filament\Resources\AccountTransactions\Tables;

use App\Enums\LedgerPeriod;
use App\Enums\TransactionSource;
use App\Enums\TransactionType;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\AccountTransaction;
use App\Models\SchoolAccount;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use WeakMap;

class AccountTransactionsTable
{
    /** @var WeakMap<object, array<int, string|null>>|null */
    private static ?WeakMap $partyLabels = null;

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('transaction_date', 'desc')
            ->recordUrl(null)
            ->recordAction(ViewAction::class)
            ->columns([
                TextColumn::make('transaction_date')
                    ->date()
                    ->sortable()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('account.name')
                    ->label('Account')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('transaction_type')
                    ->label('Type')
                    ->badge(),
                TextColumn::make('source_type')
                    ->label('Source')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('party')
                    ->label('Party')
                    ->state(fn (AccountTransaction $record, Table $table): ?string => self::partyLabel($record, $table))
                    ->description(fn (AccountTransaction $record): string => $record->partyRoleLabel())
                    ->placeholder('-')
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('description')
                    ->searchable()
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('amount')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('createdBy.name')
                    ->label('Created By')
                    ->toggleable(isToggledHiddenByDefault: true)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
            ])
            ->filters([
                self::periodFilter(),
                SelectFilter::make('account_id')
                    ->label('Account')
                    ->options(fn () => SchoolAccount::pluck('name', 'id')),
                SelectFilter::make('transaction_type')
                    ->label('Type')
                    ->options(TransactionType::class)
                    // Income / Expense means money earned or spent - opening
                    // balances and transfers between accounts are left out,
                    // the same way the totals above leave them out.
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, string $type): Builder => $query->where('transaction_type', $type)->incomeOrExpenseOnly(),
                    )),
                SelectFilter::make('source_type')
                    ->label('Source')
                    ->options(TransactionSource::class),
            ])
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->deferFilters(false)
            ->recordActions([
                ViewAction::make()
                    ->iconButton()
                    ->modalHeading('Transaction Details')
                    ->schema([
                        Section::make('Details')
                            ->schema([
                                TextEntry::make('account.name')->label('Account')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('transaction_type')->label('Type')->badge(),
                                TextEntry::make('source_type')->label('Source')->badge()->color('gray'),
                                TextEntry::make('party')
                                    ->label(fn (AccountTransaction $record): string => $record->partyRoleLabel())
                                    ->state(fn (AccountTransaction $record): ?string => $record->resolvePartyLabel())
                                    ->placeholder('-')
                                    ->icon('heroicon-o-user')
                                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('amount')->money('BDT')->weight('bold')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('transaction_date')->label('Date')->date()->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('description')->columnSpanFull()->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('createdBy.name')->label('Created By')->placeholder('-')->extraAttributes(['class' => ResponsiveText::CLASSES]),
                                TextEntry::make('created_at')->label('Created At')->dateTime()->extraAttributes(['class' => ResponsiveText::CLASSES]),
                            ])
                            ->columns(['default' => 2, 'sm' => 3]),
                    ])
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ]);
    }

    /**
     * Today / This Month / Last Month / This Year / All Time, or Custom dates.
     * The ledger starts on This Month; the Fund Transactions list, which
     * shares this filter, starts on All Time.
     */
    public static function periodFilter(string $column = 'transaction_date', LedgerPeriod $default = LedgerPeriod::ThisMonth, string $name = 'transaction_date'): Filter
    {
        return Filter::make($name)
            ->label('Period')
            ->schema([
                Select::make('period')
                    ->label('Period')
                    ->options(collect(LedgerPeriod::cases())->mapWithKeys(fn (LedgerPeriod $period): array => [$period->value => $period->getLabel()])->all())
                    ->default($default->value)
                    ->selectablePlaceholder(false)
                    ->native(false)
                    ->live(),
                DatePicker::make('from')
                    ->visible(fn (Get $get): bool => $get('period') === LedgerPeriod::Custom->value),
                DatePicker::make('until')
                    ->visible(fn (Get $get): bool => $get('period') === LedgerPeriod::Custom->value),
            ])
            ->columns(['default' => 1, 'sm' => 3])
            ->columnSpan(['default' => 'full', 'lg' => 2])
            ->query(function (Builder $query, array $data) use ($column, $default): Builder {
                [$from, $until] = LedgerPeriod::rangeFromState($data, $default);

                return $query
                    ->when($from, fn (Builder $query, Carbon $date): Builder => $query->where($column, '>=', $date->toDateString()))
                    ->when($until, fn (Builder $query, Carbon $date): Builder => $query->where($column, '<', $date->copy()->addDay()->toDateString()));
            })
            ->indicateUsing(fn (array $data): string => 'Period: '.LedgerPeriod::rangeLabel(LedgerPeriod::rangeFromState($data, $default)));
    }

    /**
     * The party label of one row, resolved together with every other row on
     * the current page (see AccountTransaction::resolvePartyLabels()) and
     * remembered for as long as that page of records is alive.
     */
    private static function partyLabel(AccountTransaction $record, Table $table): ?string
    {
        $records = $table->getRecords();

        self::$partyLabels ??= new WeakMap;

        self::$partyLabels[$records] ??= AccountTransaction::resolvePartyLabels(
            $records instanceof Collection ? $records : $records->items()
        );

        $labels = self::$partyLabels[$records];

        return array_key_exists($record->getKey(), $labels)
            ? $labels[$record->getKey()]
            : $record->resolvePartyLabel();
    }
}
