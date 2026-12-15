<?php

namespace App\Filament\Resources\StudentProfiles\Tables;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Filament\Resources\StudentFeeInvoices\Actions\FeeDefaultActions;
use App\Models\Classes;
use App\Models\Section;
use App\Models\StudentProfile;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Actions\ViewAction;
use Filament\AvatarProviders\UiAvatarsProvider;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class StudentProfilesTable
{
    public static function configure(Table $table, ?Classes $class = null): Table
    {
        return $table
            ->defaultSort('roll_no')
            ->columns([
                ImageColumn::make('photo')
                    ->label('Photo')
                    ->disk('public')
                    ->visibility('public')
                    ->defaultImageUrl(fn (StudentProfile $record): ?string => $record->user
                        ? app(UiAvatarsProvider::class)->get($record->user)
                        : null)
                    ->circular()
                    ->imageSize(60),

                TextColumn::make('user.name')
                    ->label('Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('roll_no')
                    ->label('Roll No')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('student_id_no')
                    ->label('Student ID')
                    ->searchable()
                    ->copyable(),

                TextColumn::make('section.name')
                    ->label('Section')
                    ->placeholder('-')
                    ->visible($class === null || $class->has_section),

                TextColumn::make('group.name')
                    ->label('Group')
                    ->placeholder('-')
                    ->visible($class === null || $class->has_group),

                TextColumn::make('session_year')
                    ->label('Session')
                    ->formatStateUsing(fn (Model $record): string => $record->session_label)
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),

                TextColumn::make('gender')
                    ->label('Gender')
                    ->badge()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('admission_date')
                    ->label('Admission')
                    ->date()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(StudentStatus::class),

                SelectFilter::make('current_class_id')
                    ->label('Class')
                    ->relationship('class', 'name')
                    ->visible($class === null),

                SelectFilter::make('current_section_id')
                    ->label('Section')
                    ->options(fn (): array => $class === null
                        ? []
                        : Section::query()
                            ->where('class_id', $class->id)
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                    ->visible($class !== null && $class->has_section),

                SelectFilter::make('current_group_id')
                    ->label('Group')
                    ->relationship('group', 'name')
                    ->visible($class !== null && $class->has_group),

                SelectFilter::make('gender')
                    ->label('Gender')
                    ->options(Gender::class),

                TrashedFilter::make(),
            ])
            ->recordActions([
                ViewAction::make()->iconButton(),
                EditAction::make()->iconButton(),
                DeleteAction::make()->iconButton(),
                RestoreAction::make()
                    ->iconButton()
                    ->modalDescription(fn (StudentProfile $record): string => FeeDefaultActions::defaultedDuesWarning($record) ?? 'Are you sure you would like to do this?'),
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
