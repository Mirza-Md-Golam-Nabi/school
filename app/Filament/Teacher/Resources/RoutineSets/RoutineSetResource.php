<?php

namespace App\Filament\Teacher\Resources\RoutineSets;

use App\Filament\Resources\RoutineSets\RoutineSetResource as AdminRoutineSetResource;
use App\Filament\Teacher\Resources\RoutineSets\Pages\CreateRoutineSet;
use App\Filament\Teacher\Resources\RoutineSets\Pages\EditRoutineSet;
use App\Filament\Teacher\Resources\RoutineSets\Pages\ListRoutineSets;
use App\Filament\Teacher\Resources\RoutineSets\Pages\ManageRoutine;
use App\Filament\Teacher\Resources\RoutineSets\Pages\RoutineSubstitutesPage;
use UnitEnum;

/**
 * The admin's Class Routines for a teacher the admin made a routine
 * in-charge (Class Routines → Routine In-charges) - same pages, same
 * permissions, so other teachers never see it.
 */
class RoutineSetResource extends AdminRoutineSetResource
{
    protected static string|UnitEnum|null $navigationGroup = 'Academics';

    protected static ?int $navigationSort = 5;

    public static function getPages(): array
    {
        return [
            'index' => ListRoutineSets::route('/'),
            'create' => CreateRoutineSet::route('/create'),
            'substitutes' => RoutineSubstitutesPage::route('/substitutes'),
            'edit' => EditRoutineSet::route('/{record}/edit'),
            'routine' => ManageRoutine::route('/{record}/routine'),
        ];
    }
}
