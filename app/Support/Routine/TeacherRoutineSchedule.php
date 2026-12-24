<?php

namespace App\Support\Routine;

use App\Enums\WeekDay;
use App\Models\RoutineEntry;
use App\Models\RoutinePeriod;
use App\Models\RoutineSet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * Every teacher's periods across the routines that run alongside one routine
 * set: the set itself and every other active set of the same session.
 *
 * A clash is judged by the clock, not by period numbers - Primary's 3rd
 * period (10:00-10:35) clashes with Secondary's 2nd (10:20-11:00) when the
 * same teacher is in both.
 */
class TeacherRoutineSchedule
{
    /**
     * @var EloquentCollection<int, RoutineEntry>|null
     */
    private ?EloquentCollection $entries = null;

    /**
     * @var EloquentCollection<int, RoutineEntry>|null
     */
    private ?EloquentCollection $roomEntries = null;

    public function __construct(public RoutineSet $routineSet) {}

    public static function for(RoutineSet $routineSet): self
    {
        return new self($routineSet);
    }

    /**
     * The ids of the routine sets whose teachers' time is shared with this one.
     *
     * @return list<int>
     */
    public function relatedSetIds(): array
    {
        return RoutineSet::query()
            ->where(fn (Builder $query) => $query
                ->whereKey($this->routineSet->getKey())
                ->orWhere(fn (Builder $query) => $query
                    ->where('is_active', true)
                    ->where('session_year', $this->routineSet->session_year)))
            ->pluck('id')
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
    }

    /**
     * Every entry with a teacher in the related sets, with what labels need.
     *
     * @return EloquentCollection<int, RoutineEntry>
     */
    public function entries(): EloquentCollection
    {
        return $this->entries ??= RoutineEntry::query()
            ->whereIn('routine_set_id', $this->relatedSetIds())
            ->whereNotNull('teacher_id')
            ->with(['period', 'class', 'section', 'group', 'subject', 'routineSet', 'teacher.user'])
            ->get()
            ->filter(fn (RoutineEntry $entry): bool => $entry->period !== null);
    }

    /**
     * Forget the loaded entries, after the routine changed.
     */
    public function refresh(): self
    {
        $this->entries = null;
        $this->roomEntries = null;

        return $this;
    }

    /**
     * Every clash that involves an entry of this routine set, keyed by that
     * entry's id: the other entries the same teacher has at the same time.
     *
     * @return Collection<int, Collection<int, RoutineEntry>>
     */
    public function clashes(): Collection
    {
        return $this->overlapsWithin($this->entries(), fn (RoutineEntry $entry): string => (string) $entry->teacher_id);
    }

    /**
     * Every entry of the related sets that is held in a room - its own room
     * or its class's room in the routine (see RoutineEntry::effectiveRoom()).
     *
     * @return EloquentCollection<int, RoutineEntry>
     */
    public function roomEntries(): EloquentCollection
    {
        return $this->roomEntries ??= RoutineEntry::query()
            ->whereIn('routine_set_id', $this->relatedSetIds())
            ->with(['period', 'class', 'section', 'group', 'routineSet', 'teacher.user'])
            ->get()
            ->filter(fn (RoutineEntry $entry): bool => $entry->period !== null && filled($entry->effectiveRoom()));
    }

    /**
     * Every room clash that involves an entry of this routine set - two
     * classes in the same room at the same time - keyed by that entry's id.
     * Rooms match whatever their case and spaces ("Room 1" = "room 1 ").
     *
     * @return Collection<int, Collection<int, RoutineEntry>>
     */
    public function roomClashes(): Collection
    {
        return $this->overlapsWithin(
            $this->roomEntries(),
            fn (RoutineEntry $entry): string => self::roomKey($entry->effectiveRoom()),
            // The groups of one class sharing their class's room in one period is not a clash.
            fn (RoutineEntry $entry, RoutineEntry $other): bool => (int) $entry->routine_set_id === (int) $other->routine_set_id
                && (int) $entry->class_id === (int) $other->class_id
                && (int) $entry->section_id === (int) $other->section_id,
        );
    }

    /**
     * Teacher and room clashes together, keyed by this routine's entry id:
     * every other entry that shares the teacher or the room at that time.
     *
     * @return Collection<int, Collection<int, RoutineEntry>>
     */
    public function allClashes(): Collection
    {
        $clashes = $this->clashes();

        foreach ($this->roomClashes() as $entryId => $others) {
            $clashes->put($entryId, $clashes->get($entryId, collect())->merge($others)->unique('id')->values());
        }

        return $clashes;
    }

    public static function roomKey(?string $room): string
    {
        return mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $room)));
    }

    /**
     * The entries of this routine set that share a key (teacher, room) and
     * some minute of the clock on the same day with other entries.
     *
     * @param  Collection<int, RoutineEntry>  $entries
     * @param  \Closure(RoutineEntry): string  $key
     * @param  (\Closure(RoutineEntry, RoutineEntry): bool)|null  $isSameCell  pairs that never clash
     * @return Collection<int, Collection<int, RoutineEntry>>
     */
    private function overlapsWithin(Collection $entries, \Closure $key, ?\Closure $isSameCell = null): Collection
    {
        $clashes = collect();

        $entries
            ->groupBy(fn (RoutineEntry $entry): string => $key($entry).'|'.$entry->day->value)
            ->each(function (Collection $sameKeyEntries) use ($clashes, $isSameCell): void {
                foreach ($sameKeyEntries as $entry) {
                    if ((int) $entry->routine_set_id !== (int) $this->routineSet->id) {
                        continue;
                    }

                    $others = $sameKeyEntries->filter(fn (RoutineEntry $other): bool => $other->id !== $entry->id
                        && $entry->period->overlaps($other->period)
                        && ! ($isSameCell && $isSameCell($entry, $other)));

                    if ($others->isNotEmpty()) {
                        $clashes->put($entry->id, $others->values());
                    }
                }
            });

        return $clashes;
    }

    /**
     * Teachers who already teach somewhere at the time of this period on this
     * day, keyed by teacher id, with where they are - "Class 6 - A (Primary
     * Routine)". The entries of one cell can be left out, so editing a cell
     * does not report its own teacher as busy.
     *
     * @param  list<int>  $ignoredEntryIds
     * @return array<int, string>
     */
    public function busyTeachersAt(RoutinePeriod $period, WeekDay $day, array $ignoredEntryIds = []): array
    {
        return $this->entries()
            ->filter(fn (RoutineEntry $entry): bool => $entry->day === $day
                && ! in_array((int) $entry->id, $ignoredEntryIds, true)
                && $entry->period->overlaps($period))
            ->groupBy('teacher_id')
            ->map(fn (Collection $entries): string => $entries
                ->map(fn (RoutineEntry $entry): string => $this->whereLabel($entry))
                ->unique()
                ->implode(', '))
            ->all();
    }

    /**
     * How many periods each teacher of this routine set teaches on each day,
     * counting every related set - keyed by teacher id, then by day value.
     *
     * @return Collection<int, array{name: string, days: array<string, int>, total: int}>
     */
    public function teacherLoads(): Collection
    {
        $teacherIds = $this->entries()
            ->where('routine_set_id', $this->routineSet->id)
            ->pluck('teacher_id')
            ->unique();

        return $this->entries()
            ->whereIn('teacher_id', $teacherIds)
            ->groupBy('teacher_id')
            ->map(function (Collection $entries): array {
                $days = $entries
                    ->groupBy(fn (RoutineEntry $entry): string => $entry->day->value)
                    // One teacher in two groups of one period counts once - it is one slot of their day.
                    ->map(fn (Collection $dayEntries): int => $dayEntries
                        ->unique(fn (RoutineEntry $entry): string => $entry->routine_set_id.'|'.$entry->routine_period_id)
                        ->count())
                    ->all();

                return [
                    'name' => $entries->first()->teacher?->user?->name ?? 'Teacher #'.$entries->first()->teacher_id,
                    'days' => $days,
                    'total' => array_sum($days),
                ];
            })
            ->sortBy('name')
            ->map(fn (array $load): array => $load);
    }

    /**
     * "Class 6 - A (Primary Routine)" - the routine set is named only when it
     * is not this one.
     */
    public function whereLabel(RoutineEntry $entry): string
    {
        $label = $entry->classSectionLabel();

        if ($entry->group) {
            $label .= ' ('.$entry->group->display_name.')';
        }

        if ((int) $entry->routine_set_id !== (int) $this->routineSet->id) {
            $label .= ' - '.$entry->routineSet?->name;
        }

        return $label.', '.$entry->period->timeRange();
    }
}
