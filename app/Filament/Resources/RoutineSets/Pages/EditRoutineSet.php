<?php

namespace App\Filament\Resources\RoutineSets\Pages;

use App\Filament\Resources\RoutineSets\RoutineSetResource;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditRoutineSet extends EditRecord
{
    protected static string $resource = RoutineSetResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('openRoutine')
                ->label('Open Routine')
                ->icon('heroicon-o-table-cells')
                ->color('gray')
                ->url(fn (): string => static::getResource()::getUrl('routine', ['record' => $this->getRecord()])),
            DeleteAction::make(),
        ];
    }
}
