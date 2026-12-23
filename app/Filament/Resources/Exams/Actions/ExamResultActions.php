<?php

namespace App\Filament\Resources\Exams\Actions;

use App\Actions\Attendance\ResolveManualAttendanceMarks;
use App\Actions\CalculateExamRankings;
use App\Actions\ResolveCombinedMarksEntryExams;
use App\Filament\Pages\ExamAttendanceTotals;
use App\Filament\Teacher\Pages\ExamAttendanceTotals as TeacherExamAttendanceTotals;
use App\Models\Exam;
use App\Support\ClassTeacherAccess;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * The exam page's result actions - "Calculate Rankings" and "Attendance
 * Totals" - shared by the admin panel's exam page and the teacher panel's,
 * where only the exam's class teacher sees them. "Send Result" lives with
 * the other send actions in ExamNotificationActions and asks canManage()
 * here too.
 */
class ExamResultActions
{
    /**
     * Whether the user may run the exam's result actions: anyone on the
     * admin panel's exam page, and on the teacher panel only the class
     * teacher of the exam's class.
     */
    public static function canManage(Exam $exam): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        return match (Filament::getCurrentPanel()?->getId()) {
            'admin' => true,
            'teacher' => ClassTeacherAccess::isClassTeacherOf($user, $exam->class_id),
            default => false,
        };
    }

    /**
     * Whether the user may see the exam's result tabs (Merit Rankings,
     * Tabulation Sheet, Exam Report, Marksheets): anyone on the admin panel's
     * exam page; on the teacher panel the class teacher always, and the
     * class's other teachers once the result is published.
     */
    public static function canViewResults(Exam $exam): bool
    {
        $user = Auth::user();

        if (! $user) {
            return false;
        }

        return match (Filament::getCurrentPanel()?->getId()) {
            'admin' => true,
            'teacher' => ClassTeacherAccess::canSeeResultsOf($user, $exam),
            default => false,
        };
    }

    /**
     * Header action: the class / section ranks and GPA of every student,
     * along with the exams entered together with this one. Runs on a
     * published exam too.
     */
    public static function calculateRankings(): Action
    {
        return Action::make('calculateRankings')
            ->label('Calculate Rankings')
            ->icon(Heroicon::OutlinedTrophy)
            ->color('success')
            ->visible(fn (Exam $record): bool => self::canManage($record))
            ->authorize(fn (Exam $record): bool => self::canManage($record))
            ->requiresConfirmation()
            ->modalHeading('Merit Rankings Calculate করবেন?')
            ->modalDescription(fn (Exam $record): string => trim('সব student এর marks থেকে class rank, section rank ও GPA calculate হবে। আগের rankings আপডেট হয়ে যাবে। '.self::combinedExamsRankingNote($record).' '.self::missingAttendanceMarksWarning($record)))
            ->modalSubmitActionLabel('হ্যাঁ, Calculate করো')
            ->action(function (Exam $record, Component $livewire): void {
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
            });
    }

    /**
     * Header action: opens this panel's Attendance Totals page on the exam.
     */
    public static function attendanceTotals(): Action
    {
        return Action::make('attendanceTotals')
            ->label('Attendance Totals')
            ->icon(Heroicon::OutlinedCalculator)
            ->color('gray')
            ->visible(fn (Exam $record): bool => self::canManage($record) && self::attendanceTotalsPage()::canAccess())
            ->url(fn (Exam $record): string => self::attendanceTotalsPage()::getUrl(['examId' => $record->id]));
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

    /**
     * @return class-string<ExamAttendanceTotals|TeacherExamAttendanceTotals>
     */
    private static function attendanceTotalsPage(): string
    {
        return Filament::getCurrentPanel()?->getId() === 'teacher'
            ? TeacherExamAttendanceTotals::class
            : ExamAttendanceTotals::class;
    }
}
