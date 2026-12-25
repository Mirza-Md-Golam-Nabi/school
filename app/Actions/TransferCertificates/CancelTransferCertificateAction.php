<?php

namespace App\Actions\TransferCertificates;

use App\Enums\StudentStatus;
use App\Models\TransferCertificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cancels a transfer certificate issued by mistake: the verification page
 * then reports it as cancelled, and the student goes back to the status they
 * had before (and can log in again).
 */
class CancelTransferCertificateAction
{
    public function handle(TransferCertificate $certificate, string $reason, User $cancelledBy): void
    {
        DB::transaction(function () use ($certificate, $reason, $cancelledBy): void {
            $certificate->cancel($reason, $cancelledBy);

            $student = $certificate->student;

            if ($student?->status === StudentStatus::Transferred) {
                $student->update(['status' => $certificate->previous_student_status]);
                $student->user?->update(['is_active' => true]);
            }
        });
    }
}
