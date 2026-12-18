<?php

namespace App\Filament\Resources\ResultPublishSchedules\Pages;

use App\Filament\Resources\ResultPublishSchedules\ResultPublishScheduleResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditResultPublishSchedule extends EditRecord
{
    protected static string $resource = ResultPublishScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
        ];
    }
}
