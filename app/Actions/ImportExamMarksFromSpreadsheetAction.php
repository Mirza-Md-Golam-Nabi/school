<?php

namespace App\Actions;

use App\Actions\Attendance\SaveStudentAttendanceMarksAction;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\StudentResult;
use App\Support\BengaliNumber;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Reads one subject's marks file of an exam (made by
 * BuildExamMarksSpreadsheetAction) back into the marks.
 *
 * A blank cell leaves that value as it is - clearing is done on the Enter
 * Marks page. The whole file is checked first; a single mistake saves
 * nothing, so a corrected file can simply be uploaded again. Students are
 * matched by the hidden ID column, never by roll or name, and a student who
 * is not on the subject's list is a mistake, not skipped.
 */
class ImportExamMarksFromSpreadsheetAction
{
    /**
     * Name of the sheet with the marks, and of the hidden sheet that says
     * which exam, subject and class the file is for.
     */
    public const MARKS_SHEET = 'Marks';

    public const INFO_SHEET = 'Info';

    /**
     * @var list<string>
     */
    public const YES_VALUES = ['yes', 'y', 'হ্যাঁ', 'a', 'ab', 'absent'];

    /**
     * @var list<string>
     */
    public const NO_VALUES = ['no', 'n', 'না'];

    public function __construct(private readonly SaveStudentAttendanceMarksAction $saveStudentAttendanceMarks) {}

    /**
     * The file's columns after ID / Roll / Name, keyed by the field each
     * fills, with their header text - the same for download and upload.
     *
     * @param  array{storage_subject_id: int, max: float}|null  $attendanceEntry  the Enter Marks page's attendance column
     * @return array<string, string>
     */
    public static function columnsFor(?ExamSubjectConfig $config, bool $absenceIsPerPart, ?array $attendanceEntry): array
    {
        $columns = [];

        foreach (['mcq' => 'MCQ', 'written' => 'CQ', 'practical' => 'Practical'] as $part => $label) {
            if ($config?->{"{$part}_total"} !== null) {
                $columns["{$part}_marks"] = "{$label} (".($config->{"{$part}_total"} + 0).')';
            }
        }

        if ($absenceIsPerPart) {
            $columns['is_theory_absent'] = 'Theory Absent';
            $columns['is_practical_absent'] = 'Practical Absent';
        } else {
            $columns['is_absent'] = 'Absent';
        }

        if ($attendanceEntry) {
            $columns['attendance_marks'] = 'Attendance ('.($attendanceEntry['max'] + 0).')';
        }

        return $columns;
    }

    /**
     * @param  Collection<int, mixed>  $students  the subject's students, as on the Enter Marks page
     * @param  array{storage_subject_id: int, max: float}|null  $attendanceEntry
     * @return array{saved: int, absent: int, attendance: int, errors: list<string>}
     */
    public function handle(
        string $path,
        Exam $exam,
        int $subjectId,
        int $classId,
        Collection $students,
        ?ExamSubjectConfig $config,
        bool $absenceIsPerPart,
        ?array $attendanceEntry,
        ?int $enteredBy,
    ): array {
        $fail = fn (string ...$errors): array => ['saved' => 0, 'absent' => 0, 'attendance' => 0, 'errors' => array_values($errors)];

        try {
            $file = $this->read($path);
        } catch (Throwable) {
            return $fail('ফাইলটা পড়া যায়নি - এই পেজ থেকে ডাউনলোড করা .xlsx ফাইলটাই আপলোড করুন।');
        }

        if ($file['info'] !== [$exam->id, $subjectId, $classId]) {
            return $fail('এই ফাইলটা অন্য পরীক্ষা বা অন্য বিষয়ের। এই পেজের "Download Excel" থেকে ফাইল নিয়ে সেটাতে নম্বর লিখুন।');
        }

        $columns = self::columnsFor($config, $absenceIsPerPart, $attendanceEntry);
        $headerKeys = $this->headerKeys($file['headers'], $columns);

        if ($headerKeys['missing'] !== []) {
            return $fail('ফাইলে এই কলামগুলো নেই: '.implode(', ', $headerKeys['missing']).'। বিষয়ের নম্বর বিভাজন বদলে থাকলে নতুন করে ফাইল ডাউনলোড করুন।');
        }

        $studentsById = $students->keyBy('id');
        $existing = StudentResult::where('exam_id', $exam->id)
            ->where('subject_id', $subjectId)
            ->whereIn('student_id', $studentsById->keys())
            ->get()
            ->keyBy('student_id');

        $errors = [];
        $changes = [];
        $attendanceMarks = [];
        $seenRows = [];

        foreach ($file['rows'] as $rowNumber => $cells) {
            $label = "Row {$rowNumber}";
            $studentId = $cells['id'] ?? null;

            if ($studentId === null || ! ctype_digit($studentId) || ! $studentsById->has((int) $studentId)) {
                $errors[] = "{$label}: এই শিক্ষার্থী এই বিষয়ের তালিকায় নেই (ID কলাম বদলাবেন না, নতুন রো যোগ করবেন না)।";

                continue;
            }

            $studentId = (int) $studentId;
            $label .= ' (Roll '.$studentsById->get($studentId)->roll_no.')';

            if (isset($seenRows[$studentId])) {
                $errors[] = "{$label}: একই শিক্ষার্থী Row {$seenRows[$studentId]}-এও আছে।";

                continue;
            }

            $seenRows[$studentId] = $rowNumber;

            $values = [];

            foreach ($headerKeys['keys'] as $index => $key) {
                $values[$key] = $cells['values'][$index] ?? null;
            }

            $row = $this->resolveRow($values, $columns, $config, $attendanceEntry, $absenceIsPerPart, $existing->get($studentId), $label, $errors);

            if ($row === null) {
                continue;
            }

            if ($row['marks'] !== null) {
                $changes[$studentId] = $row['marks'];
            }

            if ($row['attendance'] !== null) {
                $attendanceMarks[$studentId] = $row['attendance'];
            }
        }

        if ($errors !== []) {
            return $fail(...$errors);
        }

        DB::transaction(function () use ($changes, $existing, $exam, $subjectId, $classId, $attendanceEntry, $attendanceMarks, $enteredBy): void {
            foreach ($changes as $studentId => $attributes) {
                ($existing->get($studentId) ?? new StudentResult([
                    'exam_id' => $exam->id,
                    'subject_id' => $subjectId,
                    'student_id' => $studentId,
                ]))->fill(['class_id' => $classId, ...$attributes])->save();
            }

            if ($attendanceEntry && $attendanceMarks !== []) {
                $this->saveStudentAttendanceMarks->handle($exam, $attendanceEntry['storage_subject_id'], $attendanceMarks, $attendanceEntry['max'], $enteredBy);
            }
        });

        return [
            'saved' => count($changes),
            'absent' => collect($changes)->filter(fn (array $attributes): bool => $attributes['is_absent'] || $attributes['is_theory_absent'] || $attributes['is_practical_absent'])->count(),
            'attendance' => count($attendanceMarks),
            'errors' => [],
        ];
    }

    /**
     * One student's row on top of their saved marks: the new result
     * attributes (null = nothing changed) and attendance number (null = none
     * written). Mistakes go to $errors and give null.
     *
     * @param  array<string, ?string>  $values
     * @param  array<string, string>  $columns
     * @param  array{storage_subject_id: int, max: float}|null  $attendanceEntry
     * @param  list<string>  $errors
     * @return array{marks: array<string, mixed>|null, attendance: float|null}|null
     */
    private function resolveRow(
        array $values,
        array $columns,
        ?ExamSubjectConfig $config,
        ?array $attendanceEntry,
        bool $absenceIsPerPart,
        ?StudentResult $existing,
        string $label,
        array &$errors,
    ): ?array {
        $rowErrors = [];
        $current = [
            'mcq_marks' => $existing?->mcq_marks,
            'written_marks' => $existing?->written_marks,
            'practical_marks' => $existing?->practical_marks,
            'is_absent' => (bool) $existing?->is_absent,
            'is_theory_absent' => (bool) $existing?->is_theory_absent,
            'is_practical_absent' => (bool) $existing?->is_practical_absent,
        ];
        $merged = $current;
        $writtenMarks = [];
        $attendance = null;

        foreach ($values as $key => $value) {
            if ($value === null) {
                continue;
            }

            $header = Str::before($columns[$key], ' (');

            if (str_starts_with($key, 'is_')) {
                $flag = $this->resolveYesNo($value);

                if ($flag === null) {
                    $rowErrors[] = "{$header}-এ Yes অথবা No লিখুন।";
                } else {
                    $merged[$key] = $flag;
                }

                continue;
            }

            $max = $key === 'attendance_marks'
                ? (float) $attendanceEntry['max']
                : (float) $config->{Str::before($key, '_marks').'_total'};
            $number = $this->resolveNumber($value);

            if ($number === null || $number < 0 || $number > $max) {
                $rowErrors[] = "{$header}-এ 0 থেকে ".($max + 0).'-এর মধ্যে নম্বর লিখুন।';

                continue;
            }

            if ($key === 'attendance_marks') {
                $attendance = $number;
            } else {
                $merged[$key] = $number;
                $writtenMarks[] = $key;
            }
        }

        if (! $absenceIsPerPart) {
            $merged['is_theory_absent'] = $merged['is_practical_absent'] = $merged['is_absent'];
        }

        $attributes = StudentResult::markEntryAttributes($merged, $absenceIsPerPart);

        foreach ($writtenMarks as $key) {
            if ($attributes[$key] === null) {
                $rowErrors[] = Str::before($columns[$key], ' (').'-এ নম্বর আছে কিন্তু শিক্ষার্থী Absent - নম্বর দিতে হলে Absent "No" করুন।';
            }
        }

        foreach ($rowErrors as $rowError) {
            $errors[] = "{$label}: {$rowError}";
        }

        if ($rowErrors !== []) {
            return null;
        }

        $isUnchanged = $existing
            ? collect($attributes)->every(fn (mixed $value, string $key): bool => $this->sameValue($value, $existing->{$key}))
            : collect($attributes)->every(fn (mixed $value): bool => $value === null || $value === false);

        return ['marks' => $isUnchanged ? null : $attributes, 'attendance' => $attendance];
    }

    private function sameValue(mixed $new, mixed $old): bool
    {
        if (is_bool($new)) {
            return $new === (bool) $old;
        }

        return $new === null || $old === null ? $new === $old : (float) $new === (float) $old;
    }

    private function resolveNumber(string $value): ?float
    {
        $value = BengaliNumber::toWestern($value);

        return is_numeric($value) ? round((float) $value, 2) : null;
    }

    private function resolveYesNo(string $value): ?bool
    {
        $value = Str::lower($value);

        return match (true) {
            in_array($value, self::YES_VALUES, true) => true,
            in_array($value, self::NO_VALUES, true) => false,
            default => null,
        };
    }

    /**
     * Which file column fills which field (by header text before "("), and
     * the expected headers that are missing. A file downloaded before the
     * Written part was renamed CQ still has a "Written" header - it fills CQ.
     *
     * @param  list<string>  $headers
     * @param  array<string, string>  $columns
     * @return array{keys: array<int, string>, missing: list<string>}
     */
    private function headerKeys(array $headers, array $columns): array
    {
        $normalize = fn (string $header): string => Str::of($header)->before('(')->lower()->squish()->toString();
        $keyByHeader = collect($columns)->mapWithKeys(fn (string $header, string $key): array => [$normalize($header) => $key]);

        if (array_key_exists('written_marks', $columns)) {
            $keyByHeader->put('written', 'written_marks');
        }

        $keys = [];

        foreach ($headers as $index => $header) {
            if (($key = $keyByHeader->get($normalize($header))) !== null) {
                $keys[$index] = $key;
            }
        }

        return [
            'keys' => $keys,
            'missing' => array_values(array_diff_key($columns, array_flip($keys))),
        ];
    }

    /**
     * The marks sheet's header and rows (key = Excel row number, so a
     * message points at the row) and the info sheet's [exam, subject, class].
     *
     * @return array{info: list<int>, headers: list<string>, rows: array<int, array{id: ?string, values: array<int, ?string>}>}
     */
    private function read(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);

        $info = [];
        $headers = null;
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                $values = array_map(fn (mixed $value): ?string => $this->normalizeValue($value), $row->toArray());

                if ($sheet->getName() === self::INFO_SHEET) {
                    $info = array_map(fn (?string $value): int => (int) $value, array_slice($values, 0, 3));

                    break;
                }

                if ($sheet->getName() !== self::MARKS_SHEET) {
                    break;
                }

                if ($headers === null) {
                    $headers = array_map(fn (?string $value): string => (string) $value, $values);

                    continue;
                }

                if (array_filter($values, fn (?string $value): bool => $value !== null) === []) {
                    continue;
                }

                $rows[$rowNumber] = ['id' => $values[0] ?? null, 'values' => $values];
            }
        }

        $reader->close();

        return ['info' => $info, 'headers' => $headers ?? [], 'rows' => $rows];
    }

    private function normalizeValue(mixed $value): ?string
    {
        if ($value instanceof DateTimeInterface || is_array($value) || is_object($value)) {
            return null;
        }

        if (is_bool($value)) {
            return $value ? 'yes' : 'no';
        }

        if (is_float($value) && floor($value) === $value) {
            $value = number_format($value, 0, '', '');
        }

        $value = trim((string) $value);

        return $value === '' || $value === '-' ? null : $value;
    }
}
