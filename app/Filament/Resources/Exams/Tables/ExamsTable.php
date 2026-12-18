<?php

namespace App\Filament\Resources\Exams\Tables;

use App\Actions\CalculateMarksEntryProgressAction;
use App\Models\Exam;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ExamsTable
{
    private const MARKS_ENTRY_COMPLETE = 'সম্পূর্ণ';

    private const MARKS_ENTRY_NO_SUBJECTS = '-';

    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('start_date', 'desc')
            ->columns([
                TextColumn::make('examType.name')
                    ->label('Exam Type')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('class.name')
                    ->label('Class')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('session_year')
                    ->label('Session')
                    ->formatStateUsing(fn (Model $record): string => $record->session_label)
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('start_date')
                    ->label('Start Date')
                    ->date()
                    ->sortable(),

                TextColumn::make('end_date')
                    ->label('End Date')
                    ->date()
                    ->sortable(),

                TextColumn::make('marks_entry')
                    ->label('Marks Entry')
                    ->state(fn (Exam $record): string => self::marksEntrySummary($record))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        self::MARKS_ENTRY_COMPLETE => 'success',
                        self::MARKS_ENTRY_NO_SUBJECTS => 'gray',
                        default => 'warning',
                    })
                    ->toggleable(),

                IconColumn::make('is_published')
                    ->label('Published')
                    ->boolean(),

                TextColumn::make('scheduled_publish')
                    ->label('Scheduled Publish')
                    ->state(fn (Exam $record): ?string => self::scheduledPublishSummary($record))
                    ->badge()
                    ->color(fn (Exam $record): string => $record->isScheduledPublishBlocked() ? 'danger' : 'info')
                    ->placeholder('-')
                    ->toggleable(),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton(),
                RestoreAction::make()
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * "আটকে আছে" when the scheduler held the result back, else the time it
     * publishes on its own; null when published or not scheduled.
     */
    private static function scheduledPublishSummary(Exam $exam): ?string
    {
        if ($exam->is_published) {
            return null;
        }

        if ($exam->isScheduledPublishBlocked()) {
            return 'আটকে আছে - মার্কস বাকি';
        }

        $publishAt = $exam->effectiveScheduledPublishAt();

        if ($publishAt === null || $exam->scheduled_publish_handled_for?->eq($publishAt)) {
            return null;
        }

        return $publishAt->format('d M Y, h:i A');
    }

    /**
     * How many of the exam's subjects still have students without marks,
     * e.g. "3/10 বিষয় বাকি". Subjects no student takes are not counted.
     */
    private static function marksEntrySummary(Exam $exam): string
    {
        $subjects = app(CalculateMarksEntryProgressAction::class)
            ->handle($exam)
            ->filter(fn (array $progress): bool => $progress['eligible'] > 0);

        if ($subjects->isEmpty()) {
            return self::MARKS_ENTRY_NO_SUBJECTS;
        }

        $pendingSubjects = $subjects->filter(fn (array $progress): bool => $progress['pending'] > 0)->count();

        return $pendingSubjects === 0
            ? self::MARKS_ENTRY_COMPLETE
            : "{$pendingSubjects}/{$subjects->count()} বিষয় বাকি";
    }
}
