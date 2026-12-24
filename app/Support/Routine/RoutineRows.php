<?php

namespace App\Support\Routine;

use App\Models\Classes;
use App\Models\RoutineSet;
use App\Models\Section;

/**
 * The rows of a routine: one per active section of each class, or one per
 * class that has no sections - in class order.
 */
class RoutineRows
{
    /**
     * @return list<array{key: string, class: Classes, section: Section|null, label: string}>
     */
    public static function for(RoutineSet $routineSet): array
    {
        $rows = [];

        $classes = $routineSet->classes()
            ->with(['sections' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->get();

        foreach ($classes as $class) {
            $sections = $class->has_section ? $class->sections : collect();

            if ($sections->isEmpty()) {
                $rows[] = ['key' => self::key($class->id, null), 'class' => $class, 'section' => null, 'label' => $class->display_name];

                continue;
            }

            foreach ($sections as $section) {
                $rows[] = ['key' => self::key($class->id, $section->id), 'class' => $class, 'section' => $section, 'label' => "{$class->display_name} - {$section->name}"];
            }
        }

        return $rows;
    }

    /**
     * "9-3" for class 9 section 3, "9-0" for a class without sections.
     */
    public static function key(int $classId, ?int $sectionId): string
    {
        return $classId.'-'.($sectionId ?? 0);
    }
}
