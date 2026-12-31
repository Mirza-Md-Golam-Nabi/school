<?php

namespace App\Filament\Teacher\Concerns;

use App\Filament\Teacher\Pages\LateArrivals;
use App\Filament\Teacher\Pages\LateStudents;
use Filament\Pages\Page;

/**
 * Narrows the admin's Late Arrivals pages to the students of the classes the
 * logged-in teacher is class teacher of.
 */
trait ListsOwnClassLateArrivals
{
    use ForClassTeachersOnly;

    protected static function lateClassIds(): ?array
    {
        return static::ownClassIds();
    }

    /**
     * @return array<string, class-string<Page>>
     */
    public static function lateViewPages(): array
    {
        return [
            __('By Date') => LateArrivals::class,
            __('By Student') => LateStudents::class,
        ];
    }
}
