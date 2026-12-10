<?php

namespace App\Filament\Pages;

use App\Actions\BuildAccountStatementAction;
use App\Actions\ExportAccountStatementAction;
use App\Enums\LedgerPeriod;
use App\Enums\Permissions\FeePermission;
use App\Enums\TransactionType;
use App\Filament\Resources\AccountTransactions\Tables\AccountTransactionsTable;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\AccountTransaction;
use App\Models\SchoolAccount;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;
use WeakMap;

/**
 * One account's cash book: opening balance, every entry in date order with
 * the balance after it, and the closing balance - downloadable as PDF or
 * Excel. Unlike the ledger's totals, opening balances and transfers are
 * shown here, since they are part of the account's own money.
 */
class AccountStatement extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.account-statement';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Fund Management';

    protected static ?string $navigationLabel = 'Account Statement';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'Account Statement';

    /** @var WeakMap<object, array{balances: array<int, float>, parties: array<int, string|null>}>|null */
    private static ?WeakMap $pageCache = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->can(FeePermission::VIEW_ACCOUNT_TRANSACTIONS->value) ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => AccountTransaction::query()
                ->when(! $this->selectedAccount(), fn (Builder $query) => $query->whereRaw('1 = 0')))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy('transaction_date')->orderBy('id'))
            ->columns([
                TextColumn::make('transaction_date')
                    ->label('Date')
                    ->date('d M Y')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('description')
                    ->description(fn (AccountTransaction $record): string => (string) $record->source_type?->getLabel())
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('party')
                    ->label('Party')
                    ->state(fn (AccountTransaction $record, Table $table): ?string => $this->pageData($table)['parties'][$record->id] ?? null)
                    ->placeholder('-')
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('received')
                    ->label('Received')
                    ->state(fn (AccountTransaction $record): ?float => $record->transaction_type === TransactionType::Income ? (float) $record->amount : null)
                    ->money('BDT')
                    ->placeholder('')
                    ->alignEnd()
                    ->color('success')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('paid')
                    ->label('Paid')
                    ->state(fn (AccountTransaction $record): ?float => $record->transaction_type === TransactionType::Expense ? (float) $record->amount : null)
                    ->money('BDT')
                    ->placeholder('')
                    ->alignEnd()
                    ->color('danger')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('balance')
                    ->label('Balance')
                    ->state(fn (AccountTransaction $record, Table $table): ?float => $this->pageData($table)['balances'][$record->id] ?? null)
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
            ])
            ->filters([
                SelectFilter::make('account_id')
                    ->label('Account')
                    ->options(fn () => SchoolAccount::orderBy('name')->pluck('name', 'id'))
                    ->default(fn (): ?int => SchoolAccount::orderBy('id')->value('id'))
                    ->selectablePlaceholder(false),
                AccountTransactionsTable::periodFilter(),
            ])
            ->filtersLayout(FiltersLayout::AboveContent)
            ->deferFilters(false)
            ->paginated([25, 50, 100])
            ->emptyStateHeading(fn (): string => $this->selectedAccount() ? 'এই সময়ে কোনো লেনদেন নেই' : 'একটা account বেছে নিন');
    }

    public function selectedAccount(): ?SchoolAccount
    {
        $accountId = $this->tableFilters['account_id']['value'] ?? null;

        return filled($accountId) ? SchoolAccount::find($accountId) : null;
    }

    /**
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public function selectedRange(): array
    {
        return LedgerPeriod::rangeFromState($this->tableFilters['transaction_date'] ?? null);
    }

    /**
     * @return array{opening: float, received: float, paid: float, closing: float}|null
     */
    public function getSummary(): ?array
    {
        $account = $this->selectedAccount();

        if (! $account) {
            return null;
        }

        [$from, $until] = $this->selectedRange();

        return app(BuildAccountStatementAction::class)->summary($account, $from, $until);
    }

    public function getRangeLabel(): string
    {
        return LedgerPeriod::rangeLabel($this->selectedRange());
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadPdf')
                ->label('PDF')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->disabled(fn (): bool => ! $this->selectedAccount())
                ->action(fn (): ?StreamedResponse => $this->download('pdf')),
            Action::make('downloadExcel')
                ->label('Excel')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->disabled(fn (): bool => ! $this->selectedAccount())
                ->action(fn (): ?StreamedResponse => $this->download('xlsx')),
        ];
    }

    private function download(string $format): ?StreamedResponse
    {
        $account = $this->selectedAccount();

        if (! $account) {
            return null;
        }

        [$from, $until] = $this->selectedRange();
        $export = app(ExportAccountStatementAction::class);

        $contents = $format === 'pdf'
            ? $export->pdf($account, $from, $until)
            : $export->spreadsheet($account, $from, $until);

        return response()->streamDownload(
            fn () => print ($contents),
            $export->fileName($account, $from, $until, $format),
            ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    /**
     * Running balances and party labels for the rows on the current page,
     * worked out once per page of records.
     *
     * @return array{balances: array<int, float>, parties: array<int, string|null>}
     */
    private function pageData(Table $table): array
    {
        $records = $table->getRecords();

        self::$pageCache ??= new WeakMap;

        if (isset(self::$pageCache[$records])) {
            return self::$pageCache[$records];
        }

        $entries = $records instanceof Collection ? $records : collect($records->items());
        $account = $this->selectedAccount();
        [$from, $until] = $this->selectedRange();

        return self::$pageCache[$records] = [
            'balances' => $account ? app(BuildAccountStatementAction::class)->pageBalances($account, $from, $until, $entries) : [],
            'parties' => AccountTransaction::resolvePartyLabels($entries),
        ];
    }
}
