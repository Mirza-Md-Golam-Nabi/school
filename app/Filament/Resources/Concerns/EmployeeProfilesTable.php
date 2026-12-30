<?php

namespace App\Filament\Resources\Concerns;

use App\Enums\EmploymentStatus;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

/**
 * The list of teachers and of staff: name, phone and email with copy buttons,
 * and status. A click on a row opens the profile.
 */
class EmployeeProfilesTable
{
    /**
     * @param  array<int, Column>  $extraColumns  shown before the status
     */
    public static function configure(Table $table, array $extraColumns = []): Table
    {
        return $table
            ->defaultSort('user.name')
            ->columns([
                TextColumn::make('user.name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('user.phone')
                    ->label('Phone')
                    ->placeholder('-')
                    ->searchable()
                    ->suffix(CopyButton::suffix('Copy phone')),

                TextColumn::make('user.email')
                    ->label('Email')
                    ->placeholder('-')
                    ->searchable()
                    ->suffix(CopyButton::suffix('Copy email')),

                ...$extraColumns,

                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(EmploymentStatus::class),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
                DeleteAction::make()
                    ->iconButton()
                    ->modalHeading(fn (TeacherProfile|StaffProfile $record): string => "Delete \"{$record->user?->name}\"?"),
                RestoreAction::make()
                    ->iconButton()
                    ->modalHeading(fn (TeacherProfile|StaffProfile $record): string => "Restore \"{$record->user?->name}\"?"),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                ]),
            ]);
    }
}
