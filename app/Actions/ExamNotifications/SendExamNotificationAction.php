<?php

namespace App\Actions\ExamNotifications;

use App\Actions\Sms\Concerns\BuildsStudentSms;
use App\Actions\Sms\QueueSmsBatchAction;
use App\Enums\ExamNotificationAudience;
use App\Enums\ExamNotificationChannel;
use App\Enums\ExamNotificationKind;
use App\Models\Exam;
use App\Models\ExamNotificationBatch;
use App\Models\ExamNotificationRecipient;
use App\Models\SmsLog;
use App\Models\SmsSetting;
use App\Models\User;
use App\Notifications\ExamMarksNotification;
use App\Support\ExamNotifications\ExamNotificationMessage;
use App\Support\Sms\BangladeshPhone;
use App\Support\Sms\OutgoingSms;
use App\Support\Sms\SmsBatchResult;
use Illuminate\Support\Collection;

class SendExamNotificationAction
{
    use BuildsStudentSms;

    public function __construct(
        private readonly ComposeExamNotificationMessagesAction $composeMessages,
        private readonly QueueSmsBatchAction $queueSmsBatch,
    ) {}

    /**
     * Sends a student's marks (chosen subjects) or complete result through
     * the chosen channels: push to the student's app, SMS to the guardian.
     * SMS goes out only while the SMS event is switched on in SMS Settings,
     * and as one all-or-nothing batch. It goes to everyone, to the chosen
     * students, or only to those whose guardian hasn't had it by SMS yet.
     * Every send is recorded with who got it and in which SMS; with nobody
     * to send to, nothing is sent or recorded.
     *
     * @param  list<int>  $subjectIds  Only for subject marks.
     * @param  list<ExamNotificationChannel>  $channels
     * @param  list<int>  $studentIds  Only for the "selected" audience.
     * @return array{batch: ?ExamNotificationBatch, sms: ?SmsBatchResult}
     */
    public function handle(
        Exam $exam,
        ExamNotificationKind $kind,
        array $subjectIds,
        array $channels,
        ?User $sentBy = null,
        ExamNotificationAudience $audience = ExamNotificationAudience::All,
        array $studentIds = [],
    ): array {
        $messages = $this->composeMessages->handle($exam, $kind, $subjectIds, $audience, $studentIds)['messages'];

        if ($messages->isEmpty()) {
            return ['batch' => null, 'sms' => null];
        }

        $pushCount = in_array(ExamNotificationChannel::Push, $channels, true)
            ? $this->sendPush($exam, $kind, $messages)
            : 0;

        $smsResult = in_array(ExamNotificationChannel::Sms, $channels, true)
            ? $this->sendSms($exam, $kind, $messages)
            : null;

        $batch = ExamNotificationBatch::create([
            'exam_id' => $exam->id,
            'kind' => $kind,
            'audience' => $audience,
            'subject_ids' => $kind === ExamNotificationKind::SubjectMarks ? array_values(array_map('intval', $subjectIds)) : null,
            'channels' => array_map(fn (ExamNotificationChannel $channel): string => $channel->value, $channels),
            'sent_by' => $sentBy?->id,
            'recipients_count' => $messages->count(),
            'push_count' => $pushCount,
            'sms_count' => $smsResult?->isQueued() ? $smsResult->queued : 0,
            'sms_status' => $smsResult?->status,
            'sms_cost' => $smsResult?->isQueued() ? $smsResult->cost : 0,
        ]);

        $this->recordRecipients($batch, $messages, $smsResult);

        return ['batch' => $batch, 'sms' => $smsResult];
    }

    /**
     * A row per student and subject (one row for a result) with the SMS it
     * went in - none when no SMS went to that student.
     *
     * @param  Collection<int, ExamNotificationMessage>  $messages
     */
    private function recordRecipients(ExamNotificationBatch $batch, Collection $messages, ?SmsBatchResult $smsResult): void
    {
        $smsLogIds = $smsResult?->isQueued() && $smsResult->batchId !== null
            ? SmsLog::query()
                ->where('batch_id', $smsResult->batchId)
                ->get(['id', 'phone', 'message'])
                ->mapWithKeys(fn (SmsLog $log): array => [$log->phone.'|'.$log->message => $log->id])
            : collect();
        $now = now();

        $rows = $messages->flatMap(function (ExamNotificationMessage $message) use ($batch, $smsLogIds, $now): array {
            $phone = BangladeshPhone::normalize($this->studentPhone($message->student));
            $row = fn (?int $subjectId, string $smsText): array => [
                'exam_notification_batch_id' => $batch->id,
                'exam_id' => $batch->exam_id,
                'kind' => $batch->kind->value,
                'student_id' => $message->student->id,
                'subject_id' => $subjectId,
                'sms_log_id' => $phone === null ? null : $smsLogIds->get($phone.'|'.$smsText),
                'created_at' => $now,
                'updated_at' => $now,
            ];

            if ($batch->kind === ExamNotificationKind::Result) {
                return [$row(null, $message->smsTexts[0] ?? '')];
            }

            return collect($message->smsSubjectIds)
                ->flatMap(fn (array $subjectIds, int $index): array => array_map(fn (int $subjectId): array => $row($subjectId, $message->smsTexts[$index] ?? ''), $subjectIds))
                ->all();
        });

        $rows->chunk(500)->each(fn (Collection $chunk) => ExamNotificationRecipient::query()->insert($chunk->values()->all()));
    }

    /**
     * @param  Collection<int, ExamNotificationMessage>  $messages
     */
    private function sendPush(Exam $exam, ExamNotificationKind $kind, Collection $messages): int
    {
        $sent = 0;

        foreach ($messages as $message) {
            $user = $message->student->user;

            if (! $user) {
                continue;
            }

            $user->notify(new ExamMarksNotification($exam, $kind, $message->pushBody));
            $sent++;
        }

        return $sent;
    }

    /**
     * @param  Collection<int, ExamNotificationMessage>  $messages
     */
    private function sendSms(Exam $exam, ExamNotificationKind $kind, Collection $messages): SmsBatchResult
    {
        if (! SmsSetting::current()->isEventEnabled($kind->smsEvent())) {
            return new SmsBatchResult(SmsBatchResult::DISABLED);
        }

        return $this->queueSmsBatch->handle(
            $messages->flatMap(fn (ExamNotificationMessage $message): array => array_map(fn (string $text): OutgoingSms => new OutgoingSms(
                phone: $this->studentPhone($message->student),
                message: $text,
                event: $kind->smsEvent(),
                sourceId: $exam->id,
                recipientName: $message->student->user?->name,
            ), $message->smsTexts)),
            alertAdminsOnRejection: false,
        );
    }
}
