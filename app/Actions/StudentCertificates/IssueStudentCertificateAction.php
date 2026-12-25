<?php

namespace App\Actions\StudentCertificates;

use App\Enums\CertificatePurpose;
use App\Enums\CertificateStatus;
use App\Enums\StudentCertificateType;
use App\Enums\StudentStatus;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\CertificateText;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Issues a studentship certificate to a current or former student, as many
 * times as needed. The student's status and login stay as they are.
 */
class IssueStudentCertificateAction
{
    /**
     * @param  array{purpose?: ?CertificatePurpose, purpose_note?: ?string, issue_date?: Carbon|string|null}  $data
     */
    public function handle(StudentProfile $student, StudentCertificateType $type, array $data, User $issuedBy): StudentCertificate
    {
        $purpose = $data['purpose'] ?? null;
        $purposeNote = $purpose === CertificatePurpose::Other ? trim((string) ($data['purpose_note'] ?? '')) : null;

        if ($purposeNote === '') {
            throw ValidationException::withMessages(['purpose_note' => '"অন্যান্য" বাছলে কাজটি লিখতে হবে।']);
        }

        $certificate = new StudentCertificate([
            'student_id' => $student->id,
            'type' => $type,
            'issue_date' => Carbon::parse($data['issue_date'] ?? today()),
            'purpose' => $purpose,
            'purpose_note' => $purposeNote,
            'is_current_student' => ($student->status ?? StudentStatus::Active) === StudentStatus::Active,
            'class_id' => $student->current_class_id,
            'section_id' => $student->current_section_id,
            'group_id' => $student->current_group_id,
            'roll_no' => $student->roll_no,
            'session_year' => $student->session_year,
            'batch_session_year' => $student->batch_session_year,
            'student_name' => $student->user?->name ?? $student->name_bn ?? '-',
            'father_name' => $student->father_name,
            'status' => CertificateStatus::Issued,
            'issued_by' => $issuedBy->id,
        ]);

        $certificate->loadMissing(['student.user', 'class', 'section', 'group']);
        $certificate->content = CertificateText::contentFor($certificate);
        $certificate->save();

        return $certificate;
    }
}
