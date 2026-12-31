<?php

namespace App\Filament\Teacher\Pages;

use App\Filament\Pages\LateStudentsSummary;
use App\Filament\Teacher\Concerns\ListsOwnClassLateArrivals;

class LateStudents extends LateStudentsSummary
{
    use ListsOwnClassLateArrivals;
}
