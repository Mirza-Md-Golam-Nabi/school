<?php

namespace App\Actions;

use App\Models\Exam;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * An exam's marks file with all its subjects side by side, for
 * ImportExamAllSubjectsMarksAction: ID (hidden) / Roll / Name, then for each
 * subject its parts (CQ / MCQ / Practical) and absence under the subject's
 * name. A student's cells of a subject they do not take are greyed. A
 * hidden sheet names the exam and class and the field of every column.
 */
class BuildExamAllSubjectsMarksSpreadsheetAction
{
    private const GREY = 'D1D5DB';

    /**
     * @param  list<int>  $subjectIds  the subjects the user may enter marks of
     * @return string xlsx contents
     */
    public function handle(Exam $exam, array $subjectIds): string
    {
        $subjects = ImportExamAllSubjectsMarksAction::subjectsFor($exam, $subjectIds);
        ['students' => $students, 'eligible' => $eligible] = ImportExamAllSubjectsMarksAction::studentsFor($exam, $subjects);

        // subject_id → student_id → saved result
        $results = StudentResult::where('exam_id', $exam->id)
            ->whereIn('subject_id', array_column($subjects, 'subject_id'))
            ->get()
            ->groupBy('subject_id')
            ->map(fn (Collection $subjectResults): Collection => $subjectResults->keyBy('student_id'));

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle(ImportExamMarksFromSpreadsheetAction::MARKS_SHEET);

        foreach (['ID', 'Roll', 'Name'] as $index => $header) {
            $column = Coordinate::stringFromColumnIndex($index + 1);
            $sheet->setCellValueExplicit("{$column}1", $header, DataType::TYPE_STRING);
            $sheet->mergeCells("{$column}1:{$column}2");
        }

        $rowNumber = ImportExamAllSubjectsMarksAction::FIRST_DATA_ROW;

        foreach ($students as $student) {
            $sheet->setCellValueExplicit("A{$rowNumber}", (string) $student->id, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("B{$rowNumber}", (string) $student->roll_no, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit("C{$rowNumber}", (string) ($student->user?->name ?? '-'), DataType::TYPE_STRING);
            $rowNumber++;
        }

        $columnIndex = 4;
        $keys = [];
        $lastRow = ImportExamAllSubjectsMarksAction::FIRST_DATA_ROW + $students->count() - 1;

        foreach ($subjects as $subject) {
            $firstColumn = Coordinate::stringFromColumnIndex($columnIndex);
            $sheet->setCellValueExplicit("{$firstColumn}1", $subject['name'], DataType::TYPE_STRING);

            foreach ($subject['columns'] as $field => $header) {
                $column = Coordinate::stringFromColumnIndex($columnIndex);
                $keys[] = ImportExamAllSubjectsMarksAction::columnKey($subject['subject_id'], $field);
                $sheet->setCellValueExplicit("{$column}2", $header, DataType::TYPE_STRING);
                $sheet->getColumnDimension($column)->setWidth(14);

                $this->fillColumn($sheet, $column, $field, $subject, $students, $eligible, $results->get($subject['subject_id']));

                if (ImportExamMarksFromSpreadsheetAction::isYesNoColumn($field) && $students->isNotEmpty()) {
                    $this->addYesNoDropdown($sheet, "{$column}".ImportExamAllSubjectsMarksAction::FIRST_DATA_ROW.":{$column}{$lastRow}");
                }

                $columnIndex++;
            }

            $lastColumn = Coordinate::stringFromColumnIndex($columnIndex - 1);

            if ($firstColumn !== $lastColumn) {
                $sheet->mergeCells("{$firstColumn}1:{$lastColumn}1");
            }

            // A line between subjects.
            $sheet->getStyle("{$lastColumn}1:{$lastColumn}".max($lastRow, 2))->getBorders()->getRight()->setBorderStyle(Border::BORDER_MEDIUM);
        }

        $this->format($sheet, $columnIndex - 1, max($lastRow, 2));
        $this->addInfoSheet($spreadsheet, $exam, $keys);

        $spreadsheet->setActiveSheetIndex(0);

        $path = tempnam(sys_get_temp_dir(), 'exam-marks-all');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $contents = file_get_contents($path);
        unlink($path);

        return $contents;
    }

    /**
     * "Half Yearly - Class 9 - All Subjects - marks.xlsx"
     */
    public function fileName(Exam $exam): string
    {
        $exam->loadMissing(['examType:id,name', 'class:id,name']);

        $name = implode(' - ', array_filter([
            $exam->examType?->name,
            $exam->class?->name,
            'All Subjects',
            'marks',
        ]));

        return str_replace(['/', '\\'], '-', $name).'.xlsx';
    }

    /**
     * One column's cells: the student's saved value, or a greyed blank where
     * the student does not take the subject.
     *
     * @param  array{subject_id: int}  $subject
     * @param  Collection<int, StudentProfile>  $students
     * @param  array<int, Collection<int, int>>  $eligible
     * @param  Collection<int, StudentResult>|null  $results
     */
    private function fillColumn(Worksheet $sheet, string $column, string $field, array $subject, Collection $students, array $eligible, ?Collection $results): void
    {
        $rowNumber = ImportExamAllSubjectsMarksAction::FIRST_DATA_ROW;

        foreach ($students as $student) {
            $cell = "{$column}{$rowNumber}";
            $rowNumber++;

            if (! ($eligible[$subject['subject_id']] ?? collect())->has($student->id)) {
                $sheet->getStyle($cell)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB(self::GREY);

                continue;
            }

            $result = $results?->get($student->id);

            if (ImportExamMarksFromSpreadsheetAction::isYesNoColumn($field)) {
                $sheet->setCellValueExplicit($cell, $result?->{$field} ? 'Yes' : 'No', DataType::TYPE_STRING);

                continue;
            }

            $value = $result?->{$field};

            if ($value !== null) {
                $sheet->setCellValueExplicit($cell, (float) $value, DataType::TYPE_NUMERIC);
            }
        }
    }

    private function format(Worksheet $sheet, int $lastColumnIndex, int $lastRow): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex($lastColumnIndex);
        $firstDataRow = ImportExamAllSubjectsMarksAction::FIRST_DATA_ROW;

        $header = $sheet->getStyle("A1:{$lastColumn}2");
        $header->getFont()->setBold(true);
        $header->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $header->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E0E7FF');

        $sheet->freezePane('D'.$firstDataRow);
        $sheet->getColumnDimension('A')->setVisible(false);

        // Roll and name are for reading only.
        if ($lastRow >= $firstDataRow) {
            $sheet->getStyle("B{$firstDataRow}:C{$lastRow}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');
        }

        $sheet->getColumnDimension('B')->setWidth(8);
        $sheet->getColumnDimension('C')->setAutoSize(true);
    }

    private function addYesNoDropdown(Worksheet $sheet, string $range): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('ভুল মান')
            ->setError('Yes অথবা No বেছে নিন।')
            ->setFormula1('"Yes,No"');

        $sheet->setDataValidation($range, $validation);
    }

    /**
     * Row 1: [exam, class, marker]; row 2: each marks column's
     * "{subject_id}:{field}", in order.
     *
     * @param  list<string>  $keys
     */
    private function addInfoSheet(Spreadsheet $spreadsheet, Exam $exam, array $keys): void
    {
        $info = $spreadsheet->createSheet()->setTitle(ImportExamMarksFromSpreadsheetAction::INFO_SHEET);
        $info->fromArray([[$exam->id, $exam->class_id, ImportExamAllSubjectsMarksAction::MARKER], $keys === [] ? [null] : $keys]);
        $info->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
    }
}
