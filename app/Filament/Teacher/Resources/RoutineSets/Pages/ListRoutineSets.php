<?php

namespace App\Filament\Teacher\Resources\RoutineSets\Pages;

use App\Filament\Resources\RoutineSets\Pages\ListRoutineSets as AdminListRoutineSets;
use App\Filament\Teacher\Resources\RoutineSets\RoutineSetResource;

class ListRoutineSets extends AdminListRoutineSets
{
    protected static string $resource = RoutineSetResource::class;
}
