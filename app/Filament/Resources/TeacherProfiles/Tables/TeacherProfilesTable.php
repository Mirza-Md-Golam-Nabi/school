<?php

namespace App\Filament\Resources\TeacherProfiles\Tables;

use App\Enums\EmploymentStatus;
use App\Filament\Resources\Concerns\CopyButton;
use App\Models\TeacherProfile;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;

class TeacherProfilesTable
{
    public static function configure(Table $table): Table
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

                TextColumn::make('qualification')
                    ->label('Qualification')
                    ->toggleable(isToggledHiddenByDefault: true),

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
                    ->modalHeading(fn (TeacherProfile $record): string => "Delete \"{$record->user?->name}\"?"),
                RestoreAction::make()
                    ->iconButton()
                    ->modalHeading(fn (TeacherProfile $record): string => "Restore \"{$record->user?->name}\"?"),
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
