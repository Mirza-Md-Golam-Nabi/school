<?php

namespace App\Filament\Pages;

use App\Enums\Permissions\ProfilePermission;
use App\Filament\Concerns\EditsIdCardPhotoForProfile;
use App\Models\StaffProfile;
use BackedEnum;
use Filament\Pages\Page;
use UnitEnum;

/**
 * Lets the school set one staff member's ID card photo position, opened from
 * the Staff ID Card page.
 */
class StaffIdCardPhoto extends Page
{
    use EditsIdCardPhotoForProfile;

    protected string $view = 'filament.pages.id-card-preview';

    protected static string|UnitEnum|null $navigationGroup = 'Document Management';

    protected static bool $shouldRegisterNavigation = false;

    protected static function requiredPermission(): BackedEnum
    {
        return ProfilePermission::EDIT_STAFF_PROFILES;
    }

    protected static function idCardProfileModel(): string
    {
        return StaffProfile::class;
    }

    protected static function idCardListPage(): string
    {
        return StaffIdCards::class;
    }
}
