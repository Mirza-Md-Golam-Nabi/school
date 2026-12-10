<?php

namespace App\Actions;

use App\Enums\LedgerPeriod;
use App\Filament\Pages\FeeWaiverReport;
use App\Models\Classes;
use App\Models\FeeType;
use App\Models\FeeWaiver;
use App\Models\Section;
use App\Models\StudentFeeInvoice;
use App\Models\User;
use App\Support\AcademicSession;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The waiver & discount report as a PDF or Excel file, for the same filters
 * the report page shows.
 *
 * @phpstan-import-type Filters from BuildFeeWaiverReportAction
 */
class ExportFeeWaiverReportAction
{
    use BuildsMpdfDocuments;

    public function __construct(private BuildFeeWaiverReportAction $report) {}

    /**
     * @param  Filters  $filters
     */
    public function pdf(array $filters): string
    {
        $mpdf = $this->makeMpdf('A4', 'L');

        $mpdf->WriteHTML(view('documents.fee-waiver-report', [
            'filterLabel' => $this->describeFilters($filters),
            'summary' => $this->report->summary($filters),
            'byClass' => $this->report->byClass($filters),
            'byFeeType' => $this->report->byFeeType($filters),
            'byGiver' => $this->report->byGiver($filters),
            'waivers' => $this->waiverRows($filters),
        ])->render());

        return $this->outputMpdfString($mpdf);
    }

    /**
     * Four sheets: Summary (with the class, fee type and given-by tables),
     * Waivers, Discounts and Defaults.
     *
     * @param  Filters  $filters
     */
    public function spreadsheet(array $filters): string
    {
        $spreadsheet = new Spreadsheet;

        $summarySheet = $spreadsheet->getActiveSheet()->setTitle('Summary');
        $summary = $this->report->summary($filters);
        $rows = [
            ['Waiver & Discount Report'],
            [$this->describeFilters($filters)],
            [],
            ['Discount', 'Waiver', 'Default', 'Total'],
            [$summary['discount'], $summary['waiver'], $summary['default'], $summary['total']],
            [],
        ];

        foreach (['By Class' => $this->report->byClass($filters), 'By Fee Type' => $this->report->byFeeType($filters)] as $title => $group) {
            $rows[] = [$title, 'Discount', 'Waiver', 'Default', 'Total'];

            foreach ($group as $row) {
                $rows[] = [$row['label'], $row['discount'], $row['waiver'], $row['default'], $row['total']];
            }

            $rows[] = [];
        }

        $rows[] = ['Given By', 'Count', 'Waiver'];

        foreach ($this->report->byGiver($filters) as $row) {
            $rows[] = [$row['label'], $row['count'], $row['waiver']];
        }

        $summarySheet->fromArray($rows);
        $summarySheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $this->finishSheet($summarySheet, 'E');

        $classNames = Classes::query()->pluck('name', 'id');

        $this->addSheet($spreadsheet, 'Waivers', ['Date', 'Student', 'Roll', 'Class', 'Fee Type', 'Fee Month', 'Amount', 'Reason', 'Given By', 'Source', 'Estimated'],
            $this->waiverRows($filters)->map(fn (FeeWaiver $waiver): array => [
                $waiver->given_at->format('Y-m-d'),
                $waiver->invoice?->student?->user?->name,
                $waiver->invoice?->student?->roll_no,
                $classNames[$waiver->report_class_id] ?? null,
                $waiver->invoice?->feeType?->name,
                FeeWaiverReport::invoicePeriod($waiver->invoice),
                (float) $waiver->amount,
                $waiver->reason,
                $waiver->givenBy?->name,
                $waiver->source?->getLabel(),
                $waiver->is_estimated ? 'Yes' : '',
            ]), 'G');

        $this->addSheet($spreadsheet, 'Discounts', ['Student', 'Roll', 'Class', 'Fee Type', 'Fee Month', 'Original', 'Discount'],
            $this->invoiceRows($this->report->invoiceQuery($filters)->where('invoices.discount_amount', '>', 0))
                ->map(fn (StudentFeeInvoice $invoice): array => [
                    $invoice->student?->user?->name,
                    $invoice->student?->roll_no,
                    $classNames[$invoice->report_class_id] ?? null,
                    $invoice->feeType?->name,
                    FeeWaiverReport::invoicePeriod($invoice),
                    (float) $invoice->original_amount,
                    (float) $invoice->discount_amount,
                ]), 'F:G');

        $this->addSheet($spreadsheet, 'Defaults', ['Student', 'Roll', 'Class', 'Fee Type', 'Fee Month', 'Default', 'Marked On', 'Marked By', 'Reason'],
            $this->invoiceRows($this->report->defaultQuery($filters))
                ->map(fn (StudentFeeInvoice $invoice): array => [
                    $invoice->student?->user?->name,
                    $invoice->student?->roll_no,
                    $classNames[$invoice->report_class_id] ?? null,
                    $invoice->feeType?->name,
                    FeeWaiverReport::invoicePeriod($invoice),
                    (float) $invoice->default_amount,
                    $invoice->defaulted_at?->format('Y-m-d'),
                    $invoice->defaultedBy?->name,
                    $invoice->default_reason,
                ]), 'F');

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'fee-waiver-report');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }

    /**
     * @param  Filters  $filters
     */
    public function fileName(array $filters, string $extension): string
    {
        return 'waiver-report-'.Str::slug($this->describeFilters($filters)).'.'.$extension;
    }

    /**
     * "Session 2026 | Class 6 | 1 Dec 2026 - 10 Dec 2026".
     *
     * @param  Filters  $filters
     */
    public function describeFilters(array $filters): string
    {
        return collect([
            filled($filters['year'] ?? null) ? 'Session '.AcademicSession::label((int) $filters['year']) : 'All Sessions',
            filled($filters['class_id'] ?? null) ? Classes::whereKey($filters['class_id'])->value('name') : null,
            filled($filters['section_id'] ?? null) ? 'Section '.Section::whereKey($filters['section_id'])->value('name') : null,
            filled($filters['fee_type_id'] ?? null) ? FeeType::whereKey($filters['fee_type_id'])->value('name') : null,
            filled($filters['given_by'] ?? null) ? 'Given by '.User::whereKey($filters['given_by'])->value('name') : null,
            ($filters['from'] ?? null) || ($filters['until'] ?? null) ? LedgerPeriod::rangeLabel([$filters['from'] ?? null, $filters['until'] ?? null]) : null,
        ])->filter()->implode(' | ');
    }

    /**
     * @param  Filters  $filters
     * @return Collection<int, FeeWaiver>
     */
    private function waiverRows(array $filters): Collection
    {
        return $this->report->waiverQuery($filters)
            ->select('fee_waivers.*')
            ->selectRaw(BuildFeeWaiverReportAction::CLASS_COLUMN.' as report_class_id')
            ->with([
                'invoice.student' => fn ($query) => $query->withTrashed()->with('user:id,name'),
                'invoice.feeType:id,name',
                'givenBy:id,name',
            ])
            ->orderBy('fee_waivers.given_at')
            ->orderBy('fee_waivers.id')
            ->get();
    }

    /**
     * @return Collection<int, StudentFeeInvoice>
     */
    private function invoiceRows($query): Collection
    {
        return $query
            ->select('invoices.*')
            ->selectRaw(BuildFeeWaiverReportAction::CLASS_COLUMN.' as report_class_id')
            ->with([
                'student' => fn ($query) => $query->withTrashed()->with('user:id,name'),
                'feeType:id,name',
                'defaultedBy:id,name',
            ])
            ->orderBy('invoices.year')
            ->orderByRaw('COALESCE(invoices.month, 13)')
            ->orderBy('invoices.id')
            ->get();
    }

    /**
     * @param  array<int, string>  $headings
     * @param  Collection<int, array<int, mixed>>  $rows
     */
    private function addSheet(Spreadsheet $spreadsheet, string $title, array $headings, Collection $rows, string $moneyColumns): void
    {
        $sheet = $spreadsheet->createSheet()->setTitle($title);
        $sheet->fromArray([$headings, ...$rows->all()]);
        $sheet->getStyle('1:1')->getFont()->setBold(true);

        $lastRow = $rows->count() + 1;
        [$firstColumn, $lastColumn] = array_pad(explode(':', $moneyColumns), 2, null);
        $lastColumn ??= $firstColumn;
        $sheet->getStyle("{$firstColumn}2:{$lastColumn}{$lastRow}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);

        $this->finishSheet($sheet, chr(ord('A') + count($headings) - 1));
    }

    private function finishSheet(Worksheet $sheet, string $lastColumn): void
    {
        foreach (range('A', $lastColumn) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }
    }
}
