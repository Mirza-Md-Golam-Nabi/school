<?php

namespace App\Actions;

use App\Models\StudentResult;

/**
 * Saves the marks typed in an exam's combined-entry columns (Tutorial-1,
 * Tutorial-2...) as results of their own exams. A column whose exam is
 * published is locked and never saved.
 */
class SaveCombinedExamMarksAction
{
    /**
     * @param  list<array{exam_id: int, storage_subject_id: int, parts: array<string, array{label: string, max: float}>, is_locked: bool}>  $entries  from ResolveCombinedMarksEntryExams::entriesFor()
     * @param  array<int|string, array<int|string, array<string, mixed>>>  $marks  exam_id → student_id → part marks + is_absent
     * @param  list<int>  $studentIds  the students on the page; others are ignored
     * @return int results saved
     */
    public function handle(array $entries, int $classId, array $marks, array $studentIds): int
    {
        $saved = 0;

        foreach ($entries as $entry) {
            if ($entry['is_locked'] || ! isset($marks[$entry['exam_id']])) {
                continue;
            }

            $existingResults = StudentResult::where('exam_id', $entry['exam_id'])
                ->where('subject_id', $entry['storage_subject_id'])
                ->whereIn('student_id', $studentIds)
                ->get()
                ->keyBy('student_id');

            foreach ($studentIds as $studentId) {
                $mark = $marks[$entry['exam_id']][$studentId] ?? null;

                if (! is_array($mark)) {
                    continue;
                }

                $existing = $existingResults->get($studentId);
                $attributes = $this->attributesFor($entry, $mark, $existing);

                if (! $this->changes($attributes, $existing)) {
                    continue;
                }

                ($existing ?? new StudentResult([
                    'exam_id' => $entry['exam_id'],
                    'subject_id' => $entry['storage_subject_id'],
                    'student_id' => $studentId,
                ]))->fill(['class_id' => $classId, ...$attributes])->save();

                $saved++;
            }
        }

        return $saved;
    }

    /**
     * The result attributes after one student's boxes: the column's parts
     * and Absent replace what is saved; an absence kept for one part only
     * (theory or practical, given on the exam's own page) stays unless the
     * student is marked present after being wholly absent.
     *
     * @param  array{parts: array<string, array{label: string, max: float}>}  $entry
     * @param  array<string, mixed>  $mark
     * @return array{mcq_marks: mixed, written_marks: mixed, practical_marks: mixed, is_absent: bool, is_theory_absent: bool, is_practical_absent: bool}
     */
    public function attributesFor(array $entry, array $mark, ?StudentResult $existing): array
    {
        $merged = [
            'mcq_marks' => $existing?->mcq_marks,
            'written_marks' => $existing?->written_marks,
            'practical_marks' => $existing?->practical_marks,
            'is_theory_absent' => (bool) $existing?->is_theory_absent,
            'is_practical_absent' => (bool) $existing?->is_practical_absent,
        ];

        foreach (array_keys($entry['parts']) as $field) {
            $merged[$field] = $mark[$field] ?? null;
        }

        if ((bool) ($mark['is_absent'] ?? false)) {
            $merged['is_theory_absent'] = $merged['is_practical_absent'] = true;
        } elseif ($existing?->is_absent) {
            $merged['is_theory_absent'] = $merged['is_practical_absent'] = false;
        }

        return StudentResult::markEntryAttributes($merged, true);
    }

    /**
     * Whether saving would change anything: a new row only when something
     * was given, an existing one only when a value differs.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function changes(array $attributes, ?StudentResult $existing): bool
    {
        if (! $existing) {
            return collect($attributes)->contains(fn (mixed $value): bool => $value !== null && $value !== false);
        }

        return collect($attributes)->contains(function (mixed $value, string $key) use ($existing): bool {
            $old = $existing->{$key};

            if (is_bool($value)) {
                return $value !== (bool) $old;
            }

            return $value === null || $old === null ? $value !== $old : (float) $value !== (float) $old;
        });
    }
}
