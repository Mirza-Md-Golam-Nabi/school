<?php

namespace App\Actions\TransferCertificates;

use App\Actions\BuildStudentFeeSummaryAction;
use App\Enums\StudentConduct;
use App\Enums\StudentStatus;
use App\Enums\TransferCertificateReason;
use App\Enums\TransferCertificateStatus;
use App\Models\StudentMeritRanking;
use App\Models\StudentProfile;
use App\Models\TransferCertificate;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Issues a student's transfer certificate. The class, roll, last result and
 * fee dues are copied onto it as they are today, so a reprint shows what was
 * issued. Unpaid fees never block it - they only keep the "all dues cleared"
 * line off the certificate. The student becomes Transferred and can no
 * longer log in.
 */
class IssueTransferCertificateAction
{
    public function __construct(private BuildStudentFeeSummaryAction $feeSummary) {}

    /**
     * @param  array{reason: TransferCertificateReason, reason_note?: ?string, conduct: StudentConduct, leaving_date: Carbon|string, issue_date?: Carbon|string|null}  $data
     */
    public function handle(StudentProfile $student, array $data, User $issuedBy): TransferCertificate
    {
        if ($student->transferCertificates()->issued()->exists()) {
            throw ValidationException::withMessages(['reason' => 'এই শিক্ষার্থীর একটি বৈধ TC আগেই দেওয়া হয়েছে।']);
        }

        $reasonNote = filled($data['reason_note'] ?? null) ? trim($data['reason_note']) : null;

        if ($data['reason'] === TransferCertificateReason::Other && $reasonNote === null) {
            throw ValidationException::withMessages(['reason_note' => '"অন্যান্য" কারণ দিলে বিস্তারিত লিখতে হবে।']);
        }

        $lastResult = $this->lastPublishedResult($student);

        return DB::transaction(function () use ($student, $data, $issuedBy, $reasonNote, $lastResult): TransferCertificate {
            $certificate = TransferCertificate::create([
                'student_id' => $student->id,
                'issue_date' => Carbon::parse($data['issue_date'] ?? today()),
                'leaving_date' => Carbon::parse($data['leaving_date']),
                'reason' => $data['reason'],
                'reason_note' => $reasonNote,
                'conduct' => $data['conduct'],
                'class_id' => $student->current_class_id,
                'section_id' => $student->current_section_id,
                'group_id' => $student->current_group_id,
                'roll_no' => $student->roll_no,
                'session_year' => $student->session_year,
                'batch_session_year' => $student->batch_session_year,
                'last_exam' => $lastResult['exam'] ?? null,
                'last_gpa' => $lastResult['gpa'] ?? null,
                'dues_amount' => $this->feeSummary->handle($student)['totalDue'],
                'status' => TransferCertificateStatus::Issued,
                'previous_student_status' => $student->status ?? StudentStatus::Active,
                'issued_by' => $issuedBy->id,
            ]);

            $student->update(['status' => StudentStatus::Transferred]);
            $student->user?->update(['is_active' => false]);

            return $certificate;
        });
    }

    /**
     * The newest published exam the student has a result for.
     *
     * @return array{exam: string, gpa: ?float}|null
     */
    private function lastPublishedResult(StudentProfile $student): ?array
    {
        $ranking = StudentMeritRanking::query()
            ->where('student_id', $student->id)
            ->whereHas('exam', fn ($query) => $query->where('is_published', true))
            ->with('exam.examType')
            ->latest('id')
            ->first();

        if (! $ranking) {
            return null;
        }

        return [
            'exam' => trim(($ranking->exam?->examType?->name ?? 'Exam').' '.($ranking->exam?->session_label ?? '')),
            'gpa' => $ranking->gpa,
        ];
    }
}
