<?php

namespace App\Actions;

use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectTemplate;
use App\Models\StudentResult;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Gives an exam its class's default subject configs for the exam's type
 * (Classes → Default Subject Configs): runs once when the exam is created,
 * and again only on "Apply Class Default". A subject the exam does not have
 * yet is added (one deleted from the exam comes back); one it has takes the
 * default's marks - unless marks are already entered for it, since changing
 * its full or pass marks would change results already given. Subjects the
 * exam has that the default does not are left alone.
 */
class ApplyExamSubjectTemplatesAction
{
    /**
     * @return array{added: int, updated: int, has_template: bool, skipped_with_marks: list<string>, skipped_other: list<string>}
     */
    public function handle(Exam $exam): array
    {
        $summary = ['added' => 0, 'updated' => 0, 'has_template' => false, 'skipped_with_marks' => [], 'skipped_other' => []];

        $templates = ExamSubjectTemplate::query()
            ->where('class_id', $exam->class_id)
            ->where('exam_type_id', $exam->exam_type_id)
            ->with('subject')
            ->orderedBySubject()
            ->get();

        if ($templates->isEmpty()) {
            return $summary;
        }

        $summary['has_template'] = true;

        $taughtSubjectIds = Subject::taughtInClass($exam->class_id)->pluck('id')->map(fn (mixed $id): int => (int) $id);
        $subjectIdsWithMarks = StudentResult::where('exam_id', $exam->id)->distinct()->pluck('subject_id')->map(fn (mixed $id): int => (int) $id);

        DB::transaction(function () use ($exam, $templates, $taughtSubjectIds, $subjectIdsWithMarks, &$summary): void {
            /** @var Collection<int, ExamSubjectConfig> $configs */
            $configs = $exam->subjectConfigs()->withTrashed()->get()->keyBy(fn (ExamSubjectConfig $config): int => (int) $config->subject_id);

            foreach ($templates as $template) {
                $subjectId = (int) $template->subject_id;
                $subjectName = $template->subject?->display_name ?? "Subject #{$subjectId}";
                $config = $configs->get($subjectId);

                if ($config === null) {
                    if (! $taughtSubjectIds->contains($subjectId) || $template->subject?->paperConflictAmong($configs->keys()) !== null) {
                        $summary['skipped_other'][] = $subjectName;

                        continue;
                    }

                    $configs->put($subjectId, $exam->subjectConfigs()->create(['subject_id' => $subjectId, ...$template->marksSettings()]));
                    $summary['added']++;

                    continue;
                }

                $config->fill($template->marksSettings());

                if (! $config->trashed() && ! $config->isDirty()) {
                    continue;
                }

                if ($subjectIdsWithMarks->contains($subjectId)) {
                    $summary['skipped_with_marks'][] = $subjectName;

                    continue;
                }

                $config->trashed() ? $config->restore() : $config->save();
                $summary['updated']++;
            }
        });

        return $summary;
    }
}
