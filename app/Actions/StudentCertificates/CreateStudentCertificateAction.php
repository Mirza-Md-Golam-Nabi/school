<?php

namespace App\Actions\StudentCertificates;

use App\Enums\CertificateStatus;
use App\Enums\StudentCertificateType;
use App\Enums\StudentStatus;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\CertificateText;
use Illuminate\Support\Carbon;

/**
 * Writes the text of a certificate in both languages and saves it - the last
 * step of issuing any type. Call IssueStudentCertificateAction or
 * IssueTestimonialAction, which check the details first.
 */
class CreateStudentCertificateAction
{
    /**
     * @param  array<string, mixed>  $attributes  the type's own columns and the class snapshot
     */
    public function handle(StudentProfile $student, StudentCertificateType $type, array $attributes, Carbon|string|null $issueDate, User $issuedBy): StudentCertificate
    {
        $certificate = new StudentCertificate([
            'student_id' => $student->id,
            'type' => $type,
            'issue_date' => Carbon::parse($issueDate ?? today()),
            'is_current_student' => ($student->status ?? StudentStatus::Active) === StudentStatus::Active,
            'student_name' => $student->user?->name ?? $student->name_bn ?? '-',
            'father_name' => $student->father_name,
            'status' => CertificateStatus::Issued,
            'issued_by' => $issuedBy->id,
            ...$attributes,
        ]);

        $certificate->loadMissing(['student.user', 'class', 'section', 'group']);
        $certificate->content = CertificateText::contentFor($certificate);
        $certificate->save();

        return $certificate;
    }
}
