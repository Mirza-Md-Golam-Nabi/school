<?php

namespace App\Filament\Resources\Exams\Actions;

use App\Actions\BuildExamAllSubjectsMarksSpreadsheetAction;
use App\Actions\ImportExamAllSubjectsMarksAction;
use App\Filament\Pages\EnterStudentMarks;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\TeacherSubject;
use App\Support\ClassTeacherAccess;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Facades\Filament;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "All Subjects Excel" on the exam page's subject list (admin and teacher
 * panels): one file with every subject's marks side by side - Download to
 * fill in, Upload to save them all at once.
 */
class ExamAllSubjectsMarksSpreadsheetActions
{
    /**
     * The subjects of the exam the user may enter marks of: all of them for
     * an admin with the academic edit permission and for the exam's class
     * teacher when the admin allows that, and only their own subjects for any
     * other teacher.
     *
     * @return list<int>
     */
    public static function subjectIdsFor(Exam $exam): array
    {
        $user = Auth::user();

        if (! $user) {
            return [];
        }

        $examSubjectIds = ExamSubjectConfig::where('exam_id', $exam->id)->pluck('subject_id')->map(fn (mixed $id): int => (int) $id);

        return match (Filament::getCurrentPanel()?->getId()) {
            'admin' => EnterStudentMarks::canAccess() ? $examSubjectIds->all() : [],
            'teacher' => match (true) {
                ClassTeacherAccess::canEnterAllMarksOf($user, $exam) => $examSubjectIds->all(),
                $user->teacherProfile !== null => $examSubjectIds->intersect(
                    TeacherSubject::where('teacher_id', $user->teacherProfile->id)
                        ->where('class_id', $exam->class_id)
                        ->where('session_year', $exam->session_year)
                        ->pluck('subject_id')
                        ->map(fn (mixed $id): int => (int) $id),
                )->values()->all(),
                default => [],
            },
            default => [],
        };
    }

    public static function group(Exam $exam): ActionGroup
    {
        return ActionGroup::make([
            self::download($exam),
            self::upload($exam),
        ])
            ->label('All Subjects Excel')
            ->icon(Heroicon::OutlinedTableCells)
            ->color('gray')
            ->button()
            ->visible(fn (): bool => self::subjectIdsFor($exam) !== []);
    }

    private static function download(Exam $exam): Action
    {
        return Action::make('downloadAllSubjectsMarks')
            ->label('Download (সব বিষয়)')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->action(function () use ($exam): StreamedResponse {
                $subjectIds = self::subjectIdsFor($exam);
                abort_if($subjectIds === [], 403);

                $builder = app(BuildExamAllSubjectsMarksSpreadsheetAction::class);
                $contents = $builder->handle($exam, $subjectIds);

                return response()->streamDownload(
                    fn () => print ($contents),
                    $builder->fileName($exam),
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    private static function upload(Exam $exam): Action
    {
        return Action::make('uploadAllSubjectsMarks')
            ->label('Upload (সব বিষয়)')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('সব বিষয়ের মার্কস Excel থেকে আপলোড')
            ->modalDescription('"Download (সব বিষয়)" থেকে নেওয়া ফাইলে নম্বর লিখে এখানে আপলোড করুন। খালি ঘরের নম্বর যেমন আছে তেমন থাকবে, ধূসর ঘর পড়া হবে না। ফাইলে একটা ভুল থাকলেও কিছুই সেভ হবে না - ভুলগুলো দেখানো হবে।')
            ->modalSubmitActionLabel('Upload')
            ->hidden(fn (): bool => (bool) $exam->fresh()?->is_published)
            ->schema([
                FileUpload::make('file')
                    ->label('Excel File (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data) use ($exam): void {
                $subjectIds = self::subjectIdsFor($exam);
                abort_if($subjectIds === [], 403);

                if ($exam->fresh()?->is_published) {
                    Notification::make()
                        ->danger()
                        ->title('রেজাল্ট প্রকাশিত - মার্কস লক করা আছে')
                        ->body('প্রকাশিত পরীক্ষার মার্কস বদলানো যায় না। কোনো মার্ক ঠিক করতে হলে এডমিন আগে পরীক্ষাটা অপ্রকাশিত (Published বন্ধ) করবেন।')
                        ->send();

                    return;
                }

                $file = $data['file'];

                $result = app(ImportExamAllSubjectsMarksAction::class)->handle(
                    $file instanceof TemporaryUploadedFile ? $file->getRealPath() : (string) $file,
                    $exam,
                    $subjectIds,
                );

                if ($result['errors'] !== []) {
                    $shown = array_slice($result['errors'], 0, 15);
                    $remaining = count($result['errors']) - count($shown);

                    Notification::make()
                        ->danger()
                        ->title('আপলোড হয়নি - ফাইলে '.count($result['errors']).'টা ভুল আছে')
                        ->body(implode('<br>', array_map('e', $shown)).($remaining > 0 ? "<br>...আরও {$remaining}টা" : ''))
                        ->persistent()
                        ->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title('মার্কস আপলোড হয়েছে')
                    ->body("{$result['subjects']}টা বিষয়ে {$result['students']} জন শিক্ষার্থীর মোট {$result['saved']}টা মার্কস সেভ হয়েছে। খালি ঘরের নম্বর আগের মতো আছে।")
                    ->send();
            });
    }
}
