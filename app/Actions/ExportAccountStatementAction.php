<?php

namespace App\Actions;

use App\Enums\LedgerPeriod;
use App\Models\SchoolAccount;
use App\Support\Concerns\BuildsMpdfDocuments;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The Account Statement as a downloadable PDF or Excel file.
 */
class ExportAccountStatementAction
{
    use BuildsMpdfDocuments;

    public function __construct(private BuildAccountStatementAction $buildStatement) {}

    public function pdf(SchoolAccount $account, ?Carbon $from, ?Carbon $until): string
    {
        $mpdf = $this->makeMpdf();

        $mpdf->WriteHTML(view('documents.account-statement', [
            'account' => $account,
            'rangeLabel' => LedgerPeriod::rangeLabel([$from, $until]),
            'summary' => $this->buildStatement->summary($account, $from, $until),
            'rows' => $this->buildStatement->rows($account, $from, $until),
        ])->render());

        return $this->outputMpdfString($mpdf);
    }

    public function spreadsheet(SchoolAccount $account, ?Carbon $from, ?Carbon $until): string
    {
        $summary = $this->buildStatement->summary($account, $from, $until);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Statement');

        $sheet->fromArray([
            ['Account Statement'],
            ['Account', $account->name],
            ['Period', LedgerPeriod::rangeLabel([$from, $until])],
            [],
            ['Date', 'Description', 'Source', 'Party', 'Received', 'Paid', 'Balance'],
            ['', 'Opening Balance', '', '', null, null, $summary['opening']],
        ]);

        $rowNumber = 7;

        foreach ($this->buildStatement->rows($account, $from, $until) as $row) {
            $sheet->fromArray([[
                $row['entry']->transaction_date->format('Y-m-d'),
                $row['entry']->description,
                $row['entry']->source_type?->getLabel(),
                $row['party'],
                $row['received'] > 0 ? $row['received'] : null,
                $row['paid'] > 0 ? $row['paid'] : null,
                $row['balance'],
            ]], null, "A{$rowNumber}");

            $rowNumber++;
        }

        $sheet->fromArray([['', 'Total / Closing Balance', '', '', $summary['received'], $summary['paid'], $summary['closing']]], null, "A{$rowNumber}");

        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle('A5:G5')->getFont()->setBold(true);
        $sheet->getStyle('A6:G6')->getFont()->setBold(true);
        $sheet->getStyle("A{$rowNumber}:G{$rowNumber}")->getFont()->setBold(true);
        $sheet->getStyle("E6:G{$rowNumber}")->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_NUMBER_COMMA_SEPARATED1);

        foreach (range('A', 'G') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $path = tempnam(sys_get_temp_dir(), 'account-statement-');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $contents = (string) file_get_contents($path);
        unlink($path);

        return $contents;
    }

    public function fileName(SchoolAccount $account, ?Carbon $from, ?Carbon $until, string $extension): string
    {
        $range = $from || $until
            ? ($from?->format('Y-m-d') ?? 'start').'-to-'.($until?->format('Y-m-d') ?? 'today')
            : 'all-time';

        return 'account-statement-'.Str::slug($account->name).'-'.$range.'.'.$extension;
    }
}
