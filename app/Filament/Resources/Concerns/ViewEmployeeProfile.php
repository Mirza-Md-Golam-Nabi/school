<?php

namespace App\Filament\Resources\Concerns;

use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

/**
 * The view page of a teacher or staff profile.
 */
abstract class ViewEmployeeProfile extends ViewRecord
{
    protected function getHeaderActions(): array
    {
        return [
            Action::make('back')
                ->label('Back')
                ->icon(Heroicon::OutlinedArrowLeft)
                ->color('gray')
                ->url(static::getResource()::getUrl()),

            EditAction::make()
                ->icon(Heroicon::OutlinedPencilSquare),
        ];
    }
}
