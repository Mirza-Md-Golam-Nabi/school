<?php

namespace App\Filament\Concerns;

use App\Actions\ResolveCombinedMarksEntryExams;
use App\Actions\SaveCombinedExamMarksAction;
use App\Models\Exam;
use App\Models\StudentResult;
use Illuminate\Support\Facades\Validator;

/**
 * The Tutorial-1, Tutorial-2... columns of the Enter Marks page, shown where
 * the exam has `combined_marks_entry` ticked. Each column's marks are saved
 * as its own exam's results; a column whose exam is published is locked.
 *
 * Expects the page's $examId, $subjectId, $classId and getStudents().
 */
trait EntersCombinedExamMarks
{
    /** @var array<int|string, array<int|string, array<string, mixed>>> exam_id → student_id → part marks + is_absent */
    public array $combinedMarks = [];

    /**
     * @return list<array{exam_id: int, label: string, date: ?string, storage_subject_id: int, subject_name: ?string, is_shared_by_papers: bool, parts: array<string, array{label: string, max: float}>, is_locked: bool}>
     */
    public function getCombinedMarksEntries(): array
    {
        return once(function (): array {
            $exam = Exam::find($this->examId);

            return $exam ? app(ResolveCombinedMarksEntryExams::class)->entriesFor($exam, $this->subjectId) : [];
        });
    }

    protected function loadCombinedMarks(): void
    {
        $this->combinedMarks = [];
        $studentIds = $this->getStudents()->pluck('id');

        foreach ($this->getCombinedMarksEntries() as $entry) {
            $results = StudentResult::where('exam_id', $entry['exam_id'])
                ->where('subject_id', $entry['storage_subject_id'])
                ->whereIn('student_id', $studentIds)
                ->get()
                ->keyBy('student_id');

            foreach ($studentIds as $studentId) {
                $result = $results->get($studentId);
                $mark = ['is_absent' => (bool) ($result?->is_absent ?? false)];

                foreach (array_keys($entry['parts']) as $field) {
                    $mark[$field] = $result?->{$field} === null ? null : (float) $result->{$field} + 0;
                }

                $this->combinedMarks[$entry['exam_id']][$studentId] = $mark;
            }
        }
    }

    /**
     * Checks every open column against its exam's full marks - before
     * anything is saved, so a wrong number stops the whole save.
     */
    protected function validateCombinedMarks(): void
    {
        $rules = [];
        $attributes = [];

        foreach ($this->getCombinedMarksEntries() as $entry) {
            if ($entry['is_locked']) {
                continue;
            }

            foreach ($entry['parts'] as $field => $part) {
                $key = "combinedMarks.{$entry['exam_id']}.*.{$field}";
                $rules[$key] = ['nullable', 'numeric', 'min:0', 'max:'.$part['max']];
                $attributes[$key] = count($entry['parts']) > 1 ? "{$entry['label']} {$part['label']}" : $entry['label'];
            }
        }

        if ($rules !== []) {
            Validator::make(['combinedMarks' => $this->combinedMarks], $rules, [], $attributes)->validate();
        }
    }

    protected function saveCombinedMarks(): void
    {
        $entries = $this->getCombinedMarksEntries();

        if ($entries === []) {
            return;
        }

        app(SaveCombinedExamMarksAction::class)->handle(
            $entries,
            $this->classId,
            $this->combinedMarks,
            $this->getStudents()->pluck('id')->map(fn (mixed $id): int => (int) $id)->all(),
        );
    }
}
