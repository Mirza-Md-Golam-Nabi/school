<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Filament\Resources\RoutineSets\RoutineSetResource;
use Filament\Resources\Pages\CreateRecord;

class CreateRoutineSet extends CreateRecord
{
    protected static string $resource = RoutineSetResource::class;

    /**
     * Straight to the routine grid, to start filling in the periods.
     */
    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('routine', ['record' => $this->getRecord()]);
    }
}
