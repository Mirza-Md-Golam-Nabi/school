<?php

namespace App\Actions;

use App\Enums\SubjectCopyStatus;
use App\Models\Exam;
use App\Models\ExamSubjectConfig;
use App\Models\ExamSubjectTemplate;
use App\Models\StudentResult;
use App\Models\Subject;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Copies another exam's subject configs - of any class - onto an exam
 * (Exams → Subject Configs → Copy From Exam), so the school need not type
 * the same marks again. plan() tells, per subject, what copying would do
 * (the preview); handle() copies the ticked subjects. The rules follow
 * "Apply Class Default": a subject whose marks are already entered is not
 * changed, one the exam's class does not teach is left out, an exam takes
 * a subject whole or by its papers (never both), and a subject deleted from
 * the exam comes back. Subjects the exam has that the source does not stay.
 */
class CopyExamSubjectConfigsAction
{
    /**
     * @param  list<int>|null  $onlySubjectIds  plan only these of the source's subjects
     * @return Collection<int, array{subject_id: int, name: string, status: SubjectCopyStatus, detail: ?string, settings: array<string, mixed>}>
     */
    public function plan(Exam $source, Exam $target, bool $updateExisting = true, ?array $onlySubjectIds = null): Collection
    {
        $sourceConfigs = $source->subjectConfigs()
            ->when($onlySubjectIds !== null, fn ($query) => $query->whereIn('subject_id', $onlySubjectIds))
            ->with('subject')
            ->orderedBySubject()
            ->get();

        /** @var Collection<int, ExamSubjectConfig> $targetConfigs */
        $targetConfigs = $target->subjectConfigs()->withTrashed()->get()->keyBy(fn (ExamSubjectConfig $config): int => (int) $config->subject_id);
        $configuredSubjectIds = $targetConfigs->keys();
        $taughtSubjectIds = Subject::taughtInClass((int) $target->class_id)->pluck('id')->map(fn (mixed $id): int => (int) $id);
        $subjectIdsWithMarks = StudentResult::where('exam_id', $target->id)->distinct()->pluck('subject_id')->map(fn (mixed $id): int => (int) $id);

        return $sourceConfigs->map(function (ExamSubjectConfig $config) use ($targetConfigs, $configuredSubjectIds, $taughtSubjectIds, $subjectIdsWithMarks, $updateExisting): array {
            $subjectId = (int) $config->subject_id;
            $settings = $config->only(ExamSubjectTemplate::MARKS_ATTRIBUTES);
            $existing = $targetConfigs->get($subjectId);
            $detail = null;

            if ($existing === null) {
                $status = match (true) {
                    ! $taughtSubjectIds->contains($subjectId) => SubjectCopyStatus::NotTaught,
                    $config->subject?->paperConflictAmong($configuredSubjectIds) !== null => SubjectCopyStatus::PaperConflict,
                    default => SubjectCopyStatus::Add,
                };

                if ($status === SubjectCopyStatus::Add) {
                    $configuredSubjectIds->push($subjectId);
                }
            } elseif ($existing->trashed()) {
                $status = $subjectIdsWithMarks->contains($subjectId) ? SubjectCopyStatus::HasMarks : SubjectCopyStatus::Restore;
            } elseif (! $updateExisting) {
                $status = SubjectCopyStatus::KeepExisting;
            } elseif (! (clone $existing)->fill($settings)->isDirty()) {
                $status = SubjectCopyStatus::Unchanged;
            } elseif ($subjectIdsWithMarks->contains($subjectId)) {
                $status = SubjectCopyStatus::HasMarks;
            } else {
                $status = SubjectCopyStatus::Update;
                $detail = (int) $existing->total_marks === (int) $settings['total_marks']
                    ? null
                    : "মোট নম্বর {$existing->total_marks} → {$settings['total_marks']}";
            }

            return [
                'subject_id' => $subjectId,
                'name' => $config->subject?->display_name ?? "Subject #{$subjectId}",
                'status' => $status,
                'detail' => $detail,
                'settings' => $settings,
            ];
        })->values();
    }

    /**
     * @param  list<int>  $subjectIds  the source's subjects ticked in the preview
     * @return array{added: int, updated: int, skipped: list<string>}
     */
    public function handle(Exam $source, Exam $target, array $subjectIds, bool $updateExisting = true): array
    {
        $summary = ['added' => 0, 'updated' => 0, 'skipped' => []];

        $plan = $this->plan($source, $target, $updateExisting, $subjectIds);

        DB::transaction(function () use ($plan, $target, &$summary): void {
            $configs = $target->subjectConfigs()->withTrashed()->get()->keyBy(fn (ExamSubjectConfig $config): int => (int) $config->subject_id);

            foreach ($plan as $row) {
                $config = $configs->get($row['subject_id']);

                switch ($row['status']) {
                    case SubjectCopyStatus::Add:
                        $target->subjectConfigs()->create(['subject_id' => $row['subject_id'], ...$row['settings']]);
                        $summary['added']++;
                        break;

                    case SubjectCopyStatus::Restore:
                        $config->fill($row['settings'])->restore();
                        $summary['added']++;
                        break;

                    case SubjectCopyStatus::Update:
                        $config->fill($row['settings'])->save();
                        $summary['updated']++;
                        break;

                    case SubjectCopyStatus::Unchanged:
                        break;

                    default:
                        $summary['skipped'][] = "{$row['name']} ({$row['status']->getLabel()})";
                }
            }
        });

        return $summary;
    }
}
