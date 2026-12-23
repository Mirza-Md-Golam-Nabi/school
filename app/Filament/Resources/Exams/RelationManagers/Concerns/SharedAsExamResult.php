<?php

namespace App\Filament\Resources\Exams\RelationManagers\Concerns;

use App\Filament\Resources\Exams\Actions\ExamResultActions;
use App\Models\Exam;
use Illuminate\Database\Eloquent\Model;

/**
 * An exam result tab the admin panel and the teacher panel share: every
 * admin-panel user who can open the exam sees it; on the teacher panel the
 * class teacher of the exam's class always, and the class's other teachers
 * only once the result is published (see ExamResultActions::canViewResults()).
 * Changing the result stays with the class teacher (canManage()).
 */
trait SharedAsExamResult
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Exam
            && ExamResultActions::canViewResults($ownerRecord)
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }
}
