<?php

namespace App\Filament\Teacher\Resources\Exams;

use App\Filament\Resources\Exams\RelationManagers\ExamReportRelationManager;
use App\Filament\Resources\Exams\RelationManagers\MarksheetsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\MeritRankingsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\ScheduleRelationManager;
use App\Filament\Resources\Exams\RelationManagers\SubjectConfigsRelationManager;
use App\Filament\Resources\Exams\RelationManagers\SubjectMergesRelationManager;
use App\Filament\Resources\Exams\RelationManagers\TabulationSheetRelationManager;
use App\Filament\Teacher\Concerns\ScopesToTaughtClasses;
use App\Filament\Teacher\Resources\Exams\Pages\ListExams;
use App\Filament\Teacher\Resources\Exams\Pages\ManageClassExams;
use App\Filament\Teacher\Resources\Exams\Pages\ViewExam;
use App\Models\Exam;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class ExamResource extends Resource
{
    use ScopesToTaughtClasses;

    protected static ?string $model = Exam::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->whereIn('class_id', static::currentTeacherExamClassIds());
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make()->schema([
                    Grid::make(2)->schema([
                        TextEntry::make('examType.name')
                            ->label('Exam Type'),

                        TextEntry::make('class.name')
                            ->label('Class'),

                        TextEntry::make('session_year')
                            ->label('Session Year')
                            ->formatStateUsing(fn (Model $record): string => $record->session_label),

                        TextEntry::make('is_published')
                            ->label('Status')
                            ->badge()
                            ->formatStateUsing(fn (bool $state): string => $state ? 'Published' : 'Draft')
                            ->color(fn (bool $state): string => $state ? 'success' : 'warning'),

                        TextEntry::make('start_date')
                            ->label('Start Date')
                            ->date(),

                        TextEntry::make('end_date')
                            ->label('End Date')
                            ->date(),
                    ]),
                ])->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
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

                IconColumn::make('is_published')
                    ->label('Published')
                    ->boolean(),
            ])
            ->recordUrl(fn (Exam $record): string => static::getUrl('view', ['record' => $record]))
            ->defaultSort('start_date', 'desc');
    }

    /**
     * The admin panel's exam tabs; Exam Schedule and Merged Subjects show only
     * to the class teacher of the exam's class, and the result tabs (Merit
     * Rankings, Tabulation Sheet, Exam Report, Marksheets) to the class
     * teacher always and to the class's other teachers once published.
     */
    public static function getRelations(): array
    {
        return [
            SubjectConfigsRelationManager::class,
            ScheduleRelationManager::class,
            SubjectMergesRelationManager::class,
            MeritRankingsRelationManager::class,
            TabulationSheetRelationManager::class,
            ExamReportRelationManager::class,
            MarksheetsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExams::route('/'),
            'class-exams' => ManageClassExams::route('/class-exams'),
            'view' => ViewExam::route('/{record}'),
        ];
    }
}
