<?php

namespace App\Actions\ExamNotifications;

use App\Actions\Sms\Concerns\BuildsStudentSms;
use App\Enums\ExamNotificationAudience;
use App\Enums\ExamNotificationChannel;
use App\Enums\ExamNotificationKind;
use App\Models\Exam;
use App\Models\ExamNotificationBatch;
use App\Models\ExamNotificationRecipient;
use App\Models\SmsSetting;
use App\Support\ExamNotifications\ExamNotificationMessage;
use App\Support\Sms\BangladeshPhone;
use App\Support\Sms\SmsBatchResult;
use App\Support\Sms\SmsSegments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BuildExamNotificationPreviewAction
{
    use BuildsStudentSms;

    private const PREVIOUSLY_SENT_SHOWN = 5;

    public function __construct(private readonly ComposeExamNotificationMessagesAction $composeMessages) {}

    /**
     * What a send would do, for the admin to check before confirming: who
     * gets it, what SMS would cost against the balance, whose marks are
     * still missing, a sample message and when it was last sent - to the
     * class, or to each chosen student. Sends from before recipients were
     * recorded can't be told apart per student, so they are reported on
     * their own.
     *
     * @param  list<int>  $subjectIds
     * @param  list<ExamNotificationChannel>  $channels
     * @param  list<int>  $studentIds  Only for the "selected" audience.
     * @return array{recipients: int, students_without_marks: int, sms_requested: bool, sms_blocked_reason: ?string, sms_count: int, sms_without_phone: int, sms_parts: int, sms_cost: float, sms_balance: float, sample_push: ?string, sample_sms: ?string, last_sent_at: ?string, previously_sent: list<string>, untracked_sent_at: ?string}
     */
    public function handle(Exam $exam, ExamNotificationKind $kind, array $subjectIds, array $channels, ExamNotificationAudience $audience = ExamNotificationAudience::All, array $studentIds = []): array
    {
        ['messages' => $messages, 'students_without_marks' => $withoutMarks] = $this->composeMessages->handle($exam, $kind, $subjectIds, $audience, $studentIds);

        $setting = SmsSetting::current();
        $smsRequested = in_array(ExamNotificationChannel::Sms, $channels, true);
        $smsTexts = $this->deliverableSmsTexts($messages);
        $parts = (int) $smsTexts->sum(fn (string $text): int => SmsSegments::count($text));
        $withoutPhone = $messages->filter(fn (ExamNotificationMessage $message): bool => BangladeshPhone::normalize($this->studentPhone($message->student)) === null)->count();

        return [
            'recipients' => $messages->count(),
            'students_without_marks' => $withoutMarks,
            'sms_requested' => $smsRequested,
            'sms_blocked_reason' => $smsRequested ? $this->smsBlockedReason($setting, $kind) : null,
            'sms_count' => $smsTexts->count(),
            'sms_without_phone' => $withoutPhone,
            'sms_parts' => $parts,
            'sms_cost' => round($parts * $setting->ratePerSms(), 2),
            'sms_balance' => $setting->currentBalance(),
            'sample_push' => $messages->first()?->pushBody,
            'sample_sms' => $messages->first()?->smsTexts[0] ?? null,
            'last_sent_at' => $audience === ExamNotificationAudience::All ? $this->lastSentAt($exam, $kind, $subjectIds) : null,
            'previously_sent' => $audience === ExamNotificationAudience::Selected ? $this->previouslySent($exam, $kind, $subjectIds, $studentIds) : [],
            'untracked_sent_at' => $audience === ExamNotificationAudience::All ? null : $this->untrackedSentAt($exam, $kind, $subjectIds, smsOnly: $audience === ExamNotificationAudience::SmsNotReceived),
        ];
    }

    /**
     * SMS texts that would actually go out: those to a valid phone number,
     * the same text to the same number counted once (as the SMS queue does).
     *
     * @param  Collection<int, ExamNotificationMessage>  $messages
     * @return Collection<int, string>
     */
    private function deliverableSmsTexts(Collection $messages): Collection
    {
        return $messages
            ->flatMap(fn (ExamNotificationMessage $message): array => ($phone = BangladeshPhone::normalize($this->studentPhone($message->student)))
                ? array_map(fn (string $text): array => ['key' => $phone.'|'.$text, 'text' => $text], $message->smsTexts)
                : [])
            ->unique('key')
            ->pluck('text')
            ->values();
    }

    private function smsBlockedReason(SmsSetting $setting, ExamNotificationKind $kind): ?string
    {
        return match (true) {
            ! $setting->is_enabled || $setting->ratePerSms() <= 0 => 'SMS Settings-এ SMS বন্ধ আছে - SMS যাবে না।',
            ! $setting->isEventEnabled($kind->smsEvent()) => "SMS Settings-এ \"{$kind->smsEvent()->getLabel()}\" event চালু নেই - SMS যাবে না।",
            default => null,
        };
    }

    /**
     * When this kind was last sent to the class (not to chosen students) -
     * for subject marks, the latest such send that included any of the
     * chosen subjects.
     *
     * @param  list<int>  $subjectIds
     */
    private function lastSentAt(Exam $exam, ExamNotificationKind $kind, array $subjectIds): ?string
    {
        $batch = $this->batchesFor($exam, $kind, $subjectIds, fn (Builder $query) => $query->where('audience', '!=', ExamNotificationAudience::Selected->value));

        return $batch->first()?->created_at?->format('d M Y, h:i A');
    }

    /**
     * Each chosen student who already got it, with when they last did -
     * the first few by roll, then how many more.
     *
     * @param  list<int>  $subjectIds
     * @param  list<int>  $studentIds
     * @return list<string>
     */
    private function previouslySent(Exam $exam, ExamNotificationKind $kind, array $subjectIds, array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $lines = ExamNotificationRecipient::query()
            ->where('exam_id', $exam->id)
            ->where('kind', $kind)
            ->whereIn('student_id', $studentIds)
            ->when($kind === ExamNotificationKind::SubjectMarks, fn (Builder $query) => $query->whereIn('subject_id', $subjectIds))
            ->with('student.user:id,name')
            ->get()
            ->groupBy('student_id')
            ->map(fn (Collection $rows): array => ['student' => $rows->first()->student, 'at' => $rows->max('created_at')])
            ->sortBy(fn (array $sent): array => [(int) $sent['student']?->roll_no, (int) $sent['student']?->id])
            ->map(fn (array $sent): string => sprintf('%s (রোল %s) - %s', $sent['student']?->user?->name, $sent['student']?->roll_no, $sent['at']?->format('d M Y, h:i A')))
            ->values();

        return $lines->count() > self::PREVIOUSLY_SENT_SHOWN
            ? [...$lines->take(self::PREVIOUSLY_SENT_SHOWN)->all(), 'আরও '.($lines->count() - self::PREVIOUSLY_SENT_SHOWN).' জন']
            : $lines->all();
    }

    /**
     * The latest send from before recipients were recorded (it has none) -
     * with smsOnly, only one whose SMS actually went out.
     *
     * @param  list<int>  $subjectIds
     */
    private function untrackedSentAt(Exam $exam, ExamNotificationKind $kind, array $subjectIds, bool $smsOnly): ?string
    {
        $batch = $this->batchesFor($exam, $kind, $subjectIds, fn (Builder $query) => $query
            ->doesntHave('recipients')
            ->when($smsOnly, fn (Builder $query) => $query->where('sms_status', SmsBatchResult::QUEUED)));

        return $batch->first()?->created_at?->format('d M Y, h:i A');
    }

    /**
     * This exam's sends of this kind, newest first - for subject marks,
     * those that included any of the chosen subjects.
     *
     * @param  list<int>  $subjectIds
     * @param  \Closure(Builder): mixed  $scope
     * @return Collection<int, ExamNotificationBatch>
     */
    private function batchesFor(Exam $exam, ExamNotificationKind $kind, array $subjectIds, \Closure $scope): Collection
    {
        return ExamNotificationBatch::query()
            ->where('exam_id', $exam->id)
            ->where('kind', $kind)
            ->tap($scope)
            ->latest('id')
            ->get()
            ->filter(fn (ExamNotificationBatch $batch): bool => $kind === ExamNotificationKind::Result
                || collect($subjectIds)->contains(fn (int $subjectId): bool => $batch->includesSubject($subjectId)))
            ->values();
    }
}
