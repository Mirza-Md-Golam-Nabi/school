<?php

namespace App\Filament\Resources\Exams\RelationManagers;

use App\Filament\Resources\Exams\Actions\ExamResultActions;
use App\Filament\Resources\Exams\RelationManagers\Concerns\SharedAsExamResult;
use App\Filament\Resources\Marksheets\Concerns\ManagesClassMarksheets;
use App\Filament\Resources\Marksheets\Schemas\MarksheetInfolist;
use App\Filament\Resources\Marksheets\Tables\MarksheetsTable;
use App\Models\Exam;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Support\PdfGenerationProgress;
use Filament\Facades\Filament;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * The exam's own marksheets: the same Generate / Download actions as
 * Document Management's class marksheet page, fixed to this exam, and the
 * list of its students' marksheets.
 */
class MarksheetsRelationManager extends RelationManager
{
    use ManagesClassMarksheets;
    use SharedAsExamResult {
        SharedAsExamResult::canViewForRecord as canViewResultForRecord;
    }

    protected static string $relationship = 'marksheets';

    protected static ?string $title = 'Marksheets';

    /**
     * On the teacher panel, whoever may see the exam's results (the class
     * teacher, and the class's other teachers once published); on the admin
     * panel, only users who may see marksheets in Document Management.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        if (! static::canViewResultForRecord($ownerRecord, $pageClass)) {
            return false;
        }

        return Filament::getCurrentPanel()?->getId() !== 'admin'
            || (bool) Auth::user()?->can('view_marksheets');
    }

    public function infolist(Schema $schema): Schema
    {
        return MarksheetInfolist::configure($schema);
    }

    public function table(Table $table): Table
    {
        return MarksheetsTable::configure($table, showsExam: false, canRegenerate: fn (): bool => ExamResultActions::canManage($this->getOwnerRecord()))
            ->description(fn (): ?View => PdfGenerationProgress::for(
                Marksheet::query()->where('exam_id', $this->getOwnerRecord()->getKey()),
                MarksheetBundle::query()->where('exam_id', $this->getOwnerRecord()->getKey()),
            )->toView('মার্কশিট'))
            ->filters([
                SelectFilter::make('section')
                    ->label('Section')
                    ->options(fn (): array => $this->getOwnerRecord()->class?->sections()->orderBy('name')->pluck('name', 'id')->all() ?? [])
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, $sectionId): Builder => $query->whereHas('student', fn (Builder $query) => $query->where('current_section_id', $sectionId)),
                    ))
                    ->visible(fn (): bool => (bool) $this->getOwnerRecord()->class?->sections()->exists()),
                ...$table->getFilters(),
            ])
            ->headerActions([
                $this->generateMarksheetsAction()
                    ->visible(fn (): bool => ExamResultActions::canManage($this->getOwnerRecord())),
                $this->downloadMarksheetsAction(),
            ])
            ->emptyStateHeading('এখনো কোনো marksheet তৈরি হয়নি')
            ->emptyStateDescription('আগে Exam-এর "Calculate Rankings" চালান, তারপর "Generate Marksheets" বাটন চাপুন।');
    }

    protected function marksheetClassId(): int
    {
        return (int) $this->getOwnerRecord()->class_id;
    }

    protected function fixedMarksheetExam(): ?Exam
    {
        /** @var Exam $exam */
        $exam = $this->getOwnerRecord();

        return $exam;
    }
}
