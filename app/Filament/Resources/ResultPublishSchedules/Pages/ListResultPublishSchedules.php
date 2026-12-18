<?php

namespace App\Filament\Resources\ResultPublishSchedules\Pages;

use App\Filament\Resources\ResultPublishSchedules\ResultPublishScheduleResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListResultPublishSchedules extends ListRecords
{
    protected static string $resource = ResultPublishScheduleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
