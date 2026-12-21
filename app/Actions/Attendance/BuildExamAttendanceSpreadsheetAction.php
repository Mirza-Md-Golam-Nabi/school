<?php

namespace App\Actions\Attendance;

use App\Models\Exam;
use App\Models\Section;
use App\Models\StudentProfile;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * The Attendance Totals page's file, for ImportExamAttendanceFromSpreadsheetAction:
 * the exam's working days on top, then one row per student with the value
 * the page shows (the written total, else the device count), the attendance
 * marks when the result rule takes one number for every subject, a hidden ID
 * column to match students by, and a hidden sheet naming the exam and class
 * so a file can't be uploaded for another exam.
 */
class BuildExamAttendanceSpreadsheetAction
{
    /**
     * @param  Collection<int, StudentProfile>  $students
     * @param  array<int|string, int|string|null>  $presentDays  keyed by student id, as on the page
     * @param  array<int|string, int|float|string|null>  $attendanceMarks  keyed by student id
     * @param  float|null  $attendanceMarksMax  null when the exam takes no hand-written attendance marks
     * @return string xlsx contents
     */
    public function handle(Exam $exam, Collection $students, int|string|null $workingDays, array $presentDays, array $attendanceMarks, ?float $attendanceMarksMax): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle(ImportExamAttendanceFromSpreadsheetAction::SHEET);

        $sectionNames = Section::query()
            ->whereIn('id', $students->pluck('current_section_id')->filter()->unique())
            ->pluck('name', 'id');

        $headers = ['ID', 'Roll', 'Name', 'Section', ImportExamAttendanceFromSpreadsheetAction::PRESENT_DAYS_HEADER];

        if ($attendanceMarksMax !== null) {
            $headers[] = ImportExamAttendanceFromSpreadsheetAction::ATTENDANCE_MARKS_HEADER.' (/ '.($attendanceMarksMax + 0).')';
        }

        $this->setCell($sheet, 'B1', ImportExamAttendanceFromSpreadsheetAction::WORKING_DAYS_LABEL);
        $this->setCell($sheet, ImportExamAttendanceFromSpreadsheetAction::WORKING_DAYS_CELL, $this->number($workingDays));

        $headerRow = ImportExamAttendanceFromSpreadsheetAction::HEADER_ROW;
        $sheet->fromArray($headers, null, "A{$headerRow}");

        $rowNumber = $headerRow;

        foreach ($students as $student) {
            $rowNumber++;

            $row = [
                (string) $student->id,
                (string) $student->roll_no,
                (string) ($student->user?->name ?? '-'),
                (string) ($sectionNames->get($student->current_section_id) ?? '-'),
                $this->number($presentDays[$student->id] ?? null),
            ];

            if ($attendanceMarksMax !== null) {
                $row[] = $this->number($attendanceMarks[$student->id] ?? null);
            }

            foreach ($row as $index => $value) {
                $this->setCell($sheet, Coordinate::stringFromColumnIndex($index + 1).$rowNumber, $value, numeric: $index >= 4);
            }
        }

        $this->format($sheet, count($headers), $rowNumber);

        $info = $spreadsheet->createSheet()->setTitle(ImportExamAttendanceFromSpreadsheetAction::INFO_SHEET);
        $info->fromArray([[$exam->id, $exam->class_id]]);
        $info->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'exam-attendance');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $contents = file_get_contents($path);
        unlink($path);

        return $contents;
    }

    /**
     * "Half Yearly - Class 9 - attendance.xlsx", with the section's name
     * before "attendance" when the file holds one section only.
     */
    public function fileName(Exam $exam, ?string $sectionName = null): string
    {
        $exam->loadMissing(['examType:id,name', 'class:id,name']);

        $name = implode(' - ', array_filter([
            $exam->examType?->name,
            $exam->class?->name,
            $sectionName,
            'attendance',
        ]));

        return str_replace(['/', '\\'], '-', $name).'.xlsx';
    }

    private function setCell(Worksheet $sheet, string $cell, string $value, bool $numeric = true): void
    {
        $isNumber = $numeric && $value !== '' && is_numeric($value);

        $sheet->setCellValueExplicit($cell, $isNumber ? (float) $value : $value, $isNumber ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
    }

    private function number(mixed $value): string
    {
        return $value === null || $value === '' || ! is_numeric($value) ? '' : (string) ((float) $value + 0);
    }

    private function format(Worksheet $sheet, int $columnCount, int $lastRow): void
    {
        $headerRow = ImportExamAttendanceFromSpreadsheetAction::HEADER_ROW;
        $lastColumn = Coordinate::stringFromColumnIndex($columnCount);

        $sheet->getStyle('B1')->getFont()->setBold(true);
        $sheet->mergeCells('B1:D1');
        $sheet->getStyle(ImportExamAttendanceFromSpreadsheetAction::WORKING_DAYS_CELL)
            ->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('FEF3C7');

        $sheet->getStyle("A{$headerRow}:{$lastColumn}{$headerRow}")->getFont()->setBold(true);
        $sheet->freezePane('E'.($headerRow + 1));
        $sheet->getColumnDimension('A')->setVisible(false);

        // Roll, name and section are for reading only.
        $sheet->getStyle("B{$headerRow}:D{$lastRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');

        $sheet->getColumnDimension('B')->setWidth(8);
        $sheet->getColumnDimension('C')->setAutoSize(true);
        $sheet->getColumnDimension('D')->setWidth(12);
        $sheet->getColumnDimension('E')->setWidth(16);
        $sheet->getColumnDimension('F')->setWidth(22);
    }
}
