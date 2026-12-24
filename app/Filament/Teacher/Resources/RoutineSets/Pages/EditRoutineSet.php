<?php

namespace App\Filament\Teacher\Resources\RoutineSets\Pages;

use App\Filament\Resources\RoutineSets\Pages\EditRoutineSet as AdminEditRoutineSet;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource;

class EditRoutineSet extends AdminEditRoutineSet
{
    protected static string $resource = RoutineSetResource::class;
}
