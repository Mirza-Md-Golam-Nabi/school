<?php

namespace App\Filament\Teacher\Resources\RoutineSets\Pages;

use App\Filament\Resources\RoutineSets\Pages\ManageRoutine as AdminManageRoutine;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource;

class ManageRoutine extends AdminManageRoutine
{
    protected static string $resource = RoutineSetResource::class;
}
