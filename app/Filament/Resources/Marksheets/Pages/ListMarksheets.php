<?php

namespace App\Filament\Resources\Marksheets\Pages;

use App\Actions\AttachClassDocumentStatsAction;
use App\Actions\GenerateMarksheetsForExamTypeAction;
use App\Enums\MarksheetOrientation;
use App\Filament\Resources\Concerns\PageOrientationFields;
use App\Filament\Resources\Marksheets\MarksheetResource;
use App\Models\Classes;
use App\Models\ExamType;
use App\Models\Marksheet;
use App\Models\MarksheetBundle;
use App\Support\PdfGenerationProgress;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

class ListMarksheets extends Page
{
    /**
     * Generate dialog choice: each class prints in its own marksheet setting.
     */
    public const ORIENTATION_FROM_SETTINGS = 'settings';

    protected static string $resource = MarksheetResource::class;

    protected string $view = 'filament.resources.marksheets.pages.list-marksheets';

    /**
     * Computed on every render instead of stored in a public property:
     * Livewire re-fetches a public Eloquent collection from its IDs on
     * each request, which would drop the attached card stats.
     *
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $classes = Classes::active()
            ->orderBy('order', 'asc')
            ->get();

        return [
            'classes' => app(AttachClassDocumentStatsAction::class)->handle($classes, Marksheet::class, 'marksheetStats', 'total_marksheets'),
            'generationProgress' => PdfGenerationProgress::for(Marksheet::query(), MarksheetBundle::query())->toView('মার্কশিট'),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generateMarksheets')
                ->label('Generate Marksheets')
                ->icon(Heroicon::OutlinedDocumentPlus)
                ->color('success')
                ->schema([
                    Select::make('exam_type_id')
                        ->label('Exam')
                        ->options(fn () => ExamType::query()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->native(false)
                        ->required(),
                    PageOrientationFields::preview(),
                    Radio::make('orientation')
                        ->label('Page Orientation')
                        ->options([
                            self::ORIENTATION_FROM_SETTINGS => 'প্রতিটা ক্লাসের মার্কশিট সেটিং অনুযায়ী',
                            ...collect(MarksheetOrientation::cases())->mapWithKeys(fn (MarksheetOrientation $orientation): array => [$orientation->value => $orientation->getLabel()])->all(),
                        ])
                        ->default(self::ORIENTATION_FROM_SETTINGS)
                        ->live()
                        ->required(),
                ])
                ->modalHeading('Generate Marksheets')
                ->modalDescription('Marksheets will be generated for every class that has this exam, for students who already have a calculated ranking. Run "Calculate Rankings" on the exam first if needed.')
                ->modalSubmitActionLabel('Generate')
                ->action(function (array $data) {
                    $examType = ExamType::findOrFail($data['exam_type_id']);

                    $result = app(GenerateMarksheetsForExamTypeAction::class)
                        ->handle($examType, auth()->id(), MarksheetOrientation::tryFrom((string) ($data['orientation'] ?? ''))?->value);

                    Notification::make()
                        ->title('Marksheet generation queued')
                        ->body(
                            "Created: {$result['created']} | Regenerated: {$result['regenerated']} | ".
                            "Skipped (no ranking yet): {$result['skipped_no_ranking']}"
                        )
                        ->success()
                        ->send();

                    $this->redirect(MarksheetResource::getUrl('index'));
                }),
        ];
    }
}
