<?php

namespace App\Actions;

use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectTemplate;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fills a class's default subject configs for one exam type from somewhere
 * already set up - another class or exam type's defaults, or an exam's own
 * subject configs - so the school need not type the same marks again. Each
 * subject copied replaces that subject's default; other defaults stay. A
 * subject the class does not teach, or one whose main subject / paper is
 * already a default (an exam takes a subject whole or by its papers), is
 * skipped.
 */
class CopyExamSubjectTemplatesAction
{
    /**
     * @return array{copied: int, skipped: list<string>}
     */
    public function fromTemplates(int $sourceClassId, int $sourceExamTypeId, int $classId, int $examTypeId): array
    {
        $rows = ExamSubjectTemplate::query()
            ->where('class_id', $sourceClassId)
            ->where('exam_type_id', $sourceExamTypeId)
            ->orderedBySubject()
            ->get()
            ->map(fn (ExamSubjectTemplate $template): array => ['subject_id' => (int) $template->subject_id, ...$template->marksSettings()]);

        return $this->copy($rows, $classId, $examTypeId);
    }

    /**
     * An exam's subject configs become the defaults of its class (or the
     * given class) for its exam type.
     *
     * @return array{copied: int, skipped: list<string>}
     */
    public function fromExam(Exam $exam, ?int $classId = null): array
    {
        $rows = $exam->subjectConfigs()
            ->orderedBySubject()
            ->get()
            ->map(fn (ExamSubjectConfig $config): array => [
                'subject_id' => (int) $config->subject_id,
                ...$config->only(ExamSubjectTemplate::MARKS_ATTRIBUTES),
            ]);

        return $this->copy($rows, $classId ?? (int) $exam->class_id, (int) $exam->exam_type_id);
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{copied: int, skipped: list<string>}
     */
    private function copy(Collection $rows, int $classId, int $examTypeId): array
    {
        $summary = ['copied' => 0, 'skipped' => []];

        $taughtSubjectIds = Subject::taughtInClass($classId)->pluck('id')->map(fn (mixed $id): int => (int) $id);
        $subjects = Subject::withTrashed()->whereKey($rows->pluck('subject_id'))->get()->keyBy('id');

        DB::transaction(function () use ($rows, $classId, $examTypeId, $taughtSubjectIds, $subjects, &$summary): void {
            $templates = ExamSubjectTemplate::query()
                ->where('class_id', $classId)
                ->where('exam_type_id', $examTypeId)
                ->get()
                ->keyBy(fn (ExamSubjectTemplate $template): int => (int) $template->subject_id);

            foreach ($rows as $row) {
                $subject = $subjects->get($row['subject_id']);
                $template = $templates->get($row['subject_id']);

                if ($template === null && (
                    ! $taughtSubjectIds->contains($row['subject_id'])
                    || $subject?->paperConflictAmong($templates->keys()) !== null
                )) {
                    $summary['skipped'][] = $subject?->display_name ?? "Subject #{$row['subject_id']}";

                    continue;
                }

                $template ??= new ExamSubjectTemplate(['class_id' => $classId, 'exam_type_id' => $examTypeId, 'subject_id' => $row['subject_id']]);
                $template->fill(collect($row)->except('subject_id')->all())->save();

                $templates->put($row['subject_id'], $template);
                $summary['copied']++;
            }
        });

        return $summary;
    }
}
