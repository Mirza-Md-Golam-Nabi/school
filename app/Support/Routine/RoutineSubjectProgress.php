<?php

namespace App\Support\Routine;

use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use App\Models\RoutineSubjectLoad;
use App\Models\Subject;
use Illuminate\Support\Collection;

/**
 * How many periods each subject has in the week for each row (class or
 * section) of a routine, against the periods a week the class needs -
 * "Math 4/6".
 */
class RoutineSubjectProgress
{
    /**
     * Keyed by row key, then subject id. A subject that has a requirement
     * but no period yet is listed with 0 placed; a subject without a
     * requirement has required null. In subject order.
     *
     * @return array<string, array<int, array{name: string, placed: int, required: int|null}>>
     */
    public static function for(RoutineSet $routineSet): array
    {
        $rows = RoutineRows::for($routineSet);
        $classIds = collect($rows)->map(fn (array $row): int => (int) $row['class']->id)->unique();

        $loads = RoutineSubjectLoad::query()
            ->whereIn('class_id', $classIds)
            ->get()
            ->groupBy('class_id');

        $placed = $routineSet->entries()
            ->whereNotNull('subject_id')
            ->get(['class_id', 'section_id', 'subject_id', 'day', 'routine_period_id'])
            ->groupBy(fn (RoutineEntry $entry): string => RoutineRows::key((int) $entry->class_id, $entry->section_id ? (int) $entry->section_id : null))
            ->map(fn (Collection $rowEntries): Collection => $rowEntries->countBy('subject_id'));

        $subjectIds = $loads->flatten()->pluck('subject_id')->merge($placed->flatMap(fn (Collection $counts): array => $counts->keys()->all()))->unique();
        $subjects = Subject::query()->whereIn('id', $subjectIds)->get()->keyBy('id');

        $progress = [];

        foreach ($rows as $row) {
            $required = ($loads->get($row['class']->id) ?? collect())->pluck('periods_per_week', 'subject_id');
            $counts = $placed->get($row['key']) ?? collect();

            $progress[$row['key']] = $required->keys()->merge($counts->keys())
                ->map(fn (mixed $id): int => (int) $id)
                ->unique()
                ->filter(fn (int $subjectId): bool => $subjects->has($subjectId))
                ->sortBy(fn (int $subjectId): array => [$subjects[$subjectId]->sort_order ?? 0, $subjects[$subjectId]->name])
                ->mapWithKeys(fn (int $subjectId): array => [$subjectId => [
                    'name' => $subjects[$subjectId]->display_name,
                    'placed' => (int) ($counts[$subjectId] ?? 0),
                    'required' => isset($required[$subjectId]) ? (int) $required[$subjectId] : null,
                ]])
                ->all();
        }

        return $progress;
    }
}
