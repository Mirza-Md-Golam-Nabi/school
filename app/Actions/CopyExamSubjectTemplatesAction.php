<?php

namespace App\Actions;

use App\Enums\SubjectCopyStatus;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectTemplate;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fills a class's default subject configs for one exam type from somewhere
 * already set up - another class or exam type's defaults, or an exam's own
 * subject configs (of any class) - so the school need not type the same
 * marks again. The plan*() methods tell, per subject, what copying would do
 * (the preview); the from*() methods copy the ticked subjects. Each subject
 * copied replaces that subject's default; other defaults stay. A subject the
 * class does not teach, or one whose main subject / paper is already a
 * default (an exam takes a subject whole or by its papers), is skipped.
 */
class CopyExamSubjectTemplatesAction
{
    /**
     * @return Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string, settings: array<string, mixed>}>
     */
    public function planFromTemplates(int $sourceClassId, int $sourceExamTypeId, int $classId, int $examTypeId): Collection
    {
        return $this->plan($this->templateRows($sourceClassId, $sourceExamTypeId), $classId, $examTypeId);
    }

    /**
     * @param  list<int>|null  $subjectIds  copy only these (the subjects ticked in the preview)
     * @return array{copied: int, skipped: list<string>}
     */
    public function fromTemplates(int $sourceClassId, int $sourceExamTypeId, int $classId, int $examTypeId, ?array $subjectIds = null): array
    {
        return $this->copy($this->templateRows($sourceClassId, $sourceExamTypeId, $subjectIds), $classId, $examTypeId);
    }

    /**
     * An exam's subject configs as the defaults of the given class (its own
     * class unless given) for the exam's type.
     *
     * @return Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string, settings: array<string, mixed>}>
     */
    public function planFromExam(Exam $exam, ?int $classId = null): Collection
    {
        return $this->plan($this->examRows($exam), $classId ?? (int) $exam->class_id, (int) $exam->exam_type_id);
    }

    /**
     * @param  list<int>|null  $subjectIds  copy only these (the subjects ticked in the preview)
     * @return array{copied: int, skipped: list<string>}
     */
    public function fromExam(Exam $exam, ?int $classId = null, ?array $subjectIds = null): array
    {
        return $this->copy($this->examRows($exam, $subjectIds), $classId ?? (int) $exam->class_id, (int) $exam->exam_type_id);
    }

    /**
     * @param  list<int>|null  $subjectIds
     * @return Collection<int, array{subject_id: int, name: string, settings: array<string, mixed>}>
     */
    private function templateRows(int $classId, int $examTypeId, ?array $subjectIds = null): Collection
    {
        return ExamSubjectTemplate::query()
            ->where('class_id', $classId)
            ->where('exam_type_id', $examTypeId)
            ->when($subjectIds !== null, fn ($query) => $query->whereIn('subject_id', $subjectIds))
            ->with('subject')
            ->orderedBySubject()
            ->get()
            ->map(fn (ExamSubjectTemplate $template): array => [
                'subject_id' => (int) $template->subject_id,
                'name' => $template->subject?->display_name ?? "Subject #{$template->subject_id}",
                'settings' => $template->marksSettings(),
            ]);
    }

    /**
     * @param  list<int>|null  $subjectIds
     * @return Collection<int, array{subject_id: int, name: string, settings: array<string, mixed>}>
     */
    private function examRows(Exam $exam, ?array $subjectIds = null): Collection
    {
        return $exam->subjectConfigs()
            ->when($subjectIds !== null, fn ($query) => $query->whereIn('subject_id', $subjectIds))
            ->with('subject')
            ->orderedBySubject()
            ->get()
            ->map(fn (ExamSubjectConfig $config): array => [
                'subject_id' => (int) $config->subject_id,
                'name' => $config->subject?->display_name ?? "Subject #{$config->subject_id}",
                'settings' => $config->only(ExamSubjectTemplate::MARKS_ATTRIBUTES),
            ]);
    }

    /**
     * @param  Collection<int, array{subject_id: int, name: string, settings: array<string, mixed>}>  $rows
     * @return Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string, settings: array<string, mixed>}>
     */
    private function plan(Collection $rows, int $classId, int $examTypeId): Collection
    {
        /** @var Collection<int, ExamSubjectTemplate> $templates */
        $templates = ExamSubjectTemplate::query()
            ->where('class_id', $classId)
            ->where('exam_type_id', $examTypeId)
            ->get()
            ->keyBy(fn (ExamSubjectTemplate $template): int => (int) $template->subject_id);
        $templatedSubjectIds = $templates->keys();

        $taughtSubjectIds = Subject::taughtInClass($classId)->pluck('id')->map(fn (mixed $id): int => (int) $id);
        $subjects = Subject::withTrashed()->whereKey($rows->pluck('subject_id'))->get()->keyBy('id');

        return $rows->map(function (array $row) use ($templates, $templatedSubjectIds, $taughtSubjectIds, $subjects): array {
            $existing = $templates->get($row['subject_id']);
            $detail = null;

            if ($existing === null) {
                $status = match (true) {
                    ! $taughtSubjectIds->contains($row['subject_id']) => SubjectCopyStatus::NotTaught,
                    $subjects->get($row['subject_id'])?->paperConflictAmong($templatedSubjectIds) !== null => SubjectCopyStatus::PaperConflict,
                    default => SubjectCopyStatus::Add,
                };

                if ($status === SubjectCopyStatus::Add) {
                    $templatedSubjectIds->push($row['subject_id']);
                }
            } elseif (! (clone $existing)->fill($row['settings'])->isDirty()) {
                $status = SubjectCopyStatus::Unchanged;
            } else {
                $status = SubjectCopyStatus::Update;
                $detail = (int) $existing->total_marks === (int) $row['settings']['total_marks']
                    ? null
                    : "মোট নম্বর {$existing->total_marks} → {$row['settings']['total_marks']}";
            }

            return [...$row, 'status' => $status, 'detail' => $detail];
        })->values();
    }

    /**
     * @param  Collection<int, array{subject_id: int, name: string, settings: array<string, mixed>}>  $rows
     * @return array{copied: int, skipped: list<string>}
     */
    private function copy(Collection $rows, int $classId, int $examTypeId): array
    {
        $summary = ['copied' => 0, 'skipped' => []];

        $plan = $this->plan($rows, $classId, $examTypeId);

        DB::transaction(function () use ($plan, $classId, $examTypeId, &$summary): void {
            $templates = ExamSubjectTemplate::query()
                ->where('class_id', $classId)
                ->where('exam_type_id', $examTypeId)
                ->get()
                ->keyBy(fn (ExamSubjectTemplate $template): int => (int) $template->subject_id);

            foreach ($plan as $row) {
                if ($row['status'] === SubjectCopyStatus::Unchanged) {
                    continue;
                }

                if (! $row['status']->willCopy()) {
                    $summary['skipped'][] = $row['name'];

                    continue;
                }

                ($templates->get($row['subject_id']) ?? new ExamSubjectTemplate(['class_id' => $classId, 'exam_type_id' => $examTypeId, 'subject_id' => $row['subject_id']]))
                    ->fill($row['settings'])
                    ->save();

                $summary['copied']++;
            }
        });

        return $summary;
    }
}
