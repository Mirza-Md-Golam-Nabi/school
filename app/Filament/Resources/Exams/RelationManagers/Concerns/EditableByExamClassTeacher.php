<?php

namespace App\Filament\Resources\Exams\RelationManagers\Concerns;

/**
 * A shared exam tab the class teacher can also change. The teacher panel
 * opens an exam on a view page, where Filament makes tabs read-only by
 * default; this keeps their create / edit / delete actions on.
 */
trait EditableByExamClassTeacher
{
    use SharedWithExamClassTeacher;

    public function isReadOnly(): bool
    {
        return false;
    }
}
