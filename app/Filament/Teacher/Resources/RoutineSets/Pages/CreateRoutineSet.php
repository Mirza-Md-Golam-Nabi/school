<?php

namespace App\Filament\Teacher\Resources\RoutineSets\Pages;

use App\Filament\Resources\RoutineSets\Pages\CreateRoutineSet as AdminCreateRoutineSet;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource;

class CreateRoutineSet extends AdminCreateRoutineSet
{
    protected static string $resource = RoutineSetResource::class;
}
