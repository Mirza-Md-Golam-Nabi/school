<?php

namespace App\Filament\Concerns;

use App\Actions\BuildExamMarksSpreadsheetAction;
use App\Actions\ImportExamMarksFromSpreadsheetAction;
use App\Models\Exam;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * "Download Excel" / "Upload Excel" on the Enter Marks page: the subject's
 * students with their saved marks out to a file, and the filled file back in.
 *
 * Expects the page's $examId, $subjectId, $classId, getStudents(),
 * getSubjectConfig(), marksAbsencePerPart(), getAttendanceMarksEntry(),
 * loadExistingResults() and loadAttendanceMarks().
 */
trait HasExamMarksSpreadsheetActions
{
    /**
     * Stops the user unless they may enter this subject's marks - the
     * URL-bound properties could be changed after mount.
     */
    abstract protected function authorizeMarksEntry(): void;

    protected function getHeaderActions(): array
    {
        return [
            $this->downloadMarksSpreadsheetAction(),
            $this->uploadMarksSpreadsheetAction(),
        ];
    }

    protected function downloadMarksSpreadsheetAction(): Action
    {
        return Action::make('downloadMarksSpreadsheet')
            ->label('Download Excel')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->action(function (): StreamedResponse {
                $this->authorizeMarksEntry();

                $exam = Exam::findOrFail($this->examId);
                $builder = app(BuildExamMarksSpreadsheetAction::class);

                $contents = $builder->handle(
                    $exam,
                    $this->subjectId,
                    $this->classId,
                    $this->getStudents(),
                    $this->getSubjectConfig(),
                    $this->marksAbsencePerPart(),
                    $this->getAttendanceMarksEntry(),
                );

                return response()->streamDownload(
                    fn () => print ($contents),
                    $builder->fileName($exam, $this->subjectId),
                    ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
                );
            });
    }

    protected function uploadMarksSpreadsheetAction(): Action
    {
        return Action::make('uploadMarksSpreadsheet')
            ->label('Upload Excel')
            ->icon(Heroicon::OutlinedArrowUpTray)
            ->modalHeading('Upload Marks from Excel')
            ->modalDescription('এই পেজের "Download Excel" থেকে নেওয়া ফাইলে নম্বর লিখে এখানে আপলোড করুন। খালি ঘরের নম্বর যেমন আছে তেমন থাকবে। ফাইলে একটা ভুল থাকলেও কিছুই সেভ হবে না - ভুলগুলো দেখানো হবে।')
            ->modalSubmitActionLabel('Upload')
            ->schema([
                FileUpload::make('file')
                    ->label('Excel File (.xlsx)')
                    ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->maxSize(5120)
                    ->storeFiles(false)
                    ->required(),
            ])
            ->action(function (array $data): void {
                $this->authorizeMarksEntry();

                $file = $data['file'];

                $result = app(ImportExamMarksFromSpreadsheetAction::class)->handle(
                    $file instanceof TemporaryUploadedFile ? $file->getRealPath() : (string) $file,
                    Exam::findOrFail($this->examId),
                    $this->subjectId,
                    $this->classId,
                    $this->getStudents(),
                    $this->getSubjectConfig(),
                    $this->marksAbsencePerPart(),
                    $this->getAttendanceMarksEntry(),
                    auth()->id(),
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

                $this->resetErrorBag();
                $this->marks = [];
                $this->loadExistingResults();
                $this->loadAttendanceMarks();
                $this->dispatch('marks-saved');

                $body = "{$result['saved']} জনের মার্কস সেভ হয়েছে (Absent: {$result['absent']})।";

                if ($this->getAttendanceMarksEntry()) {
                    $body .= " {$result['attendance']} জনের উপস্থিতির নম্বর সেভ হয়েছে।";
                }

                Notification::make()
                    ->success()
                    ->title('মার্কস আপলোড হয়েছে')
                    ->body($body.' খালি ঘরের নম্বর আগের মতো আছে।')
                    ->send();
            });
    }
}
