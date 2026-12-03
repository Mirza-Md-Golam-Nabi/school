<?php

namespace App\Actions;

use App\Enums\BloodGroup;
use App\Enums\Gender;
use App\Enums\Religion;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\Section;
use BackedEnum;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class BuildStudentImportTemplateAction
{
    /**
     * লুকানো sheet - dropdown-এর তালিকাগুলো এখানে থাকে। Excel-এ সরাসরি লেখা তালিকা
     * ২৫৫ অক্ষরের বেশি হতে পারে না, তাই তালিকা sheet-এর রেঞ্জ থেকে নেওয়া হয়।
     */
    public const LISTS_SHEET = 'Lists';

    /**
     * যে sheet-এ student-দের তথ্য লেখা হয় - import এই প্রথম sheet-টাই পড়ে।
     */
    public const STUDENTS_SHEET = 'Students';

    /**
     * যে কলামগুলোতে লম্বা সংখ্যা/শুরুতে 0 থাকে - Text ফরম্যাট না দিলে Excel সেগুলো বদলে ফেলে।
     *
     * @var array<int, string>
     */
    public const TEXT_COLUMNS = ['birth_certificate_no', 'guardian_phone'];

    /**
     * Allowed Values / Lists-এ subject তালিকার ধরন - main তালিকা সব
     * main_optional_subject_N কলামের, 4th তালিকা extra_optional_subject-এর।
     */
    private const MAIN_SUBJECT_LIST = 'main_optional_subject_N';

    private const EXTRA_SUBJECT_LIST = 'extra_optional_subject';

    /**
     * Update ফাইলের Instructions sheet-এ যে কলামের ব্যাখ্যা নতুন student-এর ফাইল থেকে আলাদা।
     *
     * @var array<string, string>
     */
    private const UPDATE_NOTES = [
        'roll_no' => 'Student চেনার জন্য - বদলাবেন না',
        'class' => 'Student চেনার জন্য - বদলাবেন না',
        'section' => 'Student চেনার জন্য - বদলাবেন না। ক্লাসে section না থাকলে খালি থাকবে',
        'session_year' => 'Student চেনার জন্য - বদলাবেন না',
        'birth_certificate_no' => 'কলামটা Text ফরম্যাটে রাখুন, নইলে Excel লম্বা সংখ্যা বদলে ফেলে। অন্য student-এর নম্বর দেওয়া যাবে না',
        'permanent_address' => 'present address-এর মতো একই লিখলে "একই ঠিকানা" হিসেবে সেভ হবে',
    ];

    /**
     * Student import-এর ডেমো Excel ফাইল তৈরি করে। প্রথম sheet-এ শুধু কলামের নাম থাকে
     * (ইউজার এখানেই student-দের তথ্য লিখবে), আর gender, class, section ইত্যাদির ঘরে
     * dropdown থাকে। দ্বিতীয় sheet-এ প্রতিটা কলামের ব্যাখ্যা ও একটা উদাহরণ - উদাহরণটা
     * আলাদা sheet-এ, যাতে ভুল করে সেটা import না হয়ে যায়। তৃতীয় sheet-এ সিস্টেমে থাকা
     * ক্লাস, section, group ইত্যাদির আসল নাম। $class দিলে তালিকাগুলো শুধু সেই ক্লাসের।
     *
     * @return string xlsx ফাইলের binary content
     */
    public function handle(?Classes $class = null): string
    {
        return $this->save($this->build($class));
    }

    /**
     * ডেমো ফাইলের Spreadsheet। $forUpdate হলে এটা বিদ্যমান student-দের তথ্য আপডেটের
     * ফাইল (ExportStudentsForUpdateAction) - তখন আগে থেকে লেখা রো থাকে না আর নির্দেশনা আলাদা।
     */
    public function build(?Classes $class = null, bool $forUpdate = false, ?int $mainOptionalSlots = null): Spreadsheet
    {
        $columns = ImportStudentsFromSpreadsheetAction::columns($mainOptionalSlots);
        $allowedValueRows = $this->allowedValueRows($class);

        $spreadsheet = new Spreadsheet;

        $students = $spreadsheet->getActiveSheet()->setTitle(self::STUDENTS_SHEET);
        $students->fromArray(
            array_map(fn (string $name): string => $columns[$name]['required'] ? $name.'*' : $name, array_keys($columns)),
        );
        $students->getStyle('1:1')->getFont()->setBold(true);
        $students->freezePane('A2');

        $instructions = $spreadsheet->createSheet()->setTitle('Instructions');
        $instructionRows = [['Column', 'Required', 'Example', 'Note']];

        foreach ($columns as $name => $column) {
            $example = $name === 'class' && $class ? $class->name : $column['example'];
            $note = $forUpdate ? (self::UPDATE_NOTES[$name] ?? $column['note']) : $column['note'];
            $instructionRows[] = [$name, $column['required'] ? 'Yes' : 'No', $example, $note];
        }

        $instructionRows[] = [];
        array_push($instructionRows, ...array_map(fn (string $line): array => [$line], $forUpdate ? [
            'এই ফাইল দিয়ে শুধু সিস্টেমে থাকা student-দের তথ্য আপডেট হয় - নতুন student যোগ হয় না।',
            'roll_no, class, section ও session_year দিয়ে student চেনা হয় - এগুলো বদলাবেন না। বদলাতে হলে Student Profile থেকে বদলান।',
            'যে ঘর খালি রাখবেন, আপলোডের পর সেই তথ্য মুছে যাবে। NULL, N/A বা - লিখলেও খালি ধরা হবে।',
            'gender, group, blood_group, religion ও optional subject-এর ঘরে ক্লিক করলে dropdown আসবে - সেখান থেকে বেছে নিন।',
            'Main subject: main_optional_subject_1, _2 ... প্রতিটা ঘরে একটা subject, dropdown থেকে বাছুন - কমা দিয়ে একাধিক লেখা যাবে না। কয়টা নিতে হবে তা Class → Subjects → Main Subject Count-এ group অনুযায়ী সেট করা; না মিললে শুধু সতর্ক করা হবে। যেমন Humanities-এ তিনটা কলামে তিনটা subject, Science-এ শুধু প্রথম কলাম।',
            'Main subject আর extra_optional_subject (4th subject)-এর dropdown রো-র class ও group দেখে শুধু সেই group-এর subject দেখায় - তাই আগে class ও group পূরণ করুন। Group পরে বদলালে আগের subject নিজে থেকে মোছে না, আবার বেছে নিন। (Microsoft Excel ও LibreOffice-এ কাজ করে; Google Sheets-এ এই dropdown আসে না, তবে import-এর সময় ঠিকই যাচাই হয়।)',
            'কোনো রো-র student খুঁজে না পেলে বা কোনো ঘরে ভুল থাকলে পুরো ফাইলের কিছুই আপডেট হবে না - ভুলগুলো দেখানো হবে।',
        ] : [
            '"Students" sheet-এর প্রথম রো (কলামের নাম) বদলাবেন না। দ্বিতীয় রো থেকে প্রতি রো-তে একজন student-এর তথ্য লিখুন। * চিহ্নিত কলাম অবশ্যই পূরণ করতে হবে।',
            'gender, class, section, group, blood_group, religion ও optional subject-এর ঘরে ক্লিক করলে dropdown আসবে - সেখান থেকে বেছে নিন। ID (1, 2, 3) নয়, নাম লিখতে হয়।',
            'Main subject: main_optional_subject_1, _2 ... প্রতিটা ঘরে একটা subject, dropdown থেকে বাছুন - কমা দিয়ে একাধিক লেখা যাবে না। কয়টা নিতে হবে তা Class → Subjects → Main Subject Count-এ group অনুযায়ী সেট করা; না মিললে শুধু সতর্ক করা হবে। যেমন Humanities-এ তিনটা কলামে তিনটা subject, Science-এ শুধু প্রথম কলাম।',
            'Main subject আর extra_optional_subject (4th subject)-এর dropdown রো-র class ও group দেখে শুধু সেই group-এর subject দেখায় - তাই আগে class ও group পূরণ করুন। Group পরে বদলালে আগের subject নিজে থেকে মোছে না, আবার বেছে নিন। (Microsoft Excel ও LibreOffice-এ কাজ করে; Google Sheets-এ এই dropdown আসে না, তবে import-এর সময় ঠিকই যাচাই হয়।)',
            'কোনো তথ্য না থাকলে ঘরটা খালি রাখুন - "NULL" লিখতে হবে না। NULL, N/A বা - লিখলেও খালি ধরা হবে।',
            'সব ক্লাসের ফাইলে section/group-এর dropdown-এ সব ক্লাসের নাম থাকে - student-এর ক্লাসে যেটা আছে সেটাই বাছুন, ভুল হলে import-এর সময় জানানো হবে।',
        ]));

        $this->writeRows($instructions, $instructionRows);
        $instructions->getStyle('1:1')->getFont()->setBold(true);

        $allowedValues = $spreadsheet->createSheet()->setTitle('Allowed Values');
        $this->writeRows($allowedValues, [['Column', 'Class', 'Group', 'Value (কপি করে বসান)'], ...$allowedValueRows]);
        $allowedValues->getStyle('1:1')->getFont()->setBold(true);

        $this->addDropdowns($spreadsheet, $students, array_keys($columns), $allowedValueRows, $class, $forUpdate ? [] : ImportStudentsFromSpreadsheetAction::prefilledValues($class));

        $spreadsheet->setActiveSheetIndex(0);

        return $spreadsheet;
    }

    /**
     * দৃশ্যমান sheet-গুলোর কলাম লেখা অনুযায়ী চওড়া করে xlsx হিসেবে সেভ করে।
     *
     * @return string xlsx ফাইলের binary content
     */
    public function save(Spreadsheet $spreadsheet): string
    {
        foreach ($spreadsheet->getAllSheets() as $sheet) {
            if ($sheet->getSheetState() !== Worksheet::SHEETSTATE_VISIBLE) {
                continue;
            }

            foreach (range(1, Coordinate::columnIndexFromString($sheet->getHighestColumn())) as $columnIndex) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($columnIndex))->setAutoSize(true);
            }
        }

        $path = tempnam(sys_get_temp_dir(), 'student-import-template');
        (new Xlsx($spreadsheet))->save($path);
        $spreadsheet->disconnectWorksheets();

        $contents = file_get_contents($path);
        unlink($path);

        return $contents;
    }

    /**
     * প্রতি রো-তে একটা করে মান, যাতে ঘরটা সরাসরি কপি করা যায় - নামগুলো সেই উৎস থেকেই আসে
     * যেখান থেকে import মেলায়, তাই এখানে যা আছে তা-ই import-এ গ্রহণযোগ্য।
     *
     * @return array<int, array{0: string, 1: string, 2: string, 3: string}>
     */
    private function allowedValueRows(?Classes $class): array
    {
        $rows = [];

        foreach (['gender' => Gender::class, 'blood_group' => BloodGroup::class, 'religion' => Religion::class] as $column => $enumClass) {
            foreach ($enumClass::cases() as $case) {
                /** @var BackedEnum $case */
                $rows[] = [$column, '', '', (string) $case->value];
            }
        }

        $classes = $class ? collect([$class]) : Classes::orderBy('order')->get();

        foreach ($classes as $schoolClass) {
            $rows[] = ['class', '', '', $schoolClass->name];
        }

        foreach ($classes as $schoolClass) {
            foreach (Section::dropdownOptionsByClass($schoolClass->id) as $sectionName) {
                $rows[] = ['section', $schoolClass->name, '', $sectionName];
            }

            $groups = $schoolClass->groups()->orderBy('groups.name')->pluck('groups.name', 'groups.id');

            foreach ($groups as $groupName) {
                $rows[] = ['group', $schoolClass->name, '', $groupName];
            }

            foreach ($groups as $groupId => $groupName) {
                foreach (ClassGroupSubject::mainOptionalSubjectOptions($schoolClass->id, $groupId) as $subjectName) {
                    $rows[] = [self::MAIN_SUBJECT_LIST, $schoolClass->name, $groupName, $subjectName];
                }

                foreach (ClassGroupSubject::extraOptionalSubjectOptions($schoolClass->id, $groupId) as $subjectName) {
                    $rows[] = [self::EXTRA_SUBJECT_LIST, $schoolClass->name, $groupName, $subjectName];
                }
            }
        }

        return $rows;
    }

    /**
     * Students sheet-এর dropdown কলামগুলোতে লুকানো Lists sheet থেকে তালিকা বসায়।
     * তালিকার বাইরের মান দিলে Excel থামিয়ে দেয়; ঘর খালি রাখা যায়।
     *
     * gender, class, section, group ইত্যাদির তালিকা সব রো-তে একই। কিন্তু main
     * subject (main_optional_subject_N) আর 4th subject-এর তালিকা রো-র class ও group
     * অনুযায়ী বদলায়: Lists sheet-এ "class|group|ধরন" key আর subject পাশাপাশি,
     * key অনুযায়ী সাজানো থাকে, আর dropdown-এর সূত্র OFFSET + MATCH দিয়ে ওই
     * রো-র key-এর অংশটুকু বের করে।
     *
     * @param  list<string>  $columnNames
     * @param  array<int, array{0: string, 1: string, 2: string, 3: string}>  $allowedValueRows
     * @param  array<string, string|int>  $prefilledValues  প্রথম student রো-তে আগে থেকে লেখা মান
     */
    private function addDropdowns(Spreadsheet $spreadsheet, Worksheet $students, array $columnNames, array $allowedValueRows, ?Classes $class, array $prefilledValues): void
    {
        $listsSheet = $spreadsheet->createSheet()->setTitle(self::LISTS_SHEET);
        $listsSheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

        $allowedValues = collect($allowedValueRows);
        $lists = $allowedValues
            ->reject(fn (array $row): bool => in_array($row[0], [self::MAIN_SUBJECT_LIST, self::EXTRA_SUBJECT_LIST], true))
            ->groupBy(0)
            ->map(fn (Collection $rows): Collection => $rows->pluck(3)->unique()->values());

        $lastRow = ImportStudentsFromSpreadsheetAction::MAX_ROWS + 1;
        $listColumnIndex = 0;

        foreach ($columnNames as $index => $name) {
            $studentColumn = Coordinate::stringFromColumnIndex($index + 1);

            if (array_key_exists($name, $prefilledValues)) {
                $students->setCellValue("{$studentColumn}2", $prefilledValues[$name]);
            }

            if (in_array($name, self::TEXT_COLUMNS, true)) {
                $students->getStyle("{$studentColumn}2:{$studentColumn}{$lastRow}")
                    ->getNumberFormat()
                    ->setFormatCode(NumberFormat::FORMAT_TEXT);
            }

            $options = $lists->get($name);

            if ($options === null || $options->isEmpty()) {
                continue;
            }

            $listColumn = Coordinate::stringFromColumnIndex(++$listColumnIndex);
            $listsSheet->setCellValue("{$listColumn}1", $name);

            foreach ($options->values() as $offset => $option) {
                $listsSheet->setCellValueExplicit("{$listColumn}".($offset + 2), $option, DataType::TYPE_STRING);
            }

            $students->setDataValidation(
                "{$studentColumn}2:{$studentColumn}{$lastRow}",
                $this->listValidation($name, sprintf("'%s'!\$%s\$2:\$%s\$%d", self::LISTS_SHEET, $listColumn, $listColumn, $options->count() + 1)),
            );
        }

        $subjectRows = $allowedValues
            ->filter(fn (array $row): bool => in_array($row[0], [self::MAIN_SUBJECT_LIST, self::EXTRA_SUBJECT_LIST], true))
            ->map(fn (array $row): array => [Str::lower("{$row[1]}|{$row[2]}|{$row[0]}"), $row[3]])
            ->unique(fn (array $row): string => $row[0].'|'.$row[1])
            ->sortBy(0)
            ->values();

        $classColumnIndex = array_search('class', $columnNames, true);
        $groupColumnIndex = array_search('group', $columnNames, true);

        if ($subjectRows->isEmpty() || $classColumnIndex === false || $groupColumnIndex === false) {
            return;
        }

        $keyColumn = Coordinate::stringFromColumnIndex(++$listColumnIndex);
        $valueColumn = Coordinate::stringFromColumnIndex(++$listColumnIndex);
        $listsSheet->setCellValue("{$keyColumn}1", 'subject key (class|group|list)');
        $listsSheet->setCellValue("{$valueColumn}1", 'subject');

        foreach ($subjectRows as $offset => [$key, $subjectName]) {
            $listsSheet->setCellValueExplicit("{$keyColumn}".($offset + 2), $key, DataType::TYPE_STRING);
            $listsSheet->setCellValueExplicit("{$valueColumn}".($offset + 2), $subjectName, DataType::TYPE_STRING);
        }

        $classCell = '$'.Coordinate::stringFromColumnIndex($classColumnIndex + 1).'2';
        $groupCell = '$'.Coordinate::stringFromColumnIndex($groupColumnIndex + 1).'2';
        $classExpression = $class
            ? sprintf('IF(%s="","%s",%s)', $classCell, str_replace('"', '""', $class->name), $classCell)
            : $classCell;

        foreach ($columnNames as $index => $name) {
            $listName = match (true) {
                str_starts_with($name, ImportStudentsFromSpreadsheetAction::MAIN_OPTIONAL_COLUMN_PREFIX) => self::MAIN_SUBJECT_LIST,
                $name === self::EXTRA_SUBJECT_LIST => self::EXTRA_SUBJECT_LIST,
                default => null,
            };

            if ($listName === null) {
                continue;
            }

            $key = sprintf('%s&"|"&%s&"|%s"', $classExpression, $groupCell, $listName);
            $keyRange = sprintf("'%s'!\$%s:\$%s", self::LISTS_SHEET, $keyColumn, $keyColumn);
            $studentColumn = Coordinate::stringFromColumnIndex($index + 1);

            $students->setDataValidation(
                "{$studentColumn}2:{$studentColumn}{$lastRow}",
                $this->listValidation($name, sprintf(
                    "OFFSET('%s'!\$%s\$1,MATCH(%s,%s,0)-1,1,COUNTIF(%s,%s),1)",
                    self::LISTS_SHEET,
                    $keyColumn,
                    $key,
                    $keyRange,
                    $keyRange,
                    $key,
                )),
            );
        }
    }

    private function listValidation(string $columnName, string $source): DataValidation
    {
        $isSubject = str_starts_with($columnName, ImportStudentsFromSpreadsheetAction::MAIN_OPTIONAL_COLUMN_PREFIX)
            || $columnName === self::EXTRA_SUBJECT_LIST;

        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST)
            ->setErrorStyle(DataValidation::STYLE_STOP)
            ->setAllowBlank(true)
            ->setShowDropDown(true)
            ->setShowErrorMessage(true)
            ->setErrorTitle('ভুল মান')
            ->setError($isSubject
                ? "{$columnName}-এর জন্য dropdown থেকে একটা subject বেছে নিন। Dropdown খালি হলে আগে class ও group পূরণ করুন।"
                : "{$columnName}-এর জন্য dropdown থেকে একটা মান বেছে নিন।")
            ->setFormula1($source);

        return $validation;
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     */
    private function writeRows(Worksheet $sheet, array $rows): void
    {
        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($row) as $columnIndex => $value) {
                $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($columnIndex + 1).($rowIndex + 1), $value, DataType::TYPE_STRING);
            }
        }
    }
}
