<?php

namespace App\Filament\Pages;

use App\Enums\Permissions\ProfilePermission;
use App\Filament\Concerns\EditsIdCardPhotoForProfile;
use App\Models\TeacherProfile;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Lets the school set one teacher's ID card photo position, opened from the
 * Teacher ID Card page.
 */
class TeacherIdCardPhoto extends Page
{
    use EditsIdCardPhotoForProfile;

    protected string $view = 'filament.pages.id-card-preview';

    protected static string|UnitEnum|null $navigationGroup = 'Document Management';

    protected static bool $shouldRegisterNavigation = false;

    protected static function requiredPermission(): BackedEnum
    {
        return ProfilePermission::EDIT_TEACHER_PROFILES;
    }

    protected static function idCardProfileModel(): string
    {
        return TeacherProfile::class;
    }

    protected static function idCardListPage(): string
    {
        return TeacherIdCards::class;
    }
}
