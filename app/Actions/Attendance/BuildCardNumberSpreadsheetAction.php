<?php

namespace App\Actions\Attendance;

use App\Actions\BuildStudentImportTemplateAction;
use App\Enums\CardListFilter;
use App\Enums\CardListOrder;
use App\Models\AttendanceDevice;
use App\Models\StaffProfile;
use App\Models\StudentProfile;
use App\Models\TeacherProfile;
use Illuminate\Database\Eloquent\Model;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BuildCardNumberSpreadsheetAction
{
    public const ID_COLUMN = 'ID';

    public const CARD_COLUMN = 'Card Number';

    /**
     * What an ID cell starts with ("student-12"), per kind of person.
     *
     * @var array<string, class-string<Model>>
     */
    public const PERSON_PREFIXES = [
        'student' => StudentProfile::class,
        'teacher' => TeacherProfile::class,
        'staff' => StaffProfile::class,
    ];

    private const MAX_SHEET_TITLE = 31;

    public function __construct(
        private BuildCardRosterAction $buildRoster,
        private BuildStudentImportTemplateAction $template,
    ) {}

    /**
     * An Excel file to fill card numbers in, one sheet per class and one each for
     * teachers and staff. Numbers already saved are filled in; the ID column is how
     * ImportCardNumbersAction finds the person again. A device's own file also shows
     * the enroll IDs of that device.
     *
     * @param  array<int, string>  $audiences  Keys of BuildCardRosterAction::audienceOptions().
     * @return string|null xlsx contents, or null when nobody matches
     */
    public function handle(array $audiences, CardListFilter $filter, CardListOrder $order = CardListOrder::SectionWise, ?AttendanceDevice $device = null): ?string
    {
        $groups = $this->buildRoster->handle($audiences, $filter, $order, $device);

        if ($groups === []) {
            return null;
        }

        $spreadsheet = new Spreadsheet;
        $spreadsheet->removeSheetByIndex(0);

        foreach ($groups as $group) {
            $headers = $group['is_student']
                ? [self::ID_COLUMN, 'Roll', 'Name', 'Section', 'Group', self::CARD_COLUMN]
                : [self::ID_COLUMN, 'Name', 'Designation', self::CARD_COLUMN];

            if ($device) {
                array_splice($headers, -1, 0, 'Enroll ID');
            }

            $sheet = new Worksheet($spreadsheet, $this->sheetTitle($spreadsheet, $group['title']));
            $spreadsheet->addSheet($sheet);

            // Everything is text, so Excel never rounds a card number or eats its zeros.
            $sheet->getStyle([1, 1, count($headers), $group['people']->count() + 1])->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
            $sheet->getStyle('1:1')->getFont()->setBold(true);
            $sheet->freezePane('A2');

            foreach ([$headers, ...$group['people']->map(fn (Model $person): array => $this->row($person, $device !== null))] as $rowOffset => $values) {
                foreach ($values as $columnOffset => $value) {
                    if (filled($value)) {
                        $sheet->setCellValueExplicit([$columnOffset + 1, $rowOffset + 1], (string) $value, DataType::TYPE_STRING);
                    }
                }
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        return $this->template->save($spreadsheet);
    }

    /**
     * @return array<int, string|int|null>
     */
    private function row(Model $person, bool $withEnrollId): array
    {
        $id = array_search($person::class, self::PERSON_PREFIXES, true).'-'.$person->getKey();

        $details = $person instanceof StudentProfile
            ? [$id, $person->roll_no, $person->user?->name, $person->section?->name, $person->group?->name]
            : [$id, $person->user?->name, $person->designation];

        return [...$details, ...($withEnrollId ? [$person->deviceEnrollments->first()?->enroll_id] : []), $person->cardNumber()];
    }

    /**
     * Excel allows 31 characters without : \ / ? * [ ] and no two equal titles.
     */
    private function sheetTitle(Spreadsheet $spreadsheet, string $title): string
    {
        $clean = trim(str_replace([':', '\\', '/', '?', '*', '[', ']', "'"], ' ', $title));
        $base = $clean === '' ? 'Class' : $clean;
        $unique = mb_substr($base, 0, self::MAX_SHEET_TITLE);

        for ($number = 2; $spreadsheet->sheetNameExists($unique); $number++) {
            $unique = mb_substr($base, 0, self::MAX_SHEET_TITLE - strlen(" {$number}"))." {$number}";
        }

        return $unique;
    }
}
