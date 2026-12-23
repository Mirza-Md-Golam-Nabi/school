<?php

namespace App\Filament\Teacher\Concerns;

use App\Support\ClassTeacherAccess;

trait ScopesToTaughtClasses
{
    /**
     * Class IDs where the logged-in teacher has ever been assigned to teach a subject.
     *
     * @return array<int>
     */
    protected static function currentTeacherTaughtClassIds(): array
    {
        return ClassTeacherAccess::taughtClassIds(auth()->user());
    }

    /**
     * Class IDs whose exams the logged-in teacher sees: the classes they
     * teach a subject in, plus the classes they are class teacher of (even
     * without a subject there).
     *
     * @return array<int>
     */
    protected static function currentTeacherExamClassIds(): array
    {
        return array_values(array_unique([
            ...static::currentTeacherTaughtClassIds(),
            ...ClassTeacherAccess::classIds(auth()->user()),
        ]));
    }
}
