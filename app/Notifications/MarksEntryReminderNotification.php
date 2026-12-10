<?php

namespace App\Notifications;

use App\Filament\Teacher\Pages\EnterStudentMarks;
use App\Models\Exam;
use App\Notifications\Channels\PerDeviceWebPushChannel;
use Filament\Actions\Action;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/**
 * Reminds a teacher that some students' marks in one subject of an exam are
 * still not entered, sent by the admin from inside the exam.
 */
class MarksEntryReminderNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const TITLE = 'মার্কস এন্ট্রি বাকি';

    /**
     * @param  string  $body  The counts as they stood when the admin sent it.
     */
    public function __construct(
        public readonly Exam $exam,
        public readonly int $subjectId,
        public readonly string $body,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', PerDeviceWebPushChannel::class];
    }

    /**
     * The bell entry is stored at once, so the admin sees when it was sent
     * without waiting for the queue; only the push waits for the queue.
     *
     * @return array<string, string>
     */
    public function viaConnections(): array
    {
        return [
            'database' => 'sync',
        ];
    }

    /**
     * @return array{title: string, icon: string, body: string, data: array<string, mixed>}
     */
    public function toWebPushPayload(object $notifiable): array
    {
        return [
            'title' => self::TITLE,
            'icon' => '/icons/192x192.png',
            'body' => $this->body,
            'data' => [
                'url' => $this->enterMarksUrl(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return FilamentNotification::make()
            ->title(self::TITLE)
            ->body($this->body)
            ->warning()
            ->icon('heroicon-o-pencil-square')
            ->actions([
                Action::make('enterMarks')
                    ->label('Enter Marks')
                    ->button()
                    ->url($this->enterMarksUrl())
                    ->markAsRead(),
            ])
            ->getDatabaseMessage() + [
                'exam_id' => $this->exam->id,
                'subject_id' => $this->subjectId,
            ];
    }

    private function enterMarksUrl(): string
    {
        return EnterStudentMarks::getUrl(panel: 'teacher').'?'.http_build_query([
            'examId' => $this->exam->id,
            'subjectId' => $this->subjectId,
            'classId' => $this->exam->class_id,
        ]);
    }
}
