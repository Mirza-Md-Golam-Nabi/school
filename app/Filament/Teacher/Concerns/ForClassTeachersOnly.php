<?php

namespace App\Filament\Teacher\Concerns;

use App\Support\ClassTeacherAccess;

/**
 * A page only class teachers can open. It needs no attendance permission:
 * being class teacher is enough, and the page shows only their own classes.
 */
trait ForClassTeachersOnly
{
    public static function canAccess(): bool
    {
        return static::ownClassIds() !== [];
    }

    /**
     * @return list<int>
     */
    protected static function ownClassIds(): array
    {
        return ClassTeacherAccess::classIds(auth()->user());
    }
}
