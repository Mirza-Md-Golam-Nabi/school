<?php

namespace App\Filament\Pages;

use App\Actions\BuildFeeWaiverReportAction;
use App\Actions\ExportFeeWaiverReportAction;
use App\Enums\LedgerPeriod;
use App\Enums\Permissions\FeePermission;
use App\Filament\Resources\AccountTransactions\Tables\AccountTransactionsTable;
use App\Filament\Resources\Concerns\ResponsiveText;
use App\Models\Classes;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\Section;
use App\Models\StudentFeeInvoice;
use App\Models\User;
use App\Support\AcademicSession;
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
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * Waiver & discount report: how much fee was let go - assigned discounts,
 * one-off waivers and defaults - by class, by fee type and by who gave the
 * waiver, with every waiver listed. The table's filters drive the whole
 * page, the summaries and the downloads included.
 */
class FeeWaiverReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.fee-waiver-report';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedReceiptPercent;

    protected static string|UnitEnum|null $navigationGroup = 'Fee & Finance';

    protected static ?string $navigationLabel = 'Waiver Report';

    protected static ?int $navigationSort = 9;

    protected static ?string $title = 'Waiver & Discount Report';

    public static function canAccess(): bool
    {
        return auth()->user()?->can(FeePermission::VIEW_STUDENT_FEE_INVOICES->value) ?? false;
    }

    public function table(Table $table): Table
    {
        $classNames = Classes::query()->pluck('name', 'id');

        return $table
            ->query(fn (): Builder => app(BuildFeeWaiverReportAction::class)
                ->waiverQuery($this->reportFilters())
                ->select('fee_waivers.*')
                ->selectRaw(BuildFeeWaiverReportAction::CLASS_COLUMN.' as report_class_id')
                ->with([
                    'invoice.student' => fn ($query) => $query->withTrashed()->with('user:id,name'),
                    'invoice.feeType:id,name',
                    'givenBy:id,name',
                ]))
            ->defaultSort('given_at', 'desc')
            ->columns([
                TextColumn::make('given_at')
                    ->label('Date')
                    ->date('d M Y')
                    ->sortable()
                    ->description(fn (FeeWaiver $record): ?string => $record->is_estimated ? 'আনুমানিক' : null)
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('student')
                    ->label('Student')
                    ->state(fn (FeeWaiver $record): string => ($record->invoice?->student?->user?->name ?? '-').' (Roll: '.($record->invoice?->student?->roll_no ?? '-').')')
                    ->description(fn (FeeWaiver $record): string => $classNames[$record->report_class_id] ?? '-')
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('fee')
                    ->label('Fee')
                    ->state(fn (FeeWaiver $record): string => $record->invoice?->feeType?->name ?? '-')
                    ->description(fn (FeeWaiver $record): string => self::invoicePeriod($record->invoice))
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('amount')
                    ->money('BDT')
                    ->alignEnd()
                    ->weight('semibold')
                    ->sortable()
                    ->color(fn (FeeWaiver $record): string => (float) $record->amount < 0 ? 'danger' : 'gray')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('reason')
                    ->placeholder('-')
                    ->wrap()
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('givenBy.name')
                    ->label('Given By')
                    ->placeholder('-')
                    ->extraAttributes(['class' => ResponsiveText::CLASSES]),
                TextColumn::make('source')
                    ->badge()
                    ->color('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('year')
                    ->label('Session')
                    ->options(fn (): array => AcademicSession::optionsFor())
                    ->default(fn (): int => AcademicSession::currentYearFor())
                    ->query(fn (Builder $query): Builder => $query),
                SelectFilter::make('class_id')
                    ->label('Class')
                    ->options(fn (): array => Classes::query()->orderBy('order')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query): Builder => $query),
                SelectFilter::make('section_id')
                    ->label('Section')
                    ->options(fn (): array => Section::query()
                        ->with('class:id,name')
                        ->when($this->tableFilters['class_id']['value'] ?? null, fn (Builder $query, $classId) => $query->where('class_id', $classId))
                        ->get()
                        ->mapWithKeys(fn (Section $section): array => [$section->id => ($section->class?->name ?? '-').' - '.$section->name])
                        ->all())
                    ->query(fn (Builder $query): Builder => $query),
                SelectFilter::make('fee_type_id')
                    ->label('Fee Type')
                    ->options(fn (): array => FeeType::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query): Builder => $query),
                SelectFilter::make('given_by')
                    ->label('Given By')
                    ->options(fn (): array => User::query()
                        ->whereIn('id', FeeWaiver::query()->whereNotNull('given_by')->select('given_by'))
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->query(fn (Builder $query): Builder => $query),
                AccountTransactionsTable::periodFilter('fee_waivers.given_at', LedgerPeriod::AllTime, 'given_at')
                    ->label('Date Given')
                    ->query(fn (Builder $query): Builder => $query),
            ])
            // The filter form is shown at the top of the page (it drives the
            // summaries too), so the table keeps only its indicators.
            ->filtersLayout(FiltersLayout::Dropdown)
            ->filtersTriggerAction(fn (Action $action): Action => $action->hidden())
            ->filtersFormColumns(['default' => 1, 'sm' => 2, 'lg' => 4])
            ->deferFilters(false)
            ->paginated([25, 50, 100])
            ->emptyStateHeading('কোনো মওকুফ নেই')
            ->emptyStateDescription('এই filter-এ কোনো মওকুফ দেওয়া হয়নি।');
    }

    /**
     * The table's filter state, read once for the summaries, the list and
     * the downloads.
     *
     * @return array{year: ?int, class_id: ?int, section_id: ?int, fee_type_id: ?int, given_by: ?int, from: ?Carbon, until: ?Carbon}
     */
    public function reportFilters(): array
    {
        $value = fn (string $name): ?int => filled($this->tableFilters[$name]['value'] ?? null) ? (int) $this->tableFilters[$name]['value'] : null;
        [$from, $until] = LedgerPeriod::rangeFromState($this->tableFilters['given_at'] ?? null, LedgerPeriod::AllTime);

        return [
            'year' => $value('year'),
            'class_id' => $value('class_id'),
            'section_id' => $value('section_id'),
            'fee_type_id' => $value('fee_type_id'),
            'given_by' => $value('given_by'),
            'from' => $from,
            'until' => $until,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $report = app(BuildFeeWaiverReportAction::class);
        $filters = $this->reportFilters();

        return [
            'summary' => $report->summary($filters),
            'byClass' => $report->byClass($filters),
            'byFeeType' => $report->byFeeType($filters),
            'byGiver' => $report->byGiver($filters),
            'hasMissingWaivers' => StudentFeeInvoice::query()->where('waiver_amount', '>', 0)->whereDoesntHave('feeWaivers')->exists(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadPdf')
                ->label('PDF')
                ->icon(Heroicon::OutlinedDocumentArrowDown)
                ->action(fn (): StreamedResponse => $this->download('pdf')),
            Action::make('downloadExcel')
                ->label('Excel')
                ->icon(Heroicon::OutlinedTableCells)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->download('xlsx')),
        ];
    }

    private function download(string $format): StreamedResponse
    {
        $export = app(ExportFeeWaiverReportAction::class);
        $filters = $this->reportFilters();

        $contents = $format === 'pdf' ? $export->pdf($filters) : $export->spreadsheet($filters);

        return response()->streamDownload(
            fn () => print ($contents),
            $export->fileName($filters, $format),
            ['Content-Type' => $format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }

    public static function invoicePeriod(?StudentFeeInvoice $invoice): string
    {
        if (! $invoice) {
            return '-';
        }

        return $invoice->month
            ? Carbon::create($invoice->year, $invoice->month, 1)->format('M Y')
            : (string) $invoice->year;
    }
}
