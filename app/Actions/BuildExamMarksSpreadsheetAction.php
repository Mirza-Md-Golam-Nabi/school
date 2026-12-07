<?php

namespace App\Actions;

use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\StudentAttendanceMark;
use App\Models\StudentResult;
use App\Models\Subject;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * One subject's marks file of an exam, for ImportExamMarksFromSpreadsheetAction:
 * every student on the subject's list (as on the Enter Marks page) with the
 * marks saved so far, a hidden ID column to match them by, Yes / No
 * dropdowns for absence, and a hidden sheet naming the exam, subject and
 * class so a file can't be uploaded on the wrong page.
 */
class BuildExamMarksSpreadsheetAction
{
    /**
     * @param  Collection<int, mixed>  $students
     * @param  array{storage_subject_id: int, max: float}|null  $attendanceEntry
     * @return string xlsx contents
     */
    public function handle(Exam $exam, int $subjectId, int $classId, Collection $students, ?ExamSubjectConfig $config, bool $absenceIsPerPart, ?array $attendanceEntry): string
    {
        $columns = ImportExamMarksFromSpreadsheetAction::columnsFor($config, $absenceIsPerPart, $attendanceEntry);

        $results = StudentResult::where('exam_id', $exam->id)
            ->where('subject_id', $subjectId)
            ->get()
            ->keyBy('student_id');

        $attendanceMarks = $attendanceEntry
            ? StudentAttendanceMark::where('exam_id', $exam->id)->where('subject_id', $attendanceEntry['storage_subject_id'])->pluck('marks', 'student_id')
            : collect();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle(ImportExamMarksFromSpreadsheetAction::MARKS_SHEET);

        $rows = [['ID', 'Roll', 'Name', ...array_values($columns)]];

        foreach ($students as $student) {
            $result = $results->get($student->id);
            $row = [(string) $student->id, (string) $student->roll_no, (string) ($student->user?->name ?? '-')];

            foreach (array_keys($columns) as $key) {
                $row[] = match (true) {
                    $key === 'attendance_marks' => $this->number($attendanceMarks->get($student->id)),
                    str_starts_with($key, 'is_') => $result?->{$key} ? 'Yes' : 'No',
                    default => $this->number($result?->{$key}),
                };
            }

            $rows[] = $row;
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $cell = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                $isNumber = $rowIndex > 0 && $columnIndex > 2 && $value !== '' && is_numeric($value);

                $sheet->setCellValueExplicit($cell, $isNumber ? (float) $value : $value, $isNumber ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }

        $this->format($sheet, $columns, count($rows));
        $this->addInfoSheet($spreadsheet, $exam, $subjectId, $classId);

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'exam-marks');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $contents = file_get_contents($path);
        unlink($path);

        return $contents;
    }

    /**
     * "Half Yearly - Class 9 - Bangla 1st Paper - marks.xlsx"
     */
    public function fileName(Exam $exam, int $subjectId): string
    {
        $exam->loadMissing(['examType:id,name', 'class:id,name']);

        $name = implode(' - ', array_filter([
            $exam->examType?->name,
            $exam->class?->name,
            Subject::withTrashed()->whereKey($subjectId)->value('name'),
            'marks',
        ]));

        return str_replace(['/', '\\'], '-', $name).'.xlsx';
    }

    private function number(mixed $value): string
    {
        return $value === null ? '' : (string) ((float) $value + 0);
    }

    /**
     * @param  array<string, string>  $columns
     */
    private function format(Worksheet $sheet, array $columns, int $rowCount): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex(3 + count($columns));

        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $sheet->freezePane('D2');
        $sheet->getColumnDimension('A')->setVisible(false);

        // Roll and name are for reading only.
        $sheet->getStyle("B1:C{$rowCount}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');

        foreach (array_keys($columns) as $index => $key) {
            $column = Coordinate::stringFromColumnIndex($index + 4);
            $sheet->getColumnDimension($column)->setWidth(16);

            if (! str_starts_with($key, 'is_') || $rowCount < 2) {
                continue;
            }

            $validation = new DataValidation;
            $validation->setType(DataValidation::TYPE_LIST)
                ->setErrorStyle(DataValidation::STYLE_STOP)
                ->setAllowBlank(true)
                ->setShowDropDown(true)
                ->setShowErrorMessage(true)
                ->setErrorTitle('ভুল মান')
                ->setError('Yes অথবা No বেছে নিন।')
                ->setFormula1('"Yes,No"');

            $sheet->setDataValidation("{$column}2:{$column}{$rowCount}", $validation);
        }

        $sheet->getColumnDimension('B')->setWidth(8);
        $sheet->getColumnDimension('C')->setAutoSize(true);
    }

    private function addInfoSheet(Spreadsheet $spreadsheet, Exam $exam, int $subjectId, int $classId): void
    {
        $info = $spreadsheet->createSheet()->setTitle(ImportExamMarksFromSpreadsheetAction::INFO_SHEET);
        $info->fromArray([[$exam->id, $subjectId, $classId]]);
        $info->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
    }
}
