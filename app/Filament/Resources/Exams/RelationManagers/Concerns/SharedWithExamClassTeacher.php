<?php

namespace App\Filament\Resources\Exams\RelationManagers\Concerns;

use App\Filament\Resources\Exams\Actions\ExamResultActions;
use App\Models\Exam;
use Illuminate\Database\Eloquent\Model;

/**
 * An exam tab the admin panel and the teacher panel share: every admin-panel
 * user who can open the exam sees it, and on the teacher panel only the class
 * teacher of the exam's class (see ExamResultActions::canManage()).
 */
trait SharedWithExamClassTeacher
{
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Exam
            && ExamResultActions::canManage($ownerRecord)
            && parent::canViewForRecord($ownerRecord, $pageClass);
    }
}
