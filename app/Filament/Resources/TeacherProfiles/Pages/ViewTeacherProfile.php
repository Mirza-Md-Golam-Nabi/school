<?php

namespace App\Filament\Resources\TeacherProfiles\Pages;

use App\Filament\Resources\Concerns\ViewEmployeeProfile;
use App\Filament\Resources\TeacherProfiles\TeacherProfileResource;

class ViewTeacherProfile extends ViewEmployeeProfile
{
    protected static string $resource = TeacherProfileResource::class;
}
