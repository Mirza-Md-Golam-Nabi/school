<?php

namespace App\Actions\Routine;

use App\Enums\WeekDay;
use App\Models\Classes;
use App\Models\ClassGroupSubject;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use App\Models\RoutineSubjectLoad;
use App\Models\Section;
use App\Models\Subject;
use App\Support\Routine\RoutineCellOptions;
use App\Support\Routine\RoutineRows;
use App\Support\Routine\TeacherRoutineSchedule;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AutoFillRoutineAction
{
    /**
     * Fill the routine's empty cells as a first draft, from Weekly Periods
     * (how many periods a week each subject needs in each class) and Teacher
     * Subjects (who teaches it). Cells already filled are never touched.
     *
     * Each subject period goes to the empty cell where:
     *  - its teacher is free at that time in every active routine of the
     *    session and stays within the daily period limit;
     *  - the subject has the fewest periods that day in that class, so a
     *    subject spreads over the week;
     *  - the class's day and the teacher's day are least full.
     * Subjects whose teachers teach the most are placed first, being the
     * hardest to fit. Subjects of one group only (Science, Business ...)
     * are left for filling by hand, as their cell needs every group.
     *
     * Every cell it fills is marked, so clear() can take the draft back.
     *
     * @return array{placed: int, problems: list<string>}
     */
    public function handle(RoutineSet $routineSet): array
    {
        $rows = collect(RoutineRows::for($routineSet))->keyBy('key');
        $days = $routineSet->workingDays();
        $periods = $routineSet->periods()->get()->reject(fn (RoutinePeriod $period): bool => $period->is_break)->values();
        $maxPerDay = $routineSet->max_teacher_periods_per_day;
        $problems = [];

        if ($rows->isEmpty() || $periods->isEmpty() || $days === []) {
            return ['placed' => 0, 'problems' => ['রুটিনে ক্লাস, পিরিয়ড বা কার্যদিবস নেই।']];
        }

        $ownEntries = $routineSet->entries()->get();

        /** @var array<string, true> $filledCells "rowKey|day|periodId" */
        $filledCells = $ownEntries
            ->mapWithKeys(fn (RoutineEntry $entry): array => [self::cellKey(self::rowKeyOf($entry), $entry->day->value, (int) $entry->routine_period_id) => true])
            ->all();

        /** @var array<string, int> $subjectDayCounts "rowKey|day|subjectId" */
        $subjectDayCounts = $ownEntries->whereNotNull('subject_id')
            ->countBy(fn (RoutineEntry $entry): string => self::rowKeyOf($entry).'|'.$entry->day->value.'|'.$entry->subject_id)
            ->all();

        // Each teacher's taken time and periods per day, in every routine sharing their time.
        $teacherBusy = [];
        $teacherDayLoads = [];
        foreach (TeacherRoutineSchedule::for($routineSet)->entries() as $entry) {
            $this->occupy($teacherBusy, $teacherDayLoads, (int) $entry->teacher_id, $entry->day->value, $entry->period, $entry->routine_set_id.'|'.$entry->routine_period_id);
        }

        $demands = $this->demands($routineSet, $rows, $ownEntries, $problems);

        $teacherDemand = $demands->groupBy('teacher_id')->map(fn (Collection $teacherDemands): int => $teacherDemands->sum('remaining'));
        $demands = $demands->sortByDesc(fn (array $demand): array => [$teacherDemand[$demand['teacher_id']], $demand['remaining']])->values();

        // One unit per missing period, interleaved (every subject's 1st, then every 2nd ...) so classes are filled evenly.
        $units = [];
        for ($round = 1; $round <= (int) $demands->max('remaining'); $round++) {
            foreach ($demands as $demand) {
                if ($demand['remaining'] >= $round) {
                    $units[] = $demand;
                }
            }
        }

        $placed = 0;
        $unplaced = [];

        DB::transaction(function () use ($routineSet, $units, $rows, $days, $periods, $maxPerDay, &$filledCells, &$subjectDayCounts, &$teacherBusy, &$teacherDayLoads, &$placed, &$unplaced): void {
            foreach ($units as $unit) {
                $row = $rows[$unit['row_key']];
                $best = null;

                foreach ($days as $dayIndex => $day) {
                    $rowDayFilled = collect($periods)->filter(fn (RoutinePeriod $period): bool => isset($filledCells[self::cellKey($row['key'], $day->value, $period->id)]))->count();

                    foreach ($periods as $periodIndex => $period) {
                        if (isset($filledCells[self::cellKey($row['key'], $day->value, $period->id)])) {
                            continue;
                        }

                        $teacherId = $unit['teacher_id'];
                        $dayLoad = count($teacherDayLoads[$teacherId][$day->value] ?? []);

                        if (($maxPerDay && $dayLoad >= $maxPerDay) || $this->isBusy($teacherBusy, $teacherId, $day, $period)) {
                            continue;
                        }

                        $score = [
                            $subjectDayCounts[$row['key'].'|'.$day->value.'|'.$unit['subject_id']] ?? 0,
                            $rowDayFilled,
                            $dayLoad,
                            $dayIndex,
                            $periodIndex,
                        ];

                        if ($best === null || $score < $best['score']) {
                            $best = ['score' => $score, 'day' => $day, 'period' => $period];
                        }
                    }
                }

                if ($best === null) {
                    $unplaced[$row['label'].' - '.$unit['subject_name']] = ($unplaced[$row['label'].' - '.$unit['subject_name']] ?? 0) + 1;

                    continue;
                }

                RoutineEntry::create([
                    'routine_set_id' => $routineSet->id,
                    'routine_period_id' => $best['period']->id,
                    'day' => $best['day'],
                    'class_id' => $row['class']->id,
                    'section_id' => $row['section']?->id,
                    'subject_id' => $unit['subject_id'],
                    'teacher_id' => $unit['teacher_id'],
                    'is_auto' => true,
                ]);

                $filledCells[self::cellKey($row['key'], $best['day']->value, $best['period']->id)] = true;
                $countKey = $row['key'].'|'.$best['day']->value.'|'.$unit['subject_id'];
                $subjectDayCounts[$countKey] = ($subjectDayCounts[$countKey] ?? 0) + 1;
                $this->occupy($teacherBusy, $teacherDayLoads, $unit['teacher_id'], $best['day']->value, $best['period'], $routineSet->id.'|'.$best['period']->id);
                $placed++;
            }
        });

        foreach ($unplaced as $label => $count) {
            $problems[] = "{$label}: {$count}টি পিরিয়ড বসানো যায়নি (খালি ঘরে শিক্ষক ফাঁকা নেই বা দিনের সীমা পূর্ণ)।";
        }

        return ['placed' => $placed, 'problems' => $problems];
    }

    /**
     * Take back every cell Auto Fill placed and nobody has changed since.
     *
     * @return int the number of cells cleared
     */
    public function clear(RoutineSet $routineSet): int
    {
        return $routineSet->entries()->where('is_auto', true)->delete();
    }

    /**
     * What is still missing: for each row, each subject that needs more
     * periods than it has, with the teacher to give them to.
     *
     * @param  Collection<string, array{key: string, class: Classes, section: Section|null, label: string}>  $rows
     * @param  Collection<int, RoutineEntry>  $ownEntries
     * @param  list<string>  $problems
     * @return Collection<int, array{row_key: string, subject_id: int, subject_name: string, teacher_id: int, remaining: int}>
     */
    private function demands(RoutineSet $routineSet, Collection $rows, Collection $ownEntries, array &$problems): Collection
    {
        $classIds = $rows->map(fn (array $row): int => (int) $row['class']->id)->unique()->values();
        $loads = RoutineSubjectLoad::query()->whereIn('class_id', $classIds)->get()->groupBy('class_id');

        if ($loads->isEmpty()) {
            $problems[] = 'কোনো ক্লাসের Weekly Periods ঠিক করা নেই - আগে Weekly Periods-এ প্রতিটি বিষয়ের সাপ্তাহিক পিরিয়ড দিন।';

            return collect();
        }

        $wholeClassSubjects = ClassGroupSubject::query()->whereIn('class_id', $classIds)->whereNull('group_id')
            ->get(['class_id', 'subject_id'])
            ->groupBy('class_id')
            ->map(fn (Collection $classSubjects): array => $classSubjects->pluck('subject_id')->map(fn (mixed $id): int => (int) $id)->all());
        $subjects = Subject::query()->whereIn('id', $loads->flatten()->pluck('subject_id'))->get()->keyBy('id');
        $placedCounts = $ownEntries->whereNotNull('subject_id')->countBy(fn (RoutineEntry $entry): string => self::rowKeyOf($entry).'|'.$entry->subject_id);

        $demands = collect();

        foreach ($rows as $row) {
            foreach ($loads->get($row['class']->id, collect()) as $load) {
                $subject = $subjects->get($load->subject_id);
                $remaining = $load->periods_per_week - ($placedCounts[$row['key'].'|'.$load->subject_id] ?? 0);

                if (! $subject || $remaining <= 0) {
                    continue;
                }

                if ($row['class']->has_group && ! in_array((int) $load->subject_id, $wholeClassSubjects->get($row['class']->id, []), true)) {
                    $problems[] = "{$row['label']} - {$subject->display_name}: গ্রুপের বিষয়, হাতে বসান।";

                    continue;
                }

                $teacherId = RoutineCellOptions::suggestedTeacherId($routineSet, $row['class'], $row['section']?->id, (int) $load->subject_id);

                if (! $teacherId) {
                    $problems[] = "{$row['label']} - {$subject->display_name}: Teacher Subjects-এ শিক্ষক দেওয়া নেই।";

                    continue;
                }

                $demands->push([
                    'row_key' => $row['key'],
                    'subject_id' => (int) $load->subject_id,
                    'subject_name' => $subject->display_name,
                    'teacher_id' => $teacherId,
                    'remaining' => $remaining,
                ]);
            }
        }

        return $demands;
    }

    /**
     * @param  array<int, array<string, list<array{0: int, 1: int}>>>  $teacherBusy
     * @param  array<int, array<string, array<string, true>>>  $teacherDayLoads
     */
    private function occupy(array &$teacherBusy, array &$teacherDayLoads, int $teacherId, string $day, RoutinePeriod $period, string $slotKey): void
    {
        $teacherBusy[$teacherId][$day][] = [$period->startMinute(), $period->endMinute()];
        $teacherDayLoads[$teacherId][$day][$slotKey] = true;
    }

    /**
     * @param  array<int, array<string, list<array{0: int, 1: int}>>>  $teacherBusy
     */
    private function isBusy(array $teacherBusy, int $teacherId, WeekDay $day, RoutinePeriod $period): bool
    {
        foreach ($teacherBusy[$teacherId][$day->value] ?? [] as [$start, $end]) {
            if ($period->startMinute() < $end && $start < $period->endMinute()) {
                return true;
            }
        }

        return false;
    }

    private static function rowKeyOf(RoutineEntry $entry): string
    {
        return RoutineRows::key((int) $entry->class_id, $entry->section_id ? (int) $entry->section_id : null);
    }

    private static function cellKey(string $rowKey, string $day, int $periodId): string
    {
        return "{$rowKey}|{$day}|{$periodId}";
    }
}
