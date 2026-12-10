<?php

namespace App\Filament\Widgets;

use App\Actions\CalculateMarksEntryProgressAction;
use App\Filament\Resources\Exams\ExamResource;
use App\Models\Exam;
use App\Support\BengaliNumber;
use Filament\Widgets\Widget;

/**
 * The exams that have started but are not yet published, with the subjects
 * whose marks are still missing for some students.
 */
class MarksEntryPendingWidget extends Widget
{
    protected string $view = 'filament.widgets.marks-entry-pending';

    protected static ?int $sort = 8;

    protected int|string|array $columnSpan = [
        'default' => 'full',
    ];

    protected static bool $isLazy = false;

    public static function canView(): bool
    {
        return ExamResource::canViewAny();
    }

    /**
     * @return array<string, mixed>
     */
    public function getViewData(): array
    {
        $exams = Exam::query()
            ->inCurrentSessionOrCarriedOver()
            ->where('is_published', false)
            ->where('start_date', '<=', today()->toDateString())
            ->with(['examType', 'class'])
            ->orderBy('start_date')
            ->get();

        $progressAction = app(CalculateMarksEntryProgressAction::class);

        $items = [];

        foreach ($exams as $exam) {
            $pendingSubjects = $progressAction->handle($exam)
                ->filter(fn (array $progress): bool => $progress['pending'] > 0);

            if ($pendingSubjects->isEmpty()) {
                continue;
            }

            $items[] = [
                'label' => collect([$exam->examType?->name, $exam->class?->name])->filter()->implode(' - '),
                'count' => __(':count subjects left', ['count' => BengaliNumber::localize((string) $pendingSubjects->count())]),
                'subjects' => $pendingSubjects
                    ->map(fn (array $progress): string => $progress['config']->subjectDisplayName().' ('.BengaliNumber::localize((string) $progress['pending']).')')
                    ->implode(', '),
                'url' => ExamResource::getUrl('edit', ['record' => $exam]),
            ];
        }

        return ['items' => $items];
    }
}
