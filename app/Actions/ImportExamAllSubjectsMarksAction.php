<?php

namespace App\Actions;

use App\Models\Classes;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\StudentProfile;
use App\Models\StudentResult;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Throwable;

/**
 * Reads an exam's all-subjects marks file (made by
 * BuildExamAllSubjectsMarksSpreadsheetAction) back into the marks: every
 * subject's columns side by side, one row per student.
 *
 * The rules are those of the one-subject file
 * (ImportExamMarksFromSpreadsheetAction): a blank cell keeps its marks, the
 * whole file is checked first and a single mistake saves nothing, students
 * are matched by the hidden ID column. A cell of a subject the student does
 * not take (greyed in the file) is not read.
 */
class ImportExamAllSubjectsMarksAction
{
    /**
     * Third value of the info sheet's first row, telling this file from the
     * one-subject file (whose row is [exam, subject, class]).
     */
    public const MARKER = 'all-subjects';

    /**
     * Data rows start below the two header rows (subject, then its parts).
     */
    public const FIRST_DATA_ROW = 3;

    public function __construct(private readonly ImportExamMarksFromSpreadsheetAction $oneSubjectImport) {}

    /**
     * The exam's subjects among $subjectIds that have marks to enter, in the
     * school's subject order, each with the file's columns (keyed by field,
     * as in the one-subject file but without attendance or tutorial columns).
     *
     * @param  list<int>  $subjectIds
     * @return list<array{subject_id: int, name: string, config: ExamSubjectConfig, per_part: bool, columns: array<string, string>}>
     */
    public static function subjectsFor(Exam $exam, array $subjectIds): array
    {
        $class = Classes::find($exam->class_id);

        return ExamSubjectConfig::query()
            ->with('subject')
            ->where('exam_id', $exam->id)
            ->whereIn('subject_id', $subjectIds)
            ->orderedBySubject()
            ->get()
            ->filter(fn (ExamSubjectConfig $config): bool => $config->mcq_total !== null || $config->written_total !== null || $config->practical_total !== null)
            ->map(function (ExamSubjectConfig $config) use ($class): array {
                $perPart = $config->practical_total !== null && ($config->mcq_total !== null || $config->written_total !== null);

                return [
                    'subject_id' => (int) $config->subject_id,
                    'name' => (string) ($config->subject?->display_name ?? $config->subject_name ?? 'Subject'),
                    'config' => $config,
                    'per_part' => $perPart,
                    'columns' => ImportExamMarksFromSpreadsheetAction::columnsFor($config, $perPart, null, [], $class),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * The students who take at least one of the subjects, by roll, and for
     * each subject the IDs of those who take it (keyed by student ID).
     *
     * @param  list<array{subject_id: int}>  $subjects
     * @return array{students: Collection<int, StudentProfile>, eligible: array<int, Collection<int, int>>}
     */
    public static function studentsFor(Exam $exam, array $subjects): array
    {
        $subjectIds = array_column($subjects, 'subject_id');

        if ($subjectIds === []) {
            return ['students' => collect(), 'eligible' => []];
        }

        $bySubject = app(ResolveEligibleStudentsForSubject::class)
            ->executeForSubjects((int) $exam->class_id, $subjectIds, (int) $exam->session_year, $exam->id);

        $students = $bySubject->flatten(1)
            ->unique('id')
            ->sortBy([fn (StudentProfile $a, StudentProfile $b): int => [(int) $a->roll_no, $a->id] <=> [(int) $b->roll_no, $b->id]])
            ->values();

        $eligible = $bySubject
            ->map(fn (Collection $subjectStudents): Collection => $subjectStudents->pluck('id')->flip())
            ->all();

        return ['students' => $students, 'eligible' => $eligible];
    }

    /**
     * The info sheet's key of a column: "{subject_id}:{field}".
     */
    public static function columnKey(int $subjectId, string $field): string
    {
        return "{$subjectId}:{$field}";
    }

    /**
     * @param  list<int>  $subjectIds  the subjects the user may enter marks of
     * @return array{saved: int, students: int, subjects: int, errors: list<string>}
     */
    public function handle(string $path, Exam $exam, array $subjectIds): array
    {
        $fail = fn (string ...$errors): array => ['saved' => 0, 'students' => 0, 'subjects' => 0, 'errors' => array_values($errors)];

        try {
            $file = $this->read($path);
        } catch (Throwable) {
            return $fail('ফাইলটা পড়া যায়নি - "All Subjects Excel" থেকে ডাউনলোড করা .xlsx ফাইলটাই আপলোড করুন।');
        }

        if ($file['info'] !== [(string) $exam->id, (string) $exam->class_id, self::MARKER]) {
            return $fail('এই ফাইলটা এই পরীক্ষার সব বিষয়ের ফাইল নয়। এই পরীক্ষার "All Subjects Excel → Download" থেকে ফাইল নিয়ে সেটাতে নম্বর লিখুন।');
        }

        $subjects = self::subjectsFor($exam, $subjectIds);
        $expectedKeys = [];
        $expectedHeaders = [];

        foreach ($subjects as $subject) {
            foreach ($subject['columns'] as $field => $header) {
                $expectedKeys[] = self::columnKey($subject['subject_id'], $field);
                $expectedHeaders[] = $this->normalizeHeader($header);
            }
        }

        $fileHeaders = array_map(fn (string $header): string => $this->normalizeHeader($header), array_slice($file['headers'], 3, count($expectedKeys)));

        if ($file['keys'] !== $expectedKeys || $fileHeaders !== $expectedHeaders) {
            return $fail('ফাইলের বিষয় বা কলাম এখনকার সাথে মিলছে না - পরীক্ষায় বিষয় বা নম্বর বিভাজন বদলে থাকলে, বা কলাম সরানো হলে, নতুন করে ফাইল ডাউনলোড করুন।');
        }

        ['students' => $students, 'eligible' => $eligible] = self::studentsFor($exam, $subjects);
        $studentsById = $students->keyBy('id');

        // subject_id → student_id → saved result
        $existing = StudentResult::where('exam_id', $exam->id)
            ->whereIn('subject_id', array_column($subjects, 'subject_id'))
            ->whereIn('student_id', $studentsById->keys())
            ->get()
            ->groupBy('subject_id')
            ->map(fn (Collection $results): Collection => $results->keyBy('student_id'));

        $errors = [];
        $changes = [];
        $seenRows = [];

        foreach ($file['rows'] as $rowNumber => $cells) {
            $label = "Row {$rowNumber}";
            $studentId = $cells[0] ?? null;

            if ($studentId === null || ! ctype_digit($studentId) || ! $studentsById->has((int) $studentId)) {
                $errors[] = "{$label}: এই শিক্ষার্থী এই পরীক্ষার তালিকায় নেই (ID কলাম বদলাবেন না, নতুন রো যোগ করবেন না)।";

                continue;
            }

            $studentId = (int) $studentId;
            $label .= ' (Roll '.$studentsById->get($studentId)->roll_no.')';

            if (isset($seenRows[$studentId])) {
                $errors[] = "{$label}: একই শিক্ষার্থী Row {$seenRows[$studentId]}-এও আছে।";

                continue;
            }

            $seenRows[$studentId] = $rowNumber;
            $columnIndex = 3;

            foreach ($subjects as $subject) {
                $values = [];

                foreach (array_keys($subject['columns']) as $field) {
                    $values[$field] = $cells[$columnIndex++] ?? null;
                }

                // A subject the student does not take: its cells are greyed and not read.
                if (! ($eligible[$subject['subject_id']] ?? collect())->has($studentId)) {
                    continue;
                }

                $row = $this->oneSubjectImport->resolveRow(
                    $values,
                    $subject['columns'],
                    $subject['config'],
                    null,
                    $subject['per_part'],
                    $existing->get($subject['subject_id'])?->get($studentId),
                    "{$label}, {$subject['name']}",
                    $errors,
                );

                if ($row !== null && $row['marks'] !== null) {
                    $changes[$subject['subject_id']][$studentId] = $row['marks'];
                }
            }
        }

        if ($errors !== []) {
            return $fail(...$errors);
        }

        DB::transaction(function () use ($changes, $existing, $exam): void {
            foreach ($changes as $subjectId => $subjectChanges) {
                foreach ($subjectChanges as $studentId => $attributes) {
                    ($existing->get($subjectId)?->get($studentId) ?? new StudentResult([
                        'exam_id' => $exam->id,
                        'subject_id' => $subjectId,
                        'student_id' => $studentId,
                    ]))->fill(['class_id' => $exam->class_id, ...$attributes])->save();
                }
            }
        });

        return [
            'saved' => collect($changes)->sum(fn (array $subjectChanges): int => count($subjectChanges)),
            'students' => collect($changes)->flatMap(fn (array $subjectChanges): array => array_keys($subjectChanges))->unique()->count(),
            'subjects' => count($changes),
            'errors' => [],
        ];
    }

    private function normalizeHeader(string $header): string
    {
        return Str::of($header)->before('(')->lower()->squish()->toString();
    }

    /**
     * The info sheet's [exam, class, marker] and column keys, the marks
     * sheet's second header row (the parts) and its data rows (key = Excel
     * row number, so a message points at the row).
     *
     * @return array{info: list<string>, keys: list<string>, headers: list<string>, rows: array<int, array<int, ?string>>}
     */
    private function read(string $path): array
    {
        $reader = new Reader;
        $reader->open($path);

        $info = [];
        $keys = [];
        $headers = [];
        $rows = [];

        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $rowNumber => $row) {
                $values = array_map(fn (mixed $value): ?string => $this->oneSubjectImport->normalizeValue($value), $row->toArray());

                if ($sheet->getName() === ImportExamMarksFromSpreadsheetAction::INFO_SHEET) {
                    if ($rowNumber === 1) {
                        $info = array_map(fn (?string $value): string => (string) $value, array_slice($values, 0, 3));
                    } elseif ($rowNumber === 2) {
                        $keys = array_values(array_filter($values, fn (?string $value): bool => $value !== null));
                    }

                    continue;
                }

                if ($sheet->getName() !== ImportExamMarksFromSpreadsheetAction::MARKS_SHEET) {
                    break;
                }

                if ($rowNumber === 2) {
                    $headers = array_map(fn (?string $value): string => (string) $value, $values);
                }

                if ($rowNumber < self::FIRST_DATA_ROW || array_filter($values, fn (?string $value): bool => $value !== null) === []) {
                    continue;
                }

                $rows[$rowNumber] = $values;
            }
        }

        $reader->close();

        return ['info' => $info, 'keys' => $keys, 'headers' => $headers, 'rows' => $rows];
    }
}
