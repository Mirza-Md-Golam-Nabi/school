<?php

namespace Database\Seeders\Students;

use App\Actions\CreateStudentProfileAction;
use App\Actions\ImportStudentsFromSpreadsheetAction;
use App\Models\Classes;
use App\Models\StudentProfile;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Seeds one college class from the student import CSVs in `data/` (same
 * columns as the admin panel's student Excel import). The class, session
 * year and roll prefix come from the seeder, not from the file, so Class 11
 * and Class 12 share the same rows.
 */
abstract class CollegeStudentSeeder extends Seeder
{
    /** @var array<int, string> */
    public const DATA_FILES = ['science.csv', 'business-studies.csv', 'humanities.csv'];

    public function __construct(
        private readonly ImportStudentsFromSpreadsheetAction $importStudents,
        private readonly CreateStudentProfileAction $createStudentProfile,
    ) {}

    abstract protected function className(): string;

    abstract protected function sessionYear(): int;

    /**
     * The year the rolls are built from - the session the students were
     * admitted in; promoted students keep their admission roll.
     */
    protected function rollYear(): int
    {
        return $this->sessionYear();
    }

    public function run(): void
    {
        $class = Classes::where('name', $this->className())->first();

        if (! $class) {
            return;
        }

        $sessionYear = $this->sessionYear();
        $rollYear = $this->rollYear();

        // Hashing "password" costs ~0.3s at the configured bcrypt rounds - once, not per student.
        $hashedPassword = Hash::make('password');

        DB::transaction(function () use ($class, $sessionYear, $rollYear, $hashedPassword): void {
            foreach (self::DATA_FILES as $file) {
                foreach (self::readRows(__DIR__.'/data/'.$file) as $lineNumber => $row) {
                    $this->seedStudent($class, $sessionYear, $rollYear, $hashedPassword, $row, "{$file} line {$lineNumber}");
                }
            }
        });
    }

    /**
     * 6-digit roll: the roll year's last two digits, then the file roll's
     * last four (252159 → 262159 for 2026).
     */
    public static function rollNo(int $rollYear, string $rollFromFile): int
    {
        return ($rollYear % 100) * 10000 + ((int) $rollFromFile % 10000);
    }

    /**
     * Header row → column keys the import action understands ("roll_no*" →
     * "roll_no"); blank rows are skipped. Keyed by the file's line number.
     *
     * @return array<int, array<string, ?string>>
     */
    public static function readRows(string $path): array
    {
        $handle = fopen($path, 'r');
        $headers = null;
        $rows = [];
        $lineNumber = 0;

        while (($values = fgetcsv($handle, escape: '')) !== false) {
            $lineNumber++;

            if ($headers === null) {
                $headers = array_map(
                    fn (?string $header): string => Str::of((string) $header)->replace("\u{FEFF}", '')->lower()->replace('*', '')->trim()->toString(),
                    $values,
                );

                continue;
            }

            $row = [];

            foreach ($headers as $index => $header) {
                $value = trim((string) ($values[$index] ?? ''));
                $row[$header] = $value === '' ? null : $value;
            }

            if (array_filter($row) !== []) {
                $rows[$lineNumber] = $row;
            }
        }

        fclose($handle);

        return $rows;
    }

    /**
     * @param  array<string, ?string>  $row
     */
    private function seedStudent(Classes $class, int $sessionYear, int $rollYear, string $hashedPassword, array $row, string $source): void
    {
        $row = [
            ...$row,
            'roll_no' => (string) self::rollNo($rollYear, (string) $row['roll_no']),
            'class' => $class->name,
            'session_year' => (string) $sessionYear,
            'name_bn' => self::banglaNameOrFallback($row),
        ];

        $errors = [];
        $student = $this->importStudents->resolveStudentData($row, $class->id, $errors);

        if ($errors !== []) {
            throw new RuntimeException("{$source}: ".implode('; ', $errors));
        }

        $alreadySeeded = StudentProfile::query()
            ->where('current_class_id', $class->id)
            ->where('session_year', $sessionYear)
            ->where('roll_no', $student['roll_no'])
            ->exists();

        if ($alreadySeeded) {
            return;
        }

        $profile = $this->createStudentProfile->handle($student, $hashedPassword);

        // The Student ID is normally set by StudentProfile's `created` event,
        // which DatabaseSeeder's WithoutModelEvents switches off.
        if (blank($profile->student_id_no)) {
            // A query update: the action leaves display-only attributes (generated_password) on the model.
            StudentProfile::whereKey($profile->id)->update(['student_id_no' => StudentProfile::makeStudentIdNo($profile->id)]);
        }
    }

    /**
     * A CSV saved from Excel without UTF-8 turns Bangla into "?" - the English
     * name is used then, until the file is saved again as "CSV UTF-8".
     *
     * @param  array<string, ?string>  $row
     */
    public static function banglaNameOrFallback(array $row): ?string
    {
        $nameBn = $row['name_bn'] ?? null;

        return $nameBn !== null && preg_match('/\p{Bengali}/u', $nameBn) === 1
            ? $nameBn
            : ($row['name'] ?? $nameBn);
    }
}
