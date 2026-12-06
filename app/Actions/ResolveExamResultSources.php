<?php

namespace App\Actions;

use App\Models\Exam;
use App\Support\AcademicSession;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * What one exam built by a result rule (e.g. Half Yearly 2027) draws on:
 * which exams of the rule's exam-type parts count (e.g. which Tutorials),
 * and the dates whose attendance counts.
 *
 * The admin chooses both on the exam. Until they do, the exams held on or
 * before this exam's first day count, and attendance runs from the start
 * of the session to the day before the exam - so a Tutorial held after the
 * Half Yearly never leaks into it.
 */
class ResolveExamResultSources
{
    /**
     * The class's exams of these types in the exam's session, other than the
     * exam itself and other exams of its own type, oldest first.
     *
     * @param  array<int, int|string|null>  $examTypeIds
     * @return EloquentCollection<int, Exam>
     */
    public function candidates(Exam $exam, array $examTypeIds): EloquentCollection
    {
        $examTypeIds = collect($examTypeIds)
            ->filter()
            ->map(fn (int|string $id): int => (int) $id)
            ->reject(fn (int $id): bool => $id === (int) $exam->exam_type_id)
            ->values();

        if ($examTypeIds->isEmpty()) {
            return new EloquentCollection;
        }

        return Exam::where('class_id', $exam->class_id)
            ->where('session_year', $exam->session_year)
            ->whereIn('exam_type_id', $examTypeIds)
            ->whereKeyNot($exam->id)
            ->with('examType:id,name')
            ->orderBy('start_date')
            ->orderBy('id')
            ->get();
    }

    /**
     * The candidates counted until the admin chooses: those held on or
     * before the exam's first day.
     *
     * @param  array<int, int|string|null>  $examTypeIds
     * @return list<int>
     */
    public function defaultExamIds(Exam $exam, array $examTypeIds): array
    {
        return $this->candidates($exam, $examTypeIds)
            ->filter(fn (Exam $candidate): bool => $exam->start_date === null
                || $candidate->start_date === null
                || $candidate->start_date->lte($exam->start_date))
            ->modelKeys();
    }

    /**
     * The exams each exam type gives this exam's result: the admin's choice
     * where one is saved on the exam, otherwise the default.
     *
     * @param  array<int, int|string|null>  $examTypeIds
     * @return Collection<int, list<int>> exam_type_id → exam ids
     */
    public function selectedExamIdsByType(Exam $exam, array $examTypeIds): Collection
    {
        $candidates = $this->candidates($exam, $examTypeIds);

        $selectedIds = $exam->result_source_exam_ids !== null
            ? collect($exam->result_source_exam_ids)->map(fn (mixed $id): int => (int) $id)
            : collect($this->defaultExamIds($exam, $examTypeIds));

        return $candidates
            ->filter(fn (Exam $candidate): bool => $selectedIds->contains($candidate->id))
            ->groupBy('exam_type_id')
            ->map(fn (EloquentCollection $exams): array => $exams->modelKeys());
    }

    /**
     * Options for choosing the exams on the exam form: "Tutorial - 12 Jan 2027".
     *
     * @param  array<int, int|string|null>  $examTypeIds
     * @return array<int, string>
     */
    public function options(Exam $exam, array $examTypeIds): array
    {
        return $this->candidates($exam, $examTypeIds)
            ->mapWithKeys(fn (Exam $candidate): array => [
                $candidate->id => trim(($candidate->examType?->name ?? '-').' - '.$candidate->start_date?->format('d M Y'), ' -'),
            ])
            ->all();
    }

    /**
     * The first day whose attendance counts: the admin's date, else the
     * first day of the exam's session.
     */
    public function attendanceFrom(Exam $exam): CarbonImmutable
    {
        if ($exam->attendance_from !== null) {
            return CarbonImmutable::parse($exam->attendance_from)->startOfDay();
        }

        return AcademicSession::periodFor((int) $exam->session_year, $exam->class)['start'];
    }

    /**
     * The last day whose attendance counts: the admin's date, else the day
     * before the exam starts.
     */
    public function attendanceTo(Exam $exam): CarbonImmutable
    {
        if ($exam->attendance_to !== null) {
            return CarbonImmutable::parse($exam->attendance_to)->startOfDay();
        }

        return CarbonImmutable::parse($exam->start_date ?? now())->subDay()->startOfDay();
    }
}
