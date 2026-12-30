<?php

namespace App\Filament\Resources\StaffProfiles\Tables;

use App\Filament\Resources\Concerns\EmployeeProfilesTable;
use Filament\Tables\Table;

class StaffProfilesTable
{
    public static function configure(Table $table): Table
    {
        return EmployeeProfilesTable::configure($table);
    }
}
