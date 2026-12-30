<?php

namespace App\Filament\Resources\StaffProfiles\Schemas;

use App\Filament\Resources\Concerns\EmployeeProfileInfolist;
use Filament\Schemas\Schema;

class StaffProfileInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                EmployeeProfileInfolist::header('Staff ID'),

                EmployeeProfileInfolist::tabs([
                    ...EmployeeProfileInfolist::professionalEntries(),
                    ...EmployeeProfileInfolist::officeEntries('user.signature'),
                ]),
            ]);
    }
}
