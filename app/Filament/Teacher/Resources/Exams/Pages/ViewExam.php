<?php

namespace App\Filament\Teacher\Resources\Exams\Pages;

use App\Filament\Resources\Exams\Actions\ExamNotificationActions;
use App\Filament\Resources\Exams\Actions\ExamResultActions;
use App\Filament\Teacher\Resources\Exams\ExamResource;
use Filament\Resources\Pages\ViewRecord;

class ViewExam extends ViewRecord
{
    protected static string $resource = ExamResource::class;

    /**
     * The exam's class teacher runs the same result actions as an admin.
     */
    protected function getHeaderActions(): array
    {
        return [
            ExamResultActions::calculateRankings(),
            ExamNotificationActions::sendResult(),
            ExamResultActions::attendanceTotals(),
        ];
    }
}
