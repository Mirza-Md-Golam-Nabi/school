<?php

namespace App\Models;

use App\Enums\ExamNotificationKind;
use App\Enums\SmsStatus;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One student who got one send of an exam's marks (a row per subject) or
 * result (subject null), and the SMS it went in, if any. Kept from the
 * day per-student sending came in; older sends have no rows.
 */
class ExamNotificationRecipient extends Model
{
    protected $fillable = [
        'exam_notification_batch_id',
        'exam_id',
        'kind',
        'student_id',
        'subject_id',
        'sms_log_id',
    ];

    protected $casts = [
        'kind' => ExamNotificationKind::class,
    ];

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ExamNotificationBatch::class, 'exam_notification_batch_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class, 'student_id');
    }

    public function smsLog(): BelongsTo
    {
        return $this->belongsTo(SmsLog::class);
    }

    /**
     * Rows whose guardian has the SMS: sent, or still waiting to go (so a
     * second send doesn't overlap it). A failed SMS, or none at all, doesn't
     * count - a push never does.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function receivedSms(Builder $query): void
    {
        $query->whereHas('smsLog', fn (Builder $log) => $log->whereIn('status', [SmsStatus::Pending->value, SmsStatus::Sent->value]));
    }
}
