<?php

namespace App\Actions;

use App\Enums\AddressType;
use App\Models\Address;
use App\Models\StudentProfile;
use App\Support\Concerns\BuildsMpdfDocuments;
use App\Support\PdfImage;
use Illuminate\Support\Collection;

class BuildStudentProfilePdfAction
{
    use BuildsMpdfDocuments;

    public function __construct(private BuildStudentSubjectListAction $subjectList) {}

    /**
     * One student's profile on an A4 page - the same information as the
     * profile View page (academic, personal, guardian, address, subjects),
     * without the fee summary.
     */
    public function handle(StudentProfile $student): string
    {
        $mpdf = $this->makeMpdf();

        $mpdf->WriteHTML(view('documents.student-profile', $this->viewData($student))->render());

        return $this->outputMpdfString($mpdf);
    }

    /**
     * @return array{student: StudentProfile, photoSrc: string, sections: array<string, array<string, string>>, subjectGroups: Collection<int, array<string, mixed>>}
     */
    public function viewData(StudentProfile $student): array
    {
        $student->loadMissing(['user', 'class', 'section', 'group', 'addresses']);

        $addressOf = fn (AddressType $type): string => $student->addresses
            ->first(fn (Address $address): bool => $address->type === $type)?->address ?: '-';

        return [
            'student' => $student,
            'photoSrc' => PdfImage::path($student->photo) ?? $student->placeholderPhotoPath(),
            'sections' => $this->sections($student, $addressOf),
            'subjectGroups' => collect($this->subjectList->handle($student))
                ->reject(fn (array $group): bool => $group['hideWhenEmpty'] && $group['subjects']->isEmpty())
                ->values(),
        ];
    }

    /**
     * Label => value rows, grouped under their heading.
     *
     * @param  callable(AddressType): string  $addressOf
     * @return array<string, array<string, string>>
     */
    private function sections(StudentProfile $student, callable $addressOf): array
    {
        return [
            'Academic' => [
                'Student ID' => $student->idCardNumber(),
                'Roll No' => sprintf('%02d', $student->roll_no),
                'Registration No' => $student->registration_no ?: '-',
                'Class' => $student->class?->name ?? '-',
                'Section' => $student->section?->name ?? '-',
                'Group' => $student->group?->name ?? '-',
                'Session' => $student->session_label ?: '-',
                'Admission Date' => $student->admission_date?->format('d/m/Y') ?? '-',
                'Status' => $student->status?->getLabel() ?? '-',
            ],
            'Personal' => [
                'Gender' => $student->gender?->getLabel() ?? '-',
                'Date of Birth' => $student->date_of_birth?->format('d/m/Y') ?? '-',
                'Blood Group' => $student->blood_group?->getLabel() ?? '-',
                'Religion' => $student->religion?->getLabel() ?? '-',
                'Nationality' => $student->nationality ?: '-',
                'Birth Certificate No' => $student->birth_certificate_no ?: '-',
            ],
            'Father' => [
                'Name (Bangla)' => $student->father_name_bn ?: '-',
                'Name (English)' => $student->father_name ?: '-',
                'Occupation' => $student->father_occupation ?: '-',
            ],
            'Mother' => [
                'Name (Bangla)' => $student->mother_name_bn ?: '-',
                'Name (English)' => $student->mother_name ?: '-',
                'Occupation' => $student->mother_occupation ?: '-',
            ],
            'Guardian' => [
                'Name' => $student->guardian_name ?: '-',
                'Relation' => $student->guardian_relation ?: '-',
                'Occupation' => $student->guardian_occupation ?: '-',
                'Phone' => $student->guardian_phone ?: '-',
            ],
            'Address' => [
                'Present Address' => $addressOf(AddressType::Present),
                'Permanent Address' => $addressOf(AddressType::Permanent),
            ],
        ];
    }
}
