<?php

namespace App\Filament\Resources\Exams\Pages;

use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\CalculateExamRankings;
use App\Actions\CopySubjectMergesToExamAction;
use App\Actions\PublishCombinedMarksEntryExamsAction;
use App\Actions\ResolveCombinedMarksEntryExams;
use App\Filament\Pages\ExamAttendanceTotals;
use App\Filament\Resources\Exams\Actions\ExamNotificationActions;
use App\Filament\Resources\Exams\ExamResource;
use App\Models\Exam;
use App\Notifications\Concerns\NotifiesExamResultPublished;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;

class EditExam extends EditRecord
{
    use NotifiesExamResultPublished;

    protected static string $resource = ExamResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('calculateRankings')
                ->label('Calculate Rankings')
                ->icon(Heroicon::OutlinedTrophy)
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Merit Rankings Calculate করবেন?')
                ->modalDescription(fn (Exam $record): string => trim('সব student এর marks থেকে class rank, section rank ও GPA calculate হবে। আগের rankings আপডেট হয়ে যাবে। '.self::combinedExamsRankingNote($record).' '.self::missingAttendanceMarksWarning($record)))
                ->modalSubmitActionLabel('হ্যাঁ, Calculate করো')
                ->action(function (Exam $record, Component $livewire) {
                    $combinedExams = self::combinedExamsToRank($record);

                    foreach ($combinedExams as $combinedExam) {
                        app(CalculateExamRankings::class)->execute($combinedExam);
                    }

                    $count = app(CalculateExamRankings::class)->execute($record);

                    $body = "{$count} জন student এর ranking সেভ হয়েছে।";

                    if ($combinedExams !== []) {
                        $body .= ' সাথে '.implode(', ', array_keys($combinedExams)).'-এর ranking-ও তৈরি হয়েছে।';
                    }

                    Notification::make()
                        ->success()
                        ->title('Rankings Calculate সম্পন্ন')
                        ->body($body)
                        ->send();

                    $livewire->dispatch('$refresh');
                }),

            ExamNotificationActions::sendResult(),

            Action::make('attendanceTotals')
                ->label('Attendance Totals')
                ->icon(Heroicon::OutlinedCalculator)
                ->color('gray')
                ->url(fn (Exam $record): string => ExamAttendanceTotals::getUrl(['examId' => $record->id])),

            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    /**
     * The exams entered together with this one (Tutorial-1, Tutorial-2...)
     * whose rankings are calculated along with its own - those not yet
     * published, since a published result is left as it is.
     *
     * @return array<string, Exam> label → exam
     */
    public static function combinedExamsToRank(Exam $exam): array
    {
        $resolver = app(ResolveCombinedMarksEntryExams::class);
        $sourceExams = $resolver->sourceExams($exam);
        $labels = $resolver->labels($sourceExams);

        return $sourceExams
            ->reject(fn (Exam $sourceExam): bool => $sourceExam->is_published)
            ->mapWithKeys(fn (Exam $sourceExam): array => [$labels[$sourceExam->id] => $sourceExam])
            ->all();
    }

    /**
     * "Tutorial-1, Tutorial-2-এর ranking-ও তৈরি হবে।" for the confirmation, else ''.
     */
    public static function combinedExamsRankingNote(Exam $exam): string
    {
        $labels = array_keys(self::combinedExamsToRank($exam));

        return $labels === [] ? '' : 'এর সাথে '.implode(', ', $labels).'-এর ranking-ও তৈরি হবে।';
    }

    /**
     * "Attendance marks not given..." when the exam's result takes
     * hand-written attendance marks and some are still empty, else ''.
     */
    public static function missingAttendanceMarksWarning(Exam $exam): string
    {
        $missing = app(ResolveManualAttendanceMarks::class)->missing($exam);

        if ($missing['count'] === 0) {
            return '';
        }

        $subjects = collect($missing['subjects'])
            ->map(fn (int $count, string $subject): string => "{$subject}: {$count}")
            ->implode(', ');

        return __('Warning: attendance marks are not given in :count places - they will count as 0.', ['count' => $missing['count']])
            .($subjects !== '' ? " ({$subjects})" : '');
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
