<?php

namespace App\Filament\Resources\StaffProfiles\Pages;

use App\Filament\Resources\Concerns\ViewEmployeeProfile;
use App\Filament\Resources\StaffProfiles\StaffProfileResource;

class ViewStaffProfile extends ViewEmployeeProfile
{
    protected static string $resource = StaffProfileResource::class;
}
