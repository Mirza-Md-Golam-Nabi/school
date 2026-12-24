<?php

namespace App\Actions;

use App\Enums\PromotionStatus;
use App\Enums\StudentStatus;
use App\Models\Classes;
use App\Models\StudentClassHistory;
use App\Models\StudentFeeInvoice;
use App\Models\StudentOptionalSubject;
use App\Models\StudentProfile;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Takes back a wrong promotion: the student goes back to the class, section,
 * group, roll and session they had before it, and the invoices made for them
 * since (which carry no payment) are removed. Only the student's latest
 * promotion can be undone, and only while nothing was paid since.
 */
class UndoStudentPromotionAction
{
    /**
     * The student's latest promotion, when it can still be undone.
     */
    public function undoablePromotion(StudentProfile $student): ?StudentClassHistory
    {
        $history = StudentClassHistory::query()
            ->where('student_id', $student->id)
            ->latest('id')
            ->first();

        if (! $history) {
            return null;
        }

        $advanced = in_array($history->status, [PromotionStatus::Promoted, PromotionStatus::Repeated], true);

        $stillAsPromoted = $advanced
            ? $student->status === StudentStatus::Active && (int) $student->session_year === $history->session_year + 1
            : $student->status !== StudentStatus::Active && (int) $student->session_year === $history->session_year;

        return $stillAsPromoted ? $history : null;
    }

    /**
     * Why the promotion cannot be undone, or null when it can.
     */
    public function blockingReason(StudentProfile $student): ?string
    {
        $history = $this->undoablePromotion($student);

        if (! $history) {
            return 'এই student-এর ফেরানোর মতো কোনো promotion নেই।';
        }

        if ($this->invoicesSince($history)->contains(fn (StudentFeeInvoice $invoice): bool => $invoice->payments_count > 0)) {
            return 'Promote-এর পর এই student-এর ইনভয়েসে টাকা নেওয়া হয়েছে। আগে সেই পেমেন্ট মুছে ফেলুন, তারপর ফেরান।';
        }

        return null;
    }

    /**
     * @throws ValidationException when the promotion cannot be undone
     */
    public function handle(StudentProfile $student, ?int $undoneBy): StudentClassHistory
    {
        $reason = $this->blockingReason($student);

        if ($reason !== null) {
            throw ValidationException::withMessages(['student' => $reason]);
        }

        $history = $this->undoablePromotion($student);
        $promotedToClassId = $student->current_class_id;

        DB::transaction(function () use ($student, $history, $promotedToClassId): void {
            $removedInvoices = $this->invoicesSince($history);
            $removedInvoices->each(fn (StudentFeeInvoice $invoice) => $invoice->delete());

            if ($promotedToClassId !== $history->class_id
                && in_array($history->status, [PromotionStatus::Promoted, PromotionStatus::Repeated], true)) {
                StudentOptionalSubject::query()
                    ->where('student_id', $student->id)
                    ->where('class_id', $promotedToClassId)
                    ->delete();
            }

            $student->update([
                'current_class_id' => $history->class_id,
                'current_section_id' => $history->section_id,
                'current_group_id' => $history->group_id,
                'roll_no' => $history->roll_no,
                'session_year' => $history->session_year,
                'batch_session_year' => $this->batchSessionBefore($history),
                'status' => StudentStatus::Active,
            ]);

            $history->delete();

            $this->logUndo($student, $history, $promotedToClassId, $removedInvoices->count());
        });

        return $history;
    }

    /**
     * Invoices made for the student since the promotion - with their payment counts.
     *
     * @return Collection<int, StudentFeeInvoice>
     */
    private function invoicesSince(StudentClassHistory $history): Collection
    {
        return StudentFeeInvoice::query()
            ->where('student_id', $history->student_id)
            ->where('created_at', '>=', $history->created_at)
            ->withCount('payments')
            ->get();
    }

    /**
     * Rows written before the batch session was kept in the history fall
     * back to the regular batch of the class the student goes back to.
     */
    private function batchSessionBefore(StudentClassHistory $history): ?int
    {
        if ($history->batch_session_year !== null) {
            return $history->batch_session_year;
        }

        $class = Classes::withTrashed()->find($history->class_id);

        return $class?->hasBatchSession()
            ? $class->batchSessionForAcademicYear($history->session_year)
            : null;
    }

    private function logUndo(StudentProfile $student, StudentClassHistory $history, ?int $promotedToClassId, int $removedInvoiceCount): void
    {
        $fromClass = Classes::withTrashed()->find($promotedToClassId)?->name ?? '-';
        $backToClass = Classes::withTrashed()->find($history->class_id)?->name ?? '-';
        $studentName = $student->user?->name ?? "#{$student->id}";

        activity('student_promotion')
            ->performedOn($student)
            ->event('promotion_undone')
            ->withProperties([
                'attributes' => [
                    'status' => $history->status->value,
                    'from_class_id_label' => $fromClass,
                    'back_to_class_id_label' => $backToClass,
                    'roll_no' => $history->roll_no,
                    'session_year' => $history->session_year,
                    'removed_invoice_count' => $removedInvoiceCount,
                ],
            ])
            ->log("Undid the promotion of {$studentName}: back from {$fromClass} to {$backToClass} (roll {$history->roll_no}, session {$history->session_year}) - {$removedInvoiceCount} unpaid invoice(s) removed.");
    }
}
