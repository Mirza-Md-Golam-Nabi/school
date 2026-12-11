<?php

namespace App\Actions;

use App\Enums\ResultComponentSource;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ResultRule;
use App\Models\ResultRuleComponent;
use App\Models\Subject;
use App\Support\MarksheetLayout;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * The exams whose marks are entered on another exam's Enter Marks page: with
 * `combined_marks_entry` ticked on a Half Yearly made by a result rule, the
 * Tutorials chosen for its result (Tutorial-1, Tutorial-2...) get columns of
 * their own beside the Half Yearly's marks, in the page and in its Excel file.
 *
 * Each column's marks still belong to its own exam - they are saved as that
 * exam's results, so its own result and the rule's arithmetic are unchanged.
 */
class ResolveCombinedMarksEntryExams
{
    /**
     * The marks parts of a subject, in the order the page shows them.
     *
     * @var array<string, string>
     */
    public const PARTS = ['mcq' => 'MCQ', 'written' => 'CQ', 'practical' => 'Practical'];

    public function __construct(private readonly ResolveExamResultSources $resolveExamResultSources) {}

    /**
     * The exams entered together with this one, oldest first - none unless
     * the setting is on and a result rule makes the exam's result.
     *
     * @return EloquentCollection<int, Exam>
     */
    public function sourceExams(Exam $exam): EloquentCollection
    {
        if (! $exam->combined_marks_entry) {
            return new EloquentCollection;
        }

        $examTypeIds = $this->ruleExamTypeIds($exam);

        if ($examTypeIds === []) {
            return new EloquentCollection;
        }

        $examIds = $this->resolveExamResultSources
            ->selectedExamIdsByType($exam, $examTypeIds)
            ->flatten()
            ->all();

        return Exam::whereKey($examIds)
            ->with(['examType:id,name', 'class'])
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * One entry per exam entered together with this one that examines the
     * subject (or its main subject, for a paper): its label, the parts it
     * has with their full marks, the subject its marks are saved on, and
     * whether it is locked by its own published result.
     *
     * @return list<array{exam_id: int, label: string, date: ?string, storage_subject_id: int, subject_name: ?string, is_shared_by_papers: bool, parts: array<string, array{label: string, max: float}>, is_locked: bool}>
     */
    public function entriesFor(Exam $exam, int $subjectId): array
    {
        $sourceExams = $this->sourceExams($exam);

        if ($sourceExams->isEmpty()) {
            return [];
        }

        $parentSubjectId = Subject::withTrashed()->whereKey($subjectId)->value('parent_subject_id');
        $subjectIds = array_values(array_filter([$subjectId, $parentSubjectId !== null ? (int) $parentSubjectId : null]));

        // exam_id → subject_id → config
        $configs = ExamSubjectConfig::whereIn('exam_id', $sourceExams->modelKeys())
            ->whereIn('subject_id', $subjectIds)
            ->get()
            ->groupBy('exam_id')
            ->map(fn (EloquentCollection $examConfigs): EloquentCollection => $examConfigs->keyBy('subject_id'));

        $labels = $this->labels($sourceExams);
        $entries = [];
        $class = $exam->class;

        foreach ($sourceExams as $sourceExam) {
            $examConfigs = $configs->get($sourceExam->id);
            $config = $examConfigs?->get($subjectId) ?? ($parentSubjectId !== null ? $examConfigs?->get((int) $parentSubjectId) : null);

            if (! $config) {
                continue;
            }

            $parts = [];

            foreach (array_keys(self::PARTS) as $part) {
                if ($config->{"{$part}_total"} !== null) {
                    $parts["{$part}_marks"] = ['label' => MarksheetLayout::markPartLabel($part, $class), 'max' => (float) $config->{"{$part}_total"} + 0];
                }
            }

            if ($parts === []) {
                continue;
            }

            $entries[] = [
                'exam_id' => $sourceExam->id,
                'label' => $labels[$sourceExam->id],
                'date' => $sourceExam->start_date?->format('d M Y'),
                'storage_subject_id' => (int) $config->subject_id,
                'subject_name' => (int) $config->subject_id === $subjectId ? null : Subject::withTrashed()->whereKey($config->subject_id)->value('name'),
                'is_shared_by_papers' => (int) $config->subject_id !== $subjectId,
                'parts' => $parts,
                'is_locked' => (bool) $sourceExam->is_published,
            ];
        }

        return $entries;
    }

    /**
     * "Tutorial" when the type has one exam here, "Tutorial-1", "Tutorial-2"
     * (oldest first) when it has several.
     *
     * @param  EloquentCollection<int, Exam>  $sourceExams
     * @return array<int, string> exam_id → label
     */
    public function labels(EloquentCollection $sourceExams): array
    {
        $labels = [];

        foreach ($sourceExams->groupBy('exam_type_id') as $exams) {
            foreach ($exams->values() as $index => $sourceExam) {
                $name = $sourceExam->examType?->name ?? 'Exam';
                $labels[$sourceExam->id] = $exams->count() > 1 ? $name.'-'.($index + 1) : $name;
            }
        }

        return $labels;
    }

    /**
     * The exam types of the rule's exam parts: from the copy the result was
     * calculated with once published, otherwise from the rule as it is now.
     *
     * @return list<int>
     */
    private function ruleExamTypeIds(Exam $exam): array
    {
        $components = $exam->is_published && $exam->result_rule_snapshot
            ? collect($exam->result_rule_snapshot['components'] ?? [])
            : collect(ResultRule::forExam($exam)?->components ?? [])->map(fn (ResultRuleComponent $component): array => [
                'source' => $component->source->value,
                'exam_type_id' => $component->exam_type_id,
            ]);

        return $components
            ->filter(fn (array $component): bool => ($component['source'] ?? ResultComponentSource::Exam->value) === ResultComponentSource::Exam->value)
            ->pluck('exam_type_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === (int) $exam->exam_type_id)
            ->values()
            ->all();
    }
}
