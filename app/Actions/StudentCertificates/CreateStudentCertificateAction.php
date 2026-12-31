<?php

namespace App\Actions\StudentCertificates;

use App\Actions\BuildStudentFeeSummaryAction;
use App\Enums\CertificateStatus;
use App\Enums\StudentCertificateType;
use App\Enums\StudentStatus;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\CertificateSettings;
use App\Support\CertificateText;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Writes the text of a certificate in both languages and saves it - the last
 * step of issuing any type. Call IssueStudentCertificateAction or
 * IssueTestimonialAction, which check the details first. Unpaid fees block it
 * only when the school chose so in Certificate Settings.
 */
class CreateStudentCertificateAction
{
    public function __construct(private BuildStudentFeeSummaryAction $feeSummary) {}

    /**
     * @param  array<string, mixed>  $attributes  the type's own columns and the class snapshot
     */
    public function handle(StudentProfile $student, StudentCertificateType $type, array $attributes, Carbon|string|null $issueDate, User $issuedBy): StudentCertificate
    {
        if (CertificateSettings::blocksOnDues() && ($due = $this->feeSummary->handle($student)['totalDue']) > 0) {
            throw ValidationException::withMessages(['type' => 'বকেয়া ফি '.number_format($due, 2).' টাকা থাকায় দেওয়া যাবে না।']);
        }

        $certificate = new StudentCertificate([
            'student_id' => $student->id,
            'type' => $type,
            'issue_date' => Carbon::parse($issueDate ?? today()),
            'is_current_student' => ($student->status ?? StudentStatus::Active) === StudentStatus::Active,
            'student_name' => $student->user?->name ?? $student->name_bn ?? '-',
            'father_name' => $student->fatherNameIn('en'),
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
