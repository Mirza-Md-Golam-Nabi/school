<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Pages\LateArrivalsReport;
use App\Filament\Teacher\Concerns\ListsOwnClassLateArrivals;

class LateArrivals extends LateArrivalsReport
{
    use ListsOwnClassLateArrivals;

    protected static ?int $navigationSort = 4;
}
