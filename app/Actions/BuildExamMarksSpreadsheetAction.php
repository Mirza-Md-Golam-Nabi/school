<?php

namespace App\Actions;

use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\Section;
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
 * marks saved so far, a hidden ID column to match them by, each student's
 * section (for reading only), Yes / No
 * dropdowns for absence, and a hidden sheet naming the exam, subject and
 * class so a file can't be uploaded on the wrong page.
 */
class BuildExamMarksSpreadsheetAction
{
    /**
     * ID, Roll, Name and Section come before the marks columns.
     */
    private const LEADING_COLUMNS = 4;

    /**
     * @param  Collection<int, mixed>  $students
     * @param  array{storage_subject_id: int, max: float}|null  $attendanceEntry
     * @param  list<array{exam_id: int, label: string, storage_subject_id: int, parts: array<string, array{label: string, max: float}>, is_locked: bool}>  $combinedEntries  Tutorial-1 / Tutorial-2... columns, when the exam enters them together
     * @return string xlsx contents
     */
    public function handle(Exam $exam, int $subjectId, int $classId, Collection $students, ?ExamSubjectConfig $config, bool $absenceIsPerPart, ?array $attendanceEntry, array $combinedEntries = []): string
    {
        $columns = ImportExamMarksFromSpreadsheetAction::columnsFor($config, $absenceIsPerPart, $attendanceEntry, $combinedEntries, Classes::find($classId));

        $results = StudentResult::where('exam_id', $exam->id)
            ->where('subject_id', $subjectId)
            ->get()
            ->keyBy('student_id');

        // exam_id → student_id → result, for the combined columns
        $combinedResults = collect($combinedEntries)->mapWithKeys(fn (array $entry): array => [
            $entry['exam_id'] => StudentResult::where('exam_id', $entry['exam_id'])
                ->where('subject_id', $entry['storage_subject_id'])
                ->get()
                ->keyBy('student_id'),
        ]);

        $attendanceMarks = $attendanceEntry
            ? StudentAttendanceMark::where('exam_id', $exam->id)->where('subject_id', $attendanceEntry['storage_subject_id'])->pluck('marks', 'student_id')
            : collect();

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet()->setTitle(ImportExamMarksFromSpreadsheetAction::MARKS_SHEET);

        $sectionNames = Section::query()
            ->whereIn('id', $students->pluck('current_section_id')->filter()->unique())
            ->pluck('name', 'id');

        $rows = [['ID', 'Roll', 'Name', 'Section', ...array_values($columns)]];

        foreach ($students as $student) {
            $result = $results->get($student->id);
            $row = [
                (string) $student->id,
                (string) $student->roll_no,
                (string) ($student->user?->name ?? '-'),
                (string) ($sectionNames->get($student->current_section_id) ?? '-'),
            ];

            foreach (array_keys($columns) as $key) {
                [$columnResult, $field] = ImportExamMarksFromSpreadsheetAction::isCombinedColumn($key)
                    ? [
                        $combinedResults->get((int) explode('.', $key)[1])?->get($student->id),
                        explode('.', $key)[2],
                    ]
                    : [$result, $key];

                $row[] = match (true) {
                    $key === 'attendance_marks' => $this->number($attendanceMarks->get($student->id)),
                    ImportExamMarksFromSpreadsheetAction::isYesNoColumn($key) => $columnResult?->{$field} ? 'Yes' : 'No',
                    default => $this->number($columnResult?->{$field}),
                };
            }

            $rows[] = $row;
        }

        foreach ($rows as $rowIndex => $row) {
            foreach ($row as $columnIndex => $value) {
                $cell = Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1);
                $isNumber = $rowIndex > 0 && $columnIndex >= self::LEADING_COLUMNS && $value !== '' && is_numeric($value);

                $sheet->setCellValueExplicit($cell, $isNumber ? (float) $value : $value, $isNumber ? DataType::TYPE_NUMERIC : DataType::TYPE_STRING);
            }
        }

        $this->format($sheet, $columns, count($rows), $this->lockedColumnKeys($combinedEntries));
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
     * "Half Yearly - Class 9 - Bangla 1st Paper - marks.xlsx", with the
     * section's name before "marks" when the file holds one section only.
     */
    public function fileName(Exam $exam, int $subjectId, ?string $sectionName = null): string
    {
        $exam->loadMissing(['examType:id,name', 'class:id,name']);

        $name = implode(' - ', array_filter([
            $exam->examType?->name,
            $exam->class?->name,
            Subject::withTrashed()->whereKey($subjectId)->value('name'),
            $sectionName,
            'marks',
        ]));

        return str_replace(['/', '\\'], '-', $name).'.xlsx';
    }

    private function number(mixed $value): string
    {
        return $value === null ? '' : (string) ((float) $value + 0);
    }

    /**
     * The columns of combined exams whose result is published - shown in
     * grey, and not read back on upload.
     *
     * @param  list<array{exam_id: int, parts: array<string, mixed>, is_locked: bool}>  $combinedEntries
     * @return list<string>
     */
    private function lockedColumnKeys(array $combinedEntries): array
    {
        return collect($combinedEntries)
            ->filter(fn (array $entry): bool => $entry['is_locked'])
            ->flatMap(fn (array $entry): array => array_map(
                fn (string $field): string => ImportExamMarksFromSpreadsheetAction::COMBINED_PREFIX.$entry['exam_id'].'.'.$field,
                [...array_keys($entry['parts']), 'is_absent'],
            ))
            ->values()
            ->all();
    }

    /**
     * @param  array<string, string>  $columns
     * @param  list<string>  $lockedKeys
     */
    private function format(Worksheet $sheet, array $columns, int $rowCount, array $lockedKeys = []): void
    {
        $lastColumn = Coordinate::stringFromColumnIndex(self::LEADING_COLUMNS + count($columns));

        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true);
        $firstMarksColumn = Coordinate::stringFromColumnIndex(self::LEADING_COLUMNS + 1);
        $sheet->freezePane("{$firstMarksColumn}2");
        $sheet->getColumnDimension('A')->setVisible(false);

        // Roll, name and section are for reading only.
        $sheet->getStyle("B1:D{$rowCount}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('F3F4F6');

        foreach (array_keys($columns) as $index => $key) {
            $column = Coordinate::stringFromColumnIndex($index + self::LEADING_COLUMNS + 1);
            $sheet->getColumnDimension($column)->setWidth(16);

            if (in_array($key, $lockedKeys, true)) {
                $sheet->getStyle("{$column}1:{$column}{$rowCount}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E5E7EB');

                continue;
            }

            if (! ImportExamMarksFromSpreadsheetAction::isYesNoColumn($key) || $rowCount < 2) {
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
        $sheet->getColumnDimension('D')->setWidth(12);
    }

    private function addInfoSheet(Spreadsheet $spreadsheet, Exam $exam, int $subjectId, int $classId): void
    {
        $info = $spreadsheet->createSheet()->setTitle(ImportExamMarksFromSpreadsheetAction::INFO_SHEET);
        $info->fromArray([[$exam->id, $subjectId, $classId]]);
        $info->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
    }
}
