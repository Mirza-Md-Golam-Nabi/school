<?php

namespace App\Actions\Attendance;

use App\Actions\ImportExamMarksFromSpreadsheetAction;
use App\Models\Exam;
use App\Models\StudentAttendanceSummary;
use App\Models\StudentProfile;
use App\Support\BengaliNumber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Reads the Attendance Totals file (made by BuildExamAttendanceSpreadsheetAction)
 * back into the exam's written attendance totals and attendance marks.
 *
 * A blank cell leaves that value as it is - clearing is done on the page. The
 * whole file is checked first; a single mistake saves nothing. Students are
 * matched by the hidden ID column, never by roll or name. A new Working Days
 * value applies to every written total of the exam, also those of students
 * not in the file (another section's file).
 */
class ImportExamAttendanceFromSpreadsheetAction
{
    public const SHEET = 'Attendance';

    public const INFO_SHEET = 'Info';

    public const WORKING_DAYS_LABEL = 'Working Days (মোট কার্যদিবস)';

    /**
     * Working days sit above the Present Days column.
     */
    public const WORKING_DAYS_CELL = 'E1';

    public const HEADER_ROW = 3;

    public const PRESENT_DAYS_HEADER = 'Present Days';

    public const ATTENDANCE_MARKS_HEADER = 'Attendance Marks';

    public function __construct(
        private readonly SaveExamAttendanceSummariesAction $saveSummaries,
        private readonly SaveStudentAttendanceMarksAction $saveAttendanceMarks,
    ) {}

    /**
     * @param  Collection<int, StudentProfile>  $students  every student the page lists for the exam
     * @param  float|null  $attendanceMarksMax  null when the exam takes no hand-written attendance marks
     * @return array{totals: int, marks: int, errors: list<string>}
     */
    public function handle(string $path, Exam $exam, Collection $students, ?float $attendanceMarksMax, ?int $enteredBy): array
    {
        $fail = fn (string ...$errors): array => ['totals' => 0, 'marks' => 0, 'errors' => array_values($errors)];

        try {
            $file = $this->read($path);
        } catch (Throwable) {
            return $fail('ফাইলটা পড়া যায়নি - এই পেজ থেকে ডাউনলোড করা .xlsx ফাইলটাই আপলোড করুন।');
        }

        if ($file['info'] !== [$exam->id, $exam->class_id]) {
            return $fail('এই ফাইলটা অন্য পরীক্ষা বা অন্য ক্লাসের। এই পেজের "Download Excel" থেকে ফাইল নিয়ে সেটাতে উপস্থিতি লিখুন।');
        }

        $presentColumn = $this->columnIndex($file['headers'], self::PRESENT_DAYS_HEADER);
        // A file downloaded before the result rule took attendance marks has no such column - only the totals are read.
        $marksColumn = $attendanceMarksMax === null ? null : $this->columnIndex($file['headers'], self::ATTENDANCE_MARKS_HEADER);

        if ($presentColumn === null) {
            return $fail('ফাইলে "'.self::PRESENT_DAYS_HEADER.'" কলাম নেই। নতুন করে ফাইল ডাউনলোড করুন।');
        }

        $errors = [];
        $savedTotals = StudentAttendanceSummary::where('exam_id', $exam->id)->get()->keyBy('student_id');
        $workingDays = $this->resolveWorkingDays($file['working_days'], $savedTotals, $errors);

        $studentsById = $students->keyBy('id');
        $presentDays = [];
        $attendanceMarks = [];
        $seenRows = [];

        foreach ($file['rows'] as $rowNumber => $values) {
            $label = "Row {$rowNumber}";
            $studentId = $values[0] ?? null;

            if ($studentId === null || ! ctype_digit($studentId) || ! $studentsById->has((int) $studentId)) {
                $errors[] = "{$label}: এই শিক্ষার্থী এই ক্লাসের তালিকায় নেই (ID কলাম বদলাবেন না, নতুন রো যোগ করবেন না)।";

                continue;
            }

            $studentId = (int) $studentId;
            $label .= ' (Roll '.$studentsById->get($studentId)->roll_no.')';

            if (isset($seenRows[$studentId])) {
                $errors[] = "{$label}: একই শিক্ষার্থী Row {$seenRows[$studentId]}-এও আছে।";

                continue;
            }

            $seenRows[$studentId] = $rowNumber;

            $days = $values[$presentColumn] ?? null;

            if ($days !== null) {
                $days = BengaliNumber::toWestern($days);

                if (! ctype_digit($days)) {
                    $errors[] = "{$label}: উপস্থিত দিন ({$days}) ০ বা তার বেশি পূর্ণ সংখ্যা হতে হবে।";
                } elseif ($workingDays !== null && (int) $days > $workingDays) {
                    $errors[] = "{$label}: উপস্থিত দিন ({$days}) মোট কার্যদিবসের ({$workingDays}) চেয়ে বেশি হতে পারবে না।";
                } else {
                    $presentDays[$studentId] = (int) $days;
                }
            }

            $marks = $marksColumn === null ? null : ($values[$marksColumn] ?? null);

            if ($marks !== null) {
                $marks = BengaliNumber::toWestern($marks);

                if (! is_numeric($marks) || (float) $marks < 0 || (float) $marks > $attendanceMarksMax) {
                    $errors[] = "{$label}: Attendance Marks ({$marks}) ০ থেকে ".($attendanceMarksMax + 0).'-এর মধ্যে হতে হবে।';
                } else {
                    $attendanceMarks[$studentId] = round((float) $marks, 2);
                }
            }
        }

        if ($presentDays !== [] && $workingDays === null) {
            $errors[] = 'Working Days-এর ঘরে ('.self::WORKING_DAYS_CELL.') মোট কার্যদিবস লিখুন।';
        }

        // Written totals not in the file (or left blank) must still fit the new working days.
        if ($workingDays !== null) {
            foreach ($savedTotals as $studentId => $summary) {
                if (! isset($presentDays[$studentId]) && $summary->present_days > $workingDays) {
                    $roll = $studentsById->get($studentId)?->roll_no ?? '-';
                    $errors[] = "Roll {$roll}: আগে সেভ করা উপস্থিত দিন ({$summary->present_days}) নতুন মোট কার্যদিবসের ({$workingDays}) চেয়ে বেশি - এই শিক্ষার্থীর উপস্থিতিও ঠিক করুন।";
                }
            }
        }

        if ($errors !== []) {
            return $fail(...$errors);
        }

        $totals = $savedTotals->map(fn (StudentAttendanceSummary $summary): int => $summary->present_days)->all();

        foreach ($presentDays as $studentId => $days) {
            $totals[$studentId] = $days;
        }

        DB::transaction(function () use ($exam, $workingDays, $totals, $attendanceMarks, $attendanceMarksMax, $enteredBy): void {
            if ($totals !== []) {
                $this->saveSummaries->handle($exam, $workingDays, $totals, $enteredBy);
            }

            if ($attendanceMarks !== []) {
                $this->saveAttendanceMarks->handle($exam, null, $attendanceMarks, (float) $attendanceMarksMax, $enteredBy);
            }
        });

        return ['totals' => count($presentDays), 'marks' => count($attendanceMarks), 'errors' => []];
    }

    /**
     * The file's Working Days, or the saved one when the cell is blank.
     *
     * @param  Collection<int, StudentAttendanceSummary>  $savedTotals
     * @param  list<string>  $errors
     */
    private function resolveWorkingDays(?string $value, Collection $savedTotals, array &$errors): ?int
    {
        if ($value === null) {
            return $savedTotals->first()?->working_days;
        }

        $value = BengaliNumber::toWestern($value);

        if (! ctype_digit($value) || (int) $value < 1 || (int) $value > 366) {
            $errors[] = 'Working Days ('.self::WORKING_DAYS_CELL.'): মোট কার্যদিবস ১ থেকে ৩৬৬-এর মধ্যে পূর্ণ সংখ্যা হতে হবে।';

            return null;
        }

        return (int) $value;
    }

    /**
     * @param  list<string>  $headers
     */
    private function columnIndex(array $headers, string $header): ?int
    {
        $wanted = Str::lower($header);

        foreach ($headers as $index => $text) {
            if (Str::of($text)->before('(')->lower()->squish()->toString() === $wanted) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @return array{info: list<int>, working_days: string|null, headers: list<string>, rows: array<int, list<string|null>>}
     */
    private function read(string $path): array
    {
        $normalizer = app(ImportExamMarksFromSpreadsheetAction::class);
        $reader = new Reader;
        $reader->open($path);

        $info = [];
        $workingDays = null;
        $headers = null;
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                $values = array_map(fn (mixed $value): ?string => $normalizer->normalizeValue($value), $row->toArray());

                if ($sheet->getName() === self::INFO_SHEET) {
                    $info = array_map(fn (?string $value): int => (int) $value, array_slice($values, 0, 2));

                    break;
                }

                if ($sheet->getName() !== self::SHEET) {
                    break;
                }

                if ($rowNumber === 1) {
                    $workingDays = $values[4] ?? null;

                    continue;
                }

                if ($headers === null) {
                    if (($values[0] ?? null) === 'ID') {
                        $headers = array_map(fn (?string $value): string => (string) $value, $values);
                    }

                    continue;
                }

                if (array_filter($values, fn (?string $value): bool => $value !== null) === []) {
                    continue;
                }

                $rows[$rowNumber] = $values;
            }
        }

        $reader->close();

        return ['info' => $info, 'working_days' => $workingDays, 'headers' => $headers ?? [], 'rows' => $rows];
    }
}
