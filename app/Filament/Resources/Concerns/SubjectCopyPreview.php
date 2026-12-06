<?php

namespace App\Filament\Resources\Concerns;

use App\Enums\SubjectCopyStatus;
use App\Models\Exam;
use Closure;
use Filament\Forms\Components\CheckboxList;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * The preview in every "copy subject configs" modal (an exam's Copy From
 * Exam, a class's Copy From Exam / Copy From Class): each subject of the
 * chosen source with what copying it would do, ticked by default when it
 * would change something, and a count of what the copy will do. The plan is
 * worked out once per request for each choice of source.
 */
class SubjectCopyPreview
{
    /**
     * @var array<string, Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string}>>
     */
    private array $plans = [];

    /**
     * @param  Closure(Get): ?Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string}>  $resolvePlan  null until a source is chosen
     * @param  list<string>  $dependsOn  the form fields the plan is worked out from
     */
    public function __construct(private Closure $resolvePlan, private array $dependsOn) {}

    /**
     * @return Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string}>
     */
    public function plan(Get $get): Collection
    {
        $key = json_encode(array_map(fn (string $field): mixed => $get($field), $this->dependsOn));

        return $this->plans[$key] ??= ($this->resolvePlan)($get) ?? collect();
    }

    /**
     * Ticks every subject whose copy would change something - call when the
     * source (or anything the plan depends on) changes.
     */
    public function selectAll(Get $get, Set $set): void
    {
        $set('subject_ids', $this->copyableSubjectIds($get));
    }

    /**
     * @return array<int, mixed>
     */
    public function components(): array
    {
        return [
            CheckboxList::make('subject_ids')
                ->label('Subjects')
                ->helperText('যে বিষয় কপি করতে চান না, তার টিক তুলে দিন। ধূসর বিষয়গুলো কপি হবে না।')
                ->options(fn (Get $get): array => $this->plan($get)->pluck('name', 'subject_id')->all())
                ->descriptions(fn (Get $get): array => $this->plan($get)
                    ->mapWithKeys(fn (array $row): array => [$row['subject_id'] => self::statusHtml($row)])
                    ->all())
                ->disableOptionWhen(fn (Get $get, mixed $value): bool => ! in_array((int) $value, $this->copyableSubjectIds($get), true))
                ->bulkToggleable()
                ->columns(['default' => 1, 'md' => 2])
                ->required()
                ->live()
                ->visible(fn (Get $get): bool => $this->plan($get)->isNotEmpty()),

            TextEntry::make('copy_preview')
                ->label('Preview')
                ->state(fn (Get $get): HtmlString => $this->summaryHtml($get))
                ->html()
                ->visible(fn (Get $get): bool => $this->plan($get)->isNotEmpty()),
        ];
    }

    /**
     * Exams of a class that have subject configs, newest first - labelled
     * with their start date, since a class can have several exams of one
     * type in a session (Class Test 1, 2 ...).
     *
     * @return array<int, string>
     */
    public static function examOptions(int $classId, ?int $exceptExamId = null): array
    {
        return Exam::query()
            ->where('class_id', $classId)
            ->when($exceptExamId, fn ($query) => $query->whereKeyNot($exceptExamId))
            ->whereHas('subjectConfigs')
            ->with('examType')
            ->orderByDesc('session_year')
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get()
            ->mapWithKeys(fn (Exam $exam): array => [
                $exam->id => "{$exam->examType?->name} ({$exam->session_label}) - {$exam->start_date?->format('d M Y')}",
            ])
            ->all();
    }

    /**
     * @return list<int>
     */
    private function copyableSubjectIds(Get $get): array
    {
        return $this->plan($get)
            ->filter(fn (array $row): bool => $row['status']->willCopy())
            ->pluck('subject_id')
            ->values()
            ->all();
    }

    /**
     * @param  array{status: SubjectCopyStatus, detail: ?string}  $row
     */
    private static function statusHtml(array $row): HtmlString
    {
        $color = match ($row['status']) {
            SubjectCopyStatus::Add, SubjectCopyStatus::Restore => 'text-success-600 dark:text-success-400',
            SubjectCopyStatus::Update => 'text-warning-600 dark:text-warning-400',
            default => 'text-gray-500 dark:text-gray-400',
        };

        $text = collect([$row['status']->getLabel(), $row['detail']])->filter()->implode(' - ');

        return new HtmlString('<span class="text-xs sm:text-sm '.$color.'">'.e($text).'</span>');
    }

    private function summaryHtml(Get $get): HtmlString
    {
        $plan = $this->plan($get);
        $selectedIds = array_map('intval', (array) $get('subject_ids'));
        $selected = $plan->filter(fn (array $row): bool => $row['status']->willCopy() && in_array($row['subject_id'], $selectedIds, true));

        $added = $selected->filter(fn (array $row): bool => in_array($row['status'], [SubjectCopyStatus::Add, SubjectCopyStatus::Restore], true))->count();
        $updated = $selected->where('status', SubjectCopyStatus::Update)->count();
        $notCopied = $plan->count() - $selected->count();

        $lines = [
            $selected->isEmpty()
                ? '<div class="text-danger-600 dark:text-danger-400">কোনো বিষয় বাছাই করা হয়নি - কিছুই কপি হবে না।</div>'
                : "<div><strong>{$selected->count()}</strong>টা বিষয় কপি হবে: {$added}টা নতুন যোগ, {$updated}টার নম্বর বদলাবে।</div>",
            $notCopied > 0 ? "<div class=\"text-gray-500 dark:text-gray-400\">{$notCopied}টা বিষয় কপি হবে না (বাদ, টিক তোলা বা আগের মতোই আছে)।</div>" : null,
        ];

        return new HtmlString('<div class="space-y-1 text-xs sm:text-sm">'.implode('', array_filter($lines)).'</div>');
    }
}
