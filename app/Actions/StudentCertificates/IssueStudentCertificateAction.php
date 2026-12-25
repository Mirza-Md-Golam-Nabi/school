<?php

namespace App\Actions\StudentCertificates;

use App\Enums\CertificatePurpose;
use App\Enums\StudentCertificateType;
use App\Models\StudentCertificate;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * Issues a studentship certificate to a current or former student, as many
 * times as needed. The student's status and login stay as they are.
 */
class IssueStudentCertificateAction
{
    public function __construct(private CreateStudentCertificateAction $createCertificate) {}

    /**
     * @param  array{purpose?: ?CertificatePurpose, purpose_note?: ?string, issue_date?: Carbon|string|null}  $data
     */
    public function handle(StudentProfile $student, array $data, User $issuedBy): StudentCertificate
    {
        $purpose = $data['purpose'] ?? null;
        $purposeNote = $purpose === CertificatePurpose::Other ? trim((string) ($data['purpose_note'] ?? '')) : null;

        if ($purposeNote === '') {
            throw ValidationException::withMessages(['purpose_note' => '"অন্যান্য" বাছলে কাজটি লিখতে হবে।']);
        }

        return $this->createCertificate->handle($student, StudentCertificateType::Studentship, [
            'purpose' => $purpose,
            'purpose_note' => $purposeNote,
            'class_id' => $student->current_class_id,
            'section_id' => $student->current_section_id,
            'group_id' => $student->current_group_id,
            'roll_no' => $student->roll_no,
            'session_year' => $student->session_year,
            'batch_session_year' => $student->batch_session_year,
        ], $data['issue_date'] ?? null, $issuedBy);
    }
}
