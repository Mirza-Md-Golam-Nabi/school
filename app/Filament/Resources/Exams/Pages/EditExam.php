<?php

namespace App\Filament\Resources\Exams\Pages;

use App\Actions\CopySubjectMergesToExamAction;
use App\Actions\PublishCombinedMarksEntryExamsAction;
use App\Filament\Resources\Exams\Actions\ExamNotificationActions;
use App\Filament\Resources\Exams\Actions\ExamResultActions;
use App\Filament\Resources\Exams\ExamResource;
use App\Notifications\Concerns\NotifiesExamResultPublished;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditExam extends EditRecord
{
    use NotifiesExamResultPublished;

    protected static string $resource = ExamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ExamResultActions::calculateRankings(),
            ExamNotificationActions::sendResult(),
            ExamResultActions::attendanceTotals(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $wasPublished = (bool) $record->is_published;
        $willBePublished = (bool) ($data['is_published'] ?? false);
        $isClassChanged = (int) $record->class_id !== (int) $data['class_id'];

        $record->update([
            'exam_type_id' => $data['exam_type_id'],
            'class_id' => $data['class_id'],
            'session_year' => $data['session_year'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'is_published' => $willBePublished,
            'scheduled_publish_at' => array_key_exists('scheduled_publish_at', $data) ? $data['scheduled_publish_at'] : $record->scheduled_publish_at,
            // Only on the form once published; a new publish sets it in Exam::booted().
            'result_published_on' => array_key_exists('result_published_on', $data) ? $data['result_published_on'] : $record->result_published_on,
            'subject_marks_channels' => $data['subject_marks_channels'] ?? $record->subject_marks_channels,
            'result_channels' => $data['result_channels'] ?? $record->result_channels,
            'notify_result_on_publish' => (bool) ($data['notify_result_on_publish'] ?? $record->notify_result_on_publish),
            // Only sent while the exam's result is made by a rule.
            'result_source_exam_ids' => array_key_exists('result_source_exam_ids', $data)
                ? array_values(array_map('intval', (array) $data['result_source_exam_ids']))
                : $record->result_source_exam_ids,
            'combined_marks_entry' => array_key_exists('combined_marks_entry', $data)
                ? (bool) $data['combined_marks_entry']
                : $record->combined_marks_entry,
            'attendance_from' => $data['attendance_from'] ?? $record->attendance_from,
            'attendance_to' => $data['attendance_to'] ?? $record->attendance_to,
        ]);

        // Unpublished by hand after its scheduled time: the scheduler must not
        // publish it straight back - only a new time does.
        if ($wasPublished && ! $willBePublished) {
            $publishAt = $record->effectiveScheduledPublishAt();

            if ($publishAt !== null && $publishAt->lte(now())) {
                $record->update(['scheduled_publish_handled_for' => $publishAt]);
            }
        }

        // The old class's merges name subjects the new class may not have.
        if ($isClassChanged && ! $willBePublished) {
            app(CopySubjectMergesToExamAction::class)->handle($record);
        }

        // Only a genuine false→true flip is worth notifying students about -
        // not a resave of an already-published exam.
        if (! $wasPublished && $willBePublished) {
            // Tutorials entered together with it go out with it - quietly,
            // its own result notification is enough.
            app(PublishCombinedMarksEntryExamsAction::class)->handle($record);

            $this->notifyExamResultPublished($record);
        }

        return $record;
    }
}
