<?php

namespace App\Filament\Resources\ResultPublishSchedules\Tables;

use App\Models\Exam;
use App\Models\ResultPublishSchedule;
use App\Support\BengaliNumber;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ResultPublishSchedulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('publish_at', 'desc')
            ->columns([
                TextColumn::make('examType.name')
                    ->label('Exam Type')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('session_year')
                    ->label('Session')
                    ->formatStateUsing(fn (ResultPublishSchedule $record): string => $record->sessionLabel())
                    ->sortable()
                    ->alignCenter(),

                TextColumn::make('publish_at')
                    ->label('Publish At')
                    ->dateTime('d M Y, h:i A')
                    ->sortable(),

                TextColumn::make('classes_status')
                    ->label('Classes')
                    ->state(fn (ResultPublishSchedule $record): string => self::classesStatus($record))
                    ->wrap(),
            ])
            ->recordActions([
                EditAction::make()
                    ->iconButton(),
                DeleteAction::make()
                    ->iconButton(),
            ]);
    }

    /**
     * "পাবলিশড ৩ · অপেক্ষায় ২ · আটকে আছে ১ · নিজস্ব সময় ১" for the classes' exams.
     */
    private static function classesStatus(ResultPublishSchedule $schedule): string
    {
        $counts = ['পাবলিশড' => 0, 'অপেক্ষায়' => 0, 'আটকে আছে' => 0, 'নিজস্ব সময়' => 0];

        foreach ($schedule->exams()->get() as $exam) {
            /** @var Exam $exam */
            $status = match (true) {
                $exam->is_published => 'পাবলিশড',
                $exam->scheduled_publish_at !== null => 'নিজস্ব সময়',
                $exam->effectiveScheduledPublishAt($schedule) === null => null,
                $exam->isScheduledPublishBlocked($schedule) => 'আটকে আছে',
                default => 'অপেক্ষায়',
            };

            if ($status !== null) {
                $counts[$status]++;
            }
        }

        $parts = collect($counts)
            ->filter()
            ->map(fn (int $count, string $label): string => $label.' '.BengaliNumber::localize((string) $count));

        return $parts->isEmpty() ? 'কোনো ক্লাসের পরীক্ষা নেই' : $parts->implode(' · ');
    }
}
