<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use App\Enums\ClassLevel;
use App\Filament\Resources\Concerns\PageOrientationFields;
use App\Filament\Resources\Exams\RelationManagers\Concerns\SharedWithExamClassTeacher;
use App\Http\Controllers\ExamTabulationSheetPdfController;
use App\Models\GradeScale;
use App\Models\Section as SectionModel;
use App\Models\StudentMeritRanking;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TabulationSheetRelationManager extends RelationManager
{
    use SharedWithExamClassTeacher;

    protected static string $relationship = 'meritRankings';

    protected static ?string $title = 'Tabulation Sheet';

    private const ALL_SECTIONS = 'all';

    /**
     * Which students the PDF holds: the whole class in one list or section by
     * section, or only one of the sections the exam has ranked students in.
     *
     * @return array<int|string, string>
     */
    private function sectionOptions(): array
    {
        $exam = $this->getOwnerRecord();

        return [
            self::ALL_SECTIONS => 'All (একসাথে এক তালিকায়)',
            ExamTabulationSheetPdfController::SEPARATE_SECTIONS => 'All (প্রতি সেকশন আলাদা পাতায়)',
        ] + $exam->class->sections()
            ->whereIn('id', $exam->meritRankings()->select('section_id'))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (SectionModel $section): array => [$section->id => "শুধু {$section->title()}"])
            ->all();
    }

    public function table(Table $table): Table
    {
        $exam = $this->getOwnerRecord();
        $hasGroup = $exam->class?->has_group ?? false;
        $hasSections = $exam->class?->sections()->exists() ?? false;

        return $table
            ->columns([
                TextColumn::make('student.roll_no')
                    ->label('Roll')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('student.user.name')
                    ->label('Student Name')
                    ->searchable()
                    ->sortable(),

                TextColumn::make('student.group.name')
                    ->label('Group')
                    ->alignCenter()
                    ->placeholder('-')
                    ->visible($hasGroup),

                TextColumn::make('section.name')
                    ->label('Section')
                    ->alignCenter()
                    ->placeholder('-')
                    ->visible($hasSections),

                TextColumn::make('total_marks')
                    ->label('Total Marks')
                    ->alignCenter()
                    ->sortable(),

                TextColumn::make('gpa')
                    ->label('GPA')
                    ->alignCenter()
                    ->sortable()
                    ->badge()
                    ->formatStateUsing(fn ($state): string => number_format((float) $state, 2))
                    ->color(fn ($state): string => GradeScale::fromGpa((float) $state)?->color ?? 'gray'),

                TextColumn::make('grade')
                    ->label('Grade')
                    ->alignCenter()
                    ->badge()
                    ->state(fn (StudentMeritRanking $record): string => GradeScale::fromGpa((float) $record->gpa)?->letter_grade ?? '-')
                    ->color(fn (StudentMeritRanking $record): string => GradeScale::fromGpa((float) $record->gpa)?->color ?? 'gray'),

                TextColumn::make('class_rank')
                    ->label('Rank')
                    ->alignCenter()
                    ->sortable()
                    ->badge()
                    ->placeholder('Absent')
                    ->color('primary'),
            ])
            ->headerActions([
                Action::make('downloadTabulationSheet')
                    ->label('Download Tabulation Sheet (PDF)')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->color('info')
                    ->visible(fn (): bool => $this->getOwnerRecord()->meritRankings()->exists())
                    ->schema([
                        Section::make('Page Setup')
                            ->schema([
                                Radio::make('section')
                                    ->label('Section')
                                    ->options(fn (): array => $this->sectionOptions())
                                    ->default(self::ALL_SECTIONS)
                                    ->visible($hasSections)
                                    ->required(),

                                PageOrientationFields::preview(),

                                PageOrientationFields::radio(default: fn (): string => $this->getOwnerRecord()->class?->level === ClassLevel::Primary ? 'P' : 'L')
                                    ->label('Orientation'),

                                Radio::make('pageSize')
                                    ->label('Page Size')
                                    ->options([
                                        'A4' => 'A4',
                                        'A3' => 'A3',
                                        'Legal' => 'Legal',
                                    ])
                                    ->default('A4')
                                    ->inline()
                                    ->inlineLabel(false)
                                    ->required(),

                                Radio::make('subjectLanguage')
                                    ->label('Subject Name Language')
                                    ->options([
                                        'en' => 'English',
                                        'bn' => 'বাংলা',
                                    ])
                                    ->default(fn (): string => app()->getLocale())
                                    ->inline()
                                    ->inlineLabel(false)
                                    ->required(),
                            ]),
                    ])
                    ->modalWidth('md')
                    ->modalHeading('Download Tabulation Sheet (PDF)')
                    ->modalSubmitActionLabel('Download')
                    ->action(fn (array $data) => $this->redirect(route('exams.tabulation-sheet.download', [
                        'exam' => $this->getOwnerRecord(),
                        'pageSize' => $data['pageSize'] ?? 'A4',
                        'orientation' => $data['orientation'] ?? 'P',
                        'subjectLanguage' => $data['subjectLanguage'] ?? 'en',
                        ...(($data['section'] ?? self::ALL_SECTIONS) === self::ALL_SECTIONS ? [] : ['section' => $data['section']]),
                    ]))),
            ])
            ->defaultSort('student.roll_no')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['student.user', 'student.group', 'section']))
            ->emptyStateHeading('এখনো কোনো ranking calculate করা হয়নি')
            ->emptyStateDescription('আগে Exam-এর "Calculate Rankings" বাটন থেকে ranking calculate করুন।')
            ->paginated(false);
    }
}
