<?php

namespace App\Filament\Resources\Marksheets\Tables;

use App\Enums\InvoiceStatus;
use App\Filament\Resources\Concerns\PdfGeneratedColumn;
use App\Jobs\GenerateMarksheetPdfJob;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\StudentFeeInvoice;
use App\Models\StudentProfile;
use App\Support\ExamPdfFileName;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MarksheetsTable
{
    /**
     * @param  bool  $showsExam  false on an exam's own Marksheets tab, where the Exam column and filter add nothing.
     * @param  (Closure(): bool)|null  $canRegenerate  who may regenerate a marksheet; on an exam's tab, only those who may manage its result.
     */
    public static function configure(Table $table, bool $showsExam = true, ?Closure $canRegenerate = null): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query
                ->with(['student.user', 'student.class', 'student.section', 'exam.examType'])
                // Download-এর confirmation-এর জন্য - প্রতি row-এ আলাদা query এড়াতে একসাথে আনা
                ->addSelect(['student_defaulted_due' => StudentFeeInvoice::query()
                    ->selectRaw('COALESCE(SUM(default_amount), 0)')
                    ->whereColumn('student_fee_invoices.student_id', 'marksheets.student_id')
                    ->where('status', InvoiceStatus::Defaulted),
                ]))
            ->defaultSort(fn (Builder $query): Builder => $query->orderBy(
                StudentProfile::select('roll_no')->whereColumn('student_profiles.id', 'marksheets.student_id')
            ))
            ->columns([
                TextColumn::make('student.user.name')
                    ->label('Student')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('student.roll_no')
                    ->label('Roll')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('student.section.name')
                    ->label('Section'),
                TextColumn::make('exam.examType.name')
                    ->label('Exam')
                    ->description(fn (Marksheet $record): string => (string) $record->exam?->session_year)
                    ->visible($showsExam),
                PdfGeneratedColumn::make(),
                TextColumn::make('file_generated_at')
                    ->label('Generated At')
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters(array_filter([
                $showsExam ? SelectFilter::make('exam_id')
                    ->label('Exam')
                    ->options(fn (): array => self::examFilterOptions())
                    ->searchable() : null,
                TernaryFilter::make('is_generated'),
            ]))
            ->recordActions([
                Action::make('download')
                    ->label('Download')
                    ->iconButton()
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->tooltip('Download')
                    ->visible(fn (Marksheet $record): bool => self::hasGeneratedFile($record))
                    ->requiresConfirmation(fn (Marksheet $record): bool => (float) $record->student_defaulted_due > 0)
                    ->modalHeading('Marksheet Download')
                    ->modalDescription(fn (Marksheet $record): string => '⚠ এই student-এর ৳'.number_format((float) $record->student_defaulted_due, 2)
                        .' default (অনাদায়ী) বকেয়া আছে। তবুও download করবেন?')
                    ->modalSubmitActionLabel('Download')
                    ->action(fn (Marksheet $record): StreamedResponse => Storage::disk('local')->download(
                        $record->file_path,
                        ExamPdfFileName::forStudent($record),
                    )),
                ActionGroup::make([
                    ViewAction::make(),
                    Action::make('view')
                        ->label('View PDF')
                        ->icon(Heroicon::OutlinedDocumentText)
                        ->visible(fn (Marksheet $record): bool => self::hasGeneratedFile($record))
                        ->url(fn (Marksheet $record): string => route('marksheets.view', $record))
                        ->openUrlInNewTab(),
                    Action::make('regenerate')
                        ->label('Regenerate')
                        ->icon(Heroicon::OutlinedArrowPath)
                        ->requiresConfirmation()
                        ->color('warning')
                        ->visible($canRegenerate ?? true)
                        ->action(function (Marksheet $record) {
                            $record->update(Marksheet::queuedAttributes());
                            GenerateMarksheetPdfJob::dispatch($record->id);

                            Notification::make()
                                ->title('Regeneration queued.')
                                ->success()
                                ->send();
                        }),
                ]),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * Exams that have at least one marksheet, newest first - optionally only
     * those with marksheets of students currently in the given class.
     *
     * @return array<int, string>
     */
    public static function examFilterOptions(?int $classId = null): array
    {
        return Exam::query()
            ->with(['examType', 'class'])
            ->whereIn('id', Marksheet::query()
                ->select('exam_id')
                ->when(
                    $classId,
                    fn (Builder $query) => $query->whereHas('student', fn (Builder $query) => $query->where('current_class_id', $classId)),
                ))
            ->orderByDesc('start_date')
            ->get()
            ->mapWithKeys(fn (Exam $exam): array => [
                $exam->id => "{$exam->examType?->name} - {$exam->session_label}"
                    .((int) $exam->class_id !== $classId && $exam->class ? " ({$exam->class->name})" : ''),
            ])
            ->all();
    }

    /**
     * Determine whether the marksheet PDF has been generated and exists on disk.
     */
    private static function hasGeneratedFile(Marksheet $record): bool
    {
        return $record->is_generated
            && $record->file_path
            && Storage::disk('local')->exists($record->file_path);
    }
}
