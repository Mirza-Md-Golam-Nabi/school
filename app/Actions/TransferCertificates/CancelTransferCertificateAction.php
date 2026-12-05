<?php

namespace App\Actions\TransferCertificates;

use App\Enums\StudentStatus;
use App\Enums\TransferCertificateStatus;
use App\Models\TransferCertificate;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancels a transfer certificate issued by mistake: the verification page
 * then reports it as cancelled, and the student goes back to the status they
 * had before (and can log in again).
 */
class CancelTransferCertificateAction
{
    public function handle(TransferCertificate $certificate, string $reason, User $cancelledBy): void
    {
        $reason = trim($reason);

        if (! $certificate->isIssued()) {
            throw ValidationException::withMessages(['cancel_reason' => 'এই TC আগেই বাতিল করা হয়েছে।']);
        }

        if ($reason === '') {
            throw ValidationException::withMessages(['cancel_reason' => 'বাতিলের কারণ লিখতে হবে।']);
        }

        DB::transaction(function () use ($certificate, $reason, $cancelledBy): void {
            $certificate->update([
                'status' => TransferCertificateStatus::Cancelled,
                'cancelled_at' => now(),
                'cancelled_by' => $cancelledBy->id,
                'cancel_reason' => $reason,
            ]);

            $student = $certificate->student;

            if ($student?->status === StudentStatus::Transferred) {
                $student->update(['status' => $certificate->previous_student_status]);
                $student->user?->update(['is_active' => true]);
            }
        });
    }
}
