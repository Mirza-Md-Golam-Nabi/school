<?php

namespace App\Filament\Resources\ResultPublishSchedules\Pages;

use App\Filament\Resources\ResultPublishSchedules\ResultPublishScheduleResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateResultPublishSchedule extends CreateRecord
{
    protected static string $resource = ResultPublishScheduleResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = Auth::id();

        return $data;
    }

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
