<?php

namespace App\Filament\Resources\Marksheets\Pages;

use App\Filament\Resources\Marksheets\Concerns\ManagesClassMarksheets;
use App\Filament\Resources\Marksheets\MarksheetResource;
use App\Filament\Resources\Marksheets\Tables\MarksheetsTable;
use App\Models\Classes;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Support\PdfGenerationProgress;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;

class ManageClassMarksheets extends ListRecords
{
    use ManagesClassMarksheets;

    protected static string $resource = MarksheetResource::class;

    #[Url(as: 'class')]
    public int $classId = 0;

    public function getTitle(): string|Htmlable
    {
        if ($this->classId) {
            return (Classes::query()->find($this->classId)?->name ?? 'Class').' - Marksheets';
        }

        return 'Marksheets';
    }

    public function table(Table $table): Table
    {
        $table = parent::table($table)
            ->modifyQueryUsing(fn (Builder $query) => $query->whereHas(
                'student', fn ($q) => $q->where('current_class_id', $this->classId)
            ))
            ->description(fn (): ?View => PdfGenerationProgress::for(
                Marksheet::query()->whereHas('student', fn (Builder $query) => $query->where('current_class_id', $this->classId)),
                MarksheetBundle::query()->whereHas('exam', fn (Builder $query) => $query->where('class_id', $this->classId)),
            )->toView('মার্কশিট'));

        $examFilter = $table->getFilter('exam_id');

        if ($examFilter instanceof SelectFilter) {
            $examFilter->options(fn (): array => MarksheetsTable::examFilterOptions($this->classId));
        }

        return $table;
    }

    protected function marksheetClassId(): int
    {
        return $this->classId;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('All Classes')
                ->url(MarksheetResource::getUrl('index'))
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray'),

            $this->generateMarksheetsAction(),

            $this->downloadMarksheetsAction(),
        ];
    }
}
