<?php

namespace App\Filament\Resources\RoutineSets\Tables;

use App\Actions\Routine\ReplicateRoutineSetAction;
use App\Filament\Resources\RoutineSets\Schemas\RoutineSetForm;
use App\Models\RoutineSet;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoutineSetsTable
{
    /**
     * @param  class-string  $resource  the resource whose Routine page the rows open
     */
    public static function configure(Table $table, string $resource): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('classes')->withCount('periods'))
            ->defaultSort('session_year', 'desc')
            ->recordUrl(fn (RoutineSet $record): string => $resource::getUrl('routine', ['record' => $record]))
            ->columns([
                TextColumn::make('name')
                    ->label('Routine')
                    ->searchable()
                    ->weight('bold'),

                TextColumn::make('session_year')
                    ->label('Session')
                    ->sortable(),

                TextColumn::make('classes.name')
                    ->label('Classes')
                    ->badge()
                    ->limitList(6),

                TextColumn::make('periods_count')
                    ->label('Periods'),

                TextColumn::make('published_at')
                    ->label('Status')
                    ->badge()
                    ->state(fn (RoutineSet $record): string => $record->isPublished() ? 'Published' : 'Draft')
                    ->color(fn (string $state): string => $state === 'Published' ? 'success' : 'gray'),

                IconColumn::make('is_active')
                    ->label('Active')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Active'),
            ])
            ->recordActions([
                Action::make('openRoutine')
                    ->label('Open Routine')
                    ->icon('heroicon-o-table-cells')
                    ->url(fn (RoutineSet $record): string => $resource::getUrl('routine', ['record' => $record])),
                static::copyToNewSessionAction($resource),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /**
     * Start a new session's routine from this one, as a draft, and open it.
     *
     * @param  class-string  $resource
     */
    public static function copyToNewSessionAction(string $resource): Action
    {
        return Action::make('copyToNewSession')
            ->label('Copy to New Session')
            ->icon('heroicon-o-document-duplicate')
            ->color('gray')
            ->visible(fn (): bool => $resource::canManage())
            ->fillForm(fn (RoutineSet $record): array => [
                'name' => $record->name,
                'session_year' => $record->session_year + 1,
                'deactivate_source' => true,
            ])
            ->schema([
                TextInput::make('name')
                    ->label('Routine Name')
                    ->required()
                    ->maxLength(100),
                Select::make('session_year')
                    ->label('Session')
                    ->options(fn (): array => RoutineSetForm::sessionOptions())
                    ->required(),
                Toggle::make('deactivate_source')
                    ->label('Switch off the old routine')
                    ->helperText('চালু থাকলে পুরনো রুটিন বন্ধ (Inactive) হয়ে যাবে, যাতে নতুন রুটিনের সাথে শিক্ষকের সংঘর্ষ না দেখায়।'),
            ])
            ->modalDescription('ক্লাস, কার্যদিবস, পিরিয়ড ও সব ঘর নতুন খসড়া রুটিনে কপি হবে। পরে শুধু যা বদলেছে তা ঠিক করুন।')
            ->modalSubmitActionLabel('Copy')
            ->action(function (RoutineSet $record, array $data, $livewire) use ($resource): void {
                $copy = app(ReplicateRoutineSetAction::class)->handle(
                    $record,
                    $data['name'],
                    (int) $data['session_year'],
                    (bool) ($data['deactivate_source'] ?? false),
                );

                Notification::make()->title('Routine copied')->success()->send();

                $livewire->redirect($resource::getUrl('routine', ['record' => $copy]));
            });
    }
}
