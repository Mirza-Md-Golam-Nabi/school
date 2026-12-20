<?php

namespace App\Filament\Resources\Classes\RelationManagers;

use App\Models\TeacherProfile;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\DissociateBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class SectionsRelationManager extends RelationManager
{
    protected static string $relationship = 'sections';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord->has_section;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->required()
                    ->helperText('Ex: Section A, Section B')
                    ->maxLength(255),
                Select::make('class_teacher_id')
                    ->label('Class Teacher')
                    ->options(fn (): array => TeacherProfile::dropdownOptions())
                    ->searchable()
                    ->helperText('এই সেকশনের ক্লাস টিচার। খালি রাখলে পুরো ক্লাসের ক্লাস টিচারের সিগনেচার বসবে।'),
                Checkbox::make('signs_marksheets')
                    ->label('মার্কশিটে এই সেকশনের ক্লাস টিচারের সিগনেচার বসবে')
                    ->default(true)
                    ->helperText('টিক না থাকলে এই সেকশনের মার্কশিটে সিগনেচারের জায়গা ফাঁকা থাকবে।'),
                Checkbox::make('signs_exam_sheets')
                    ->label('Tabulation Sheet ও Exam Report-এ সিগনেচার বসবে')
                    ->default(true)
                    ->helperText('টিক দুটো কাজ করে শুধু ক্লাসের "Class Teacher Signature" সেটিং "সেকশন অনুযায়ী" থাকলে।'),
            ])
            ->columns([1]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->columns([
                TextColumn::make('name')
                    ->searchable(),
                TextColumn::make('classTeacher.user.name')
                    ->label('Class Teacher')
                    ->placeholder('Unassigned'),
                IconColumn::make('signs_marksheets')
                    ->label('মার্কশিটে সিগনেচার')
                    ->boolean(),
                IconColumn::make('signs_exam_sheets')
                    ->label('Tabulation Sheet-এ সিগনেচার')
                    ->boolean(),
            ])
            ->filters([
                TrashedFilter::make(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->modalWidth('md')
                    ->createAnother(false),
                // AssociateAction::make(),
            ])
            ->recordActions([
                EditAction::make()
                    ->modalWidth('md')
                    ->iconButton(),
                // DissociateAction::make(),
                DeleteAction::make()
                    ->iconButton(),
                ForceDeleteAction::make(),
                RestoreAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DissociateBulkAction::make(),
                    DeleteBulkAction::make(),
                    ForceDeleteBulkAction::make(),
                    RestoreBulkAction::make(),
                ]),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->withoutGlobalScopes([
                    SoftDeletingScope::class,
                ]));
    }
}
