<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\PreviewsIdCard;
use App\Models\StaffProfile;
use App\Models\User;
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
    use PreviewsIdCard;

    protected string $view = 'filament.pages.id-card-preview';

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

    protected function idCardProfile(): StaffProfile
    {
        /** @var User $user */
        $user = auth()->user();

        $profile = $user->staffProfile;

        abort_if($profile === null, 403);

        return $profile;
    }
}
