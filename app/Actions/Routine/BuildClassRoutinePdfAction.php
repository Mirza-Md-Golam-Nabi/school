<?php

namespace App\Actions\Routine;

use App\Enums\WeekDay;
use App\Models\RoutineEntry;
use App\Models\RoutineSet;
use App\Support\Concerns\BuildsMpdfDocuments;
use App\Support\DocumentLocale;
use App\Support\Routine\RoutineRows;
use Illuminate\Support\Collection;

class BuildClassRoutinePdfAction
{
    use BuildsMpdfDocuments;

    public const TYPES = ['class', 'teacher', 'master'];

    /**
     * Build a routine set's PDF on landscape A4 pages, the periods across:
     *  - class: a page per class (or section), a row per day;
     *  - teacher: a page per teacher of the routine, a row per day;
     *  - master: a page per day, a row per class (or section).
     * The labels, names and digits follow the chosen language ('en' or 'bn').
     */
    public function handle(RoutineSet $routineSet, string $type, ?string $language = 'en'): string
    {
        abort_unless(in_array($type, self::TYPES, true), 404);

        $mpdf = $this->makeMpdf('A4', 'L');

        $html = DocumentLocale::using($language, function () use ($routineSet, $type): string {
            $entries = $routineSet->entries()
                ->with(['class', 'section', 'group', 'subject', 'teacher.user'])
                ->get();

            return view('documents.class-routine', [
                'routineSet' => $routineSet,
                'type' => $type,
                'periods' => $routineSet->periods()->get(),
                'days' => $routineSet->workingDays(),
                'pages' => $this->pages($routineSet, $type, $entries),
            ])->render();
        });

        $mpdf->WriteHTML($html);

        return $this->outputMpdfString($mpdf);
    }

    /**
     * Each page's heading and its entries keyed by "row|period id", where a
     * row is a day value (class and teacher pages) or a class row key (master).
     *
     * @param  Collection<int, RoutineEntry>  $entries
     * @return list<array{heading: string, rows: array<string, string>, cells: Collection<string, Collection<int, RoutineEntry>>}>
     */
    private function pages(RoutineSet $routineSet, string $type, Collection $entries): array
    {
        $dayRows = collect($routineSet->workingDays())
            ->mapWithKeys(fn (WeekDay $day): array => [$day->value => __($day->getLabel())])
            ->all();

        $byDayAndPeriod = fn (Collection $pageEntries): Collection => $pageEntries
            ->groupBy(fn (RoutineEntry $entry): string => $entry->day->value.'|'.$entry->routine_period_id);

        return match ($type) {
            'class' => collect(RoutineRows::for($routineSet))
                ->map(fn (array $row): array => [
                    'heading' => $row['label'],
                    'rows' => $dayRows,
                    'cells' => $byDayAndPeriod($entries->filter(fn (RoutineEntry $entry): bool => (int) $entry->class_id === (int) $row['class']->id
                        && (int) $entry->section_id === (int) $row['section']?->id)),
                ])
                ->all(),

            'teacher' => $entries
                ->filter(fn (RoutineEntry $entry): bool => $entry->teacher_id !== null)
                ->groupBy('teacher_id')
                ->sortBy(fn (Collection $teacherEntries): string => (string) $teacherEntries->first()->teacher?->user?->name)
                ->map(fn (Collection $teacherEntries): array => [
                    'heading' => $teacherEntries->first()->teacher?->user?->name ?? '',
                    'rows' => $dayRows,
                    'cells' => $byDayAndPeriod($teacherEntries),
                ])
                ->values()
                ->all(),

            'master' => collect($routineSet->workingDays())
                ->map(fn (WeekDay $day): array => [
                    'heading' => __($day->getLabel()),
                    'rows' => collect(RoutineRows::for($routineSet))->mapWithKeys(fn (array $row): array => [$row['key'] => $row['label']])->all(),
                    'cells' => $entries
                        ->filter(fn (RoutineEntry $entry): bool => $entry->day === $day)
                        ->groupBy(fn (RoutineEntry $entry): string => RoutineRows::key((int) $entry->class_id, $entry->section_id ? (int) $entry->section_id : null).'|'.$entry->routine_period_id),
                ])
                ->all(),
        };
    }
}
