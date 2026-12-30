<?php

namespace App\Actions;

use App\Models\Classes;
use App\Models\TeacherSubject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class BuildTeacherClassSubjectsAction
{
    /**
     * The subjects a teacher is assigned to teach, grouped by class - for one
     * session year, or for every class's own current session when none is given.
     *
     * @return Collection<int, array{class: ?Classes, sessionLabel: string, subjects: Collection<int, array{name: string, section: ?string}>}>
     */
    public function handle(int $teacherId, ?int $sessionYear = null): Collection
    {
        return TeacherSubject::query()
            ->where('teacher_id', $teacherId)
            ->when(
                $sessionYear === null,
                fn (Builder $query) => $query->inCurrentSession(),
                fn (Builder $query) => $query->where('session_year', $sessionYear),
            )
            ->with(['subject', 'class', 'section'])
            ->orderBy('class_id')
            ->get()
            ->groupBy('class_id')
            ->map(fn (Collection $rows): array => [
                'class' => $rows->first()->class,
                'sessionLabel' => $rows->first()->class?->sessionLabel($rows->first()->session_year) ?? (string) $rows->first()->session_year,
                'subjects' => $rows->map(fn (TeacherSubject $row): array => [
                    'name' => $row->subject?->display_name ?? '-',
                    'section' => $row->section?->name,
                ])->values(),
            ])
            ->values();
    }
}
