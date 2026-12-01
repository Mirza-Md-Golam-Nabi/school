<?php

namespace App\Actions;

use App\Enums\AddressType;
use App\Enums\OptionalSubjectRole;
use App\Models\Address;
use App\Models\Classes;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Collection;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class ExportStudentsForUpdateAction
{
    /**
     * যে কলামগুলো সংখ্যা হিসেবে লেখা হয় - বাকি সব Text, যাতে Excel কিছু বদলে না ফেলে।
     *
     * @var array<int, string>
     */
    private const NUMBER_COLUMNS = ['roll_no', 'session_year', 'registration_no'];

    public function __construct(private BuildStudentImportTemplateAction $buildTemplate) {}

    /**
     * একটা ক্লাসের (চাইলে একটা section-এর) চলতি সেশনের active student-দের বর্তমান
     * তথ্যসহ Excel ফাইল - import ফাইলের কলাম আর dropdown-সহ। ইউজার খালি ঘর পূরণ বা
     * ভুল ঠিক করে UpdateStudentsFromSpreadsheetAction দিয়ে আবার আপলোড করে।
     *
     * @return string xlsx ফাইলের binary content
     */
    public function handle(Classes $class, ?int $sectionId = null): string
    {
        $spreadsheet = $this->buildTemplate->build($class, forUpdate: true);
        $sheet = $spreadsheet->getSheetByName(BuildStudentImportTemplateAction::STUDENTS_SHEET);
        $columnNames = array_keys(ImportStudentsFromSpreadsheetAction::COLUMNS);

        foreach ($this->students($class, $sectionId)->values() as $offset => $student) {
            $row = $this->rowFor($student, $class);

            foreach ($columnNames as $index => $name) {
                $value = $row[$name] ?? null;

                if ($value === null || $value === '') {
                    continue;
                }

                $cell = Coordinate::stringFromColumnIndex($index + 1).($offset + 2);

                if (in_array($name, self::NUMBER_COLUMNS, true)) {
                    $sheet->setCellValueExplicit($cell, (int) $value, DataType::TYPE_NUMERIC);
                } else {
                    $sheet->setCellValueExplicit($cell, (string) $value, DataType::TYPE_STRING);
                }
            }
        }

        return $this->buildTemplate->save($spreadsheet);
    }

    /**
     * @return Collection<int, StudentProfile>
     */
    private function students(Classes $class, ?int $sectionId): Collection
    {
        return StudentProfile::query()
            ->active()
            ->where('current_class_id', $class->id)
            ->when($sectionId, fn ($query) => $query->where('current_section_id', $sectionId))
            ->inCurrentSession()
            ->with(['user', 'section', 'group', 'addresses', 'optionalSubjects.subject'])
            ->orderBy('session_year')
            ->orderBy('current_section_id')
            ->orderBy('roll_no')
            ->get();
    }

    /**
     * Import-এর কলামের নাম => student-এর বর্তমান মান, import যে রূপে পড়ে সেই রূপে।
     *
     * @return array<string, string|int|null>
     */
    private function rowFor(StudentProfile $student, Classes $class): array
    {
        $presentAddress = $student->addresses->first(fn (Address $address): bool => $address->type === AddressType::Present);
        $permanentAddress = $student->addresses->first(fn (Address $address): bool => $address->type === AddressType::Permanent);

        $optionalSubject = fn (OptionalSubjectRole $role): ?string => $student->optionalSubjects
            ->first(fn (StudentOptionalSubject $choice): bool => $choice->class_id === $class->id && $choice->role === $role)
            ?->subject?->display_name;

        $englishName = $student->user?->name;

        return [
            'roll_no' => $student->roll_no,
            'name_bn' => $student->name_bn,
            'name' => $englishName !== $student->name_bn ? $englishName : null,
            'class' => $class->name,
            'section' => $student->section?->name,
            'group' => $student->group?->name,
            'session_year' => $student->session_year,
            'gender' => $student->gender?->value,
            'registration_no' => $student->registration_no,
            'admission_date' => $student->admission_date?->format('Y-m-d'),
            'date_of_birth' => $student->date_of_birth?->format('Y-m-d'),
            'birth_certificate_no' => $student->birth_certificate_no,
            'blood_group' => $student->blood_group?->value,
            'religion' => $student->religion?->value,
            'nationality' => $student->nationality,
            'father_name' => $student->father_name,
            'father_occupation' => $student->father_occupation,
            'mother_name' => $student->mother_name,
            'mother_occupation' => $student->mother_occupation,
            'guardian_name' => $student->guardian_name,
            'guardian_relation' => $student->guardian_relation,
            'guardian_occupation' => $student->guardian_occupation,
            'guardian_phone' => $student->guardian_phone,
            'present_address' => $presentAddress?->address,
            'permanent_address' => $permanentAddress?->address ?? ($presentAddress?->is_same ? $presentAddress->address : null),
            'main_optional_subject' => $optionalSubject(OptionalSubjectRole::MainOptional),
            'extra_optional_subject' => $optionalSubject(OptionalSubjectRole::ExtraOptional),
        ];
    }
}
