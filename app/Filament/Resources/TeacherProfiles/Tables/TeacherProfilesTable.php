<?php

namespace App\Filament\Resources\TeacherProfiles\Tables;

use App\Filament\Resources\Concerns\EmployeeProfilesTable;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class TeacherProfilesTable
{
    public static function configure(Table $table): Table
    {
        return EmployeeProfilesTable::configure($table, [
            TextColumn::make('qualification')
                ->label('Qualification')
                ->toggleable(isToggledHiddenByDefault: true),
        ]);
    }
}
