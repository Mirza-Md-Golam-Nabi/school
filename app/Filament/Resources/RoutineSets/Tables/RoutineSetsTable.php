<?php

namespace App\Filament\Resources\RoutineSets\Tables;

use App\Models\RoutineSet;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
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
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
