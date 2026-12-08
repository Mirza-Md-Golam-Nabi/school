<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PreviewsOwnIdCard;
use App\Models\StaffProfile;
use App\Models\TeacherProfile;
use App\Models\User;
use App\Support\StaffIdCardLayout;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Shows a staff member how their ID card will look and lets them drag and
 * zoom their profile photo inside the round frame, then save that placement
 * for every card printed from now on. Only staff (who have a staff profile)
 * see it in the admin panel.
 */
class MyIdCard extends Page
{
    use PreviewsOwnIdCard;

    protected string $view = 'filament.pages.my-id-card';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedIdentification;

    protected static ?string $navigationLabel = 'My ID Card';

    protected static ?string $title = 'My ID Card';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        /** @var User|null $user */
        $user = auth()->user();

        return $user?->staffProfile !== null;
    }

    protected function ownIdCardProfile(): StaffProfile
    {
        /** @var User $user */
        $user = auth()->user();

        $profile = $user->staffProfile;

        abort_if($profile === null, 403);

        return $profile;
    }

    protected function ownIdCardLayout(): string
    {
        return StaffIdCardLayout::class;
    }

    protected function ownIdCardRole(): string
    {
        return 'STAFF';
    }

    protected function ownIdCardPdfUrl(TeacherProfile|StaffProfile $profile): string
    {
        return route('staff-id-cards.staff.view', ['staff' => $profile->id]);
    }
}
